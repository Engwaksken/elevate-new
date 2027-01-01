<?php

namespace App\Http\Controllers\Admin\Procurement;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\Supplier;
use App\Services\Procurement\PurchaseOrderSender;
use App\Services\PurchaseOrderNumberService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchaseOrderController extends Controller
{
    use ExportsTables;
    public function index(Request $request)
    {
        $query=PurchaseOrder::with(['supplier','items.receiptItems'])->latest();

        if($search=trim((string)$request->get('search'))){
            $query->where(function($q) use($search){
                $q->where('po_number','like',"%{$search}%")
                  ->orWhereHas('supplier',fn($s)=>$s->where('name','like',"%{$search}%"));
            });
        }

        if($status=$request->get('status')) $query->where('status',$status);

        if($format=$this->exportFormat($request)){
            return $this->exportTable($format,'Purchase Orders',$query,[
                'PO Number'=>'po_number',
                'Supplier'=>'supplier.name',
                'Order Date'=>'order_date',
                'Expected Delivery'=>'expected_delivery_date',
                'Items'=>fn($o)=>$o->items->count(),
                'Subtotal'=>fn($o)=>number_format((float)$o->subtotal,2),
                'Tax'=>fn($o)=>number_format((float)$o->tax_amount,2),
                'Total'=>fn($o)=>number_format((float)$o->total_amount,2),
                'Currency'=>'currency',
                'Status'=>fn($o)=>str_replace('_',' ',(string)$o->status),
            ]);
        }

        $perPage=in_array((int)$request->get('per_page'),[10,20,25,50,100],true)
            ? (int)$request->get('per_page') : 20;

        return view('admin.procurement.purchase-orders.index',[
            'orders'=>$query->paginate($perPage)->withQueryString(),
            'requests'=>PurchaseRequest::with(['items','evaluation.awardedQuotation.supplier'])
                ->whereIn('status',['approved','procurement_review','sourcing'])
                ->latest()->get()->filter(fn($r)=>$r->canBeSourced())->values(),
            'suppliers'=>Supplier::prequalified()->orderBy('name')->get(),
            'canSend'=>$request->user()->hasPermission('procurement.approve'),
            'stats'=>[
                'total'=>PurchaseOrder::count(),
                'issued'=>PurchaseOrder::where('status','issued')->count(),
                'received'=>PurchaseOrder::where('status','received')->count(),
                'value'=>PurchaseOrder::sum('total_amount'),
            ],
        ]);
    }

    public function store(Request $request, PurchaseOrderNumberService $numbers, PurchaseOrderSender $sender)
    {
        $data=$request->validate([
            'purchase_request_id'=>['required','exists:purchase_requests,id'],
            'supplier_id'=>['required','exists:suppliers,id'],
            'order_date'=>['required','date'],
            'expected_delivery_date'=>['nullable','date','after_or_equal:order_date'],
            'currency'=>['required','string','size:3'],
        ]);
        $delivery=$request->validate([
            'send_to_supplier'=>['nullable','boolean'],
            'supplier_email'=>['nullable','email','max:190'],
        ]);

        $pr=PurchaseRequest::with(['items','evaluation.awardedQuotation'])->findOrFail($data['purchase_request_id']);

        // After an evaluation, the order goes to the awarded supplier at the quoted price.
        $awarded=$pr->evaluation?->status==='awarded' ? $pr->evaluation->awardedQuotation : null;
        if($pr->evaluation && ! $awarded){
            return back()->with('error','This request is being evaluated: award the contract before raising the purchase order.');
        }
        if($awarded && (int)$awarded->supplier_id!==(int)$data['supplier_id']){
            return back()->with('error','The purchase order must go to the awarded supplier.');
        }

        if($pr->usesAuthorization()){
            if($pr->purchaseOrders()->where('status','!=','cancelled')->exists()){
                return back()->with('error','This request already has a purchase order.');
            }
            if(! $pr->canBeSourced()){
                return back()->with('error',"{$pr->request_number} needs the Executive Director's authorization first.");
            }
            if($refusal=$pr->commitmentRefusal($awarded ? $awarded->total_amount : $pr->estimated_total,$data['currency'])){
                return back()->with('error',$refusal);
            }
        }

        $order=DB::transaction(function() use($data,$pr,$numbers,$awarded){
            if($pr->usesAuthorization() && PurchaseRequest::lockForUpdate()->findOrFail($pr->id)->purchaseOrders()->where('status','!=','cancelled')->exists()){
                throw \Illuminate\Validation\ValidationException::withMessages(['purchase_request_id'=>'This request already has a purchase order.']);
            }
            $po=PurchaseOrder::create([
                ...$data,
                'po_number'=>$numbers->next(),
                'subtotal'=>$awarded ? $awarded->subtotal : $pr->estimated_total,
                'tax_amount'=>$awarded ? $awarded->tax_amount : 0,
                'total_amount'=>$awarded ? $awarded->total_amount : $pr->estimated_total,
                'status'=>'issued',
                'created_by'=>auth()->id(),
            ]);

            foreach($pr->items as $item){
                $po->items()->create([
                    'purchase_request_item_id'=>$item->id,
                    'item_name'=>$item->item_name,
                    'specification'=>$item->specification,
                    'quantity'=>$item->quantity,
                    'unit_price'=>$item->estimated_unit_cost ?? 0,
                    'line_total'=>$item->estimated_total ?? 0,
                    'is_asset'=>$item->is_asset,
                ]);
            }

            $pr->update(['status'=>'ordered']);

            return $po;
        });

        if(empty($delivery['send_to_supplier'])){
            return back()->with('success',"Purchase order {$order->po_number} created. It has not been sent to the supplier yet.");
        }

        return $this->deliver($order,$delivery['supplier_email'] ?? null,$request,$sender,"Purchase order {$order->po_number} created");
    }

    /** The printable local purchase order (LPO). */
    public function pdf(PurchaseOrder $purchaseOrder, PurchaseOrderSender $sender)
    {
        return $sender->pdf($purchaseOrder)->download("LPO-{$purchaseOrder->po_number}.pdf");
    }

    public function send(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderSender $sender)
    {
        abort_if(in_array($purchaseOrder->status,['draft','cancelled'],true),422,'Only an issued purchase order can be sent.');
        $data=$request->validate(['supplier_email'=>['required','email','max:190']]);

        return $this->deliver($purchaseOrder,$data['supplier_email'],$request,$sender);
    }

    private function deliver(PurchaseOrder $order, ?string $email, Request $request, PurchaseOrderSender $sender, ?string $created=null)
    {
        $email=$email ?: $order->supplier?->email;
        if($email && $sender->send($order,$email,$request->user())){
            return back()->with('success',($created ? $created.' and sent' : "{$order->po_number} sent")." to {$order->supplier->name} at {$email}.");
        }

        $response=back()->with('error',$email
            ? "The order could not be emailed to {$email} (check Platform Configuration → Email). Use Send LPO to try again, or download the PDF."
            : 'The supplier has no email address. Use Send LPO and enter one.');

        return $created ? $response->with('success',$created.'.') : $response;
    }
}
