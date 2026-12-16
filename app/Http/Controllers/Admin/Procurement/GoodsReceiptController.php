<?php
namespace App\Http\Controllers\Admin\Procurement;

use App\Http\Controllers\Controller;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class GoodsReceiptController extends Controller
{
    public function store(Request $request, PurchaseOrder $purchaseOrder)
    {
        if(! in_array($purchaseOrder->status,['issued','partially_received'],true)){
            return back()->with('error','This order is not waiting for a delivery.');
        }

        $data=$request->validate([
            'received_date'=>['required','date'],
            'delivery_note_reference'=>['nullable','string','max:190'],
            'remarks'=>['nullable','string'],
            'items'=>['required','array'],
            'items.*.purchase_order_item_id'=>['required','distinct',Rule::exists('purchase_order_items','id')->where('purchase_order_id',$purchaseOrder->id)],
            'items.*.quantity_received'=>['required','numeric','min:0'],
            'items.*.quantity_accepted'=>['required','numeric','min:0'],
            'items.*.quantity_rejected'=>['nullable','numeric','min:0'],
            'items.*.condition_notes'=>['nullable','string'],
        ]);

        $complete=DB::transaction(function() use($data,$purchaseOrder){
            $receipt=GoodsReceipt::create([
                'receipt_number'=>'GRN-'.now()->format('YmdHis'),
                'purchase_order_id'=>$purchaseOrder->id,
                'received_date'=>$data['received_date'],
                'received_by'=>auth()->id(),
                'delivery_note_reference'=>$data['delivery_note_reference'] ?? null,
                'remarks'=>$data['remarks'] ?? null,
                'status'=>'confirmed',
            ]);

            foreach($data['items'] as $item){
                $receipt->items()->create($item);
            }

            $complete=$purchaseOrder->items()->with('receiptItems')->get()->every(fn($item)=>$item->accepted()>=(float)$item->quantity);
            $purchaseOrder->update(['status'=>$complete ? 'received' : 'partially_received']);
            if($complete) $purchaseOrder->purchaseRequest()->update(['status'=>'received']);

            return $complete;
        });

        return back()->with('success',$complete ? 'Goods receipt confirmed. The order is fully delivered.' : 'Goods receipt confirmed. The order stays open for the items still to come.');
    }
}
