<?php

namespace App\Http\Controllers\Admin\Procurement;

use App\Http\Controllers\Admin\Concerns\BulkDeletesRecords;
use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Supplier;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    use ExportsTables;
    use BulkDeletesRecords;

    protected function bulkDeleteModel(): string
    {
        return Supplier::class;
    }

    public function index(Request $request)
    {
        $query=Supplier::orderBy('name');

        if($search=trim((string)$request->get('search'))){
            $query->where(fn($q)=>$q
                ->where('name','like',"%{$search}%")
                ->orWhere('category','like',"%{$search}%")
                ->orWhere('tin','like',"%{$search}%")
                ->orWhere('contact_person','like',"%{$search}%")
                ->orWhere('email','like',"%{$search}%"));
        }

        if($status=$request->get('status')) $query->where('status',$status);

        if($format=$this->exportFormat($request)){
            return $this->exportTable($format,'Suppliers',$query,[
                'Supplier'=>'name',
                'Category'=>'category',
                'Registration No.'=>'registration_number',
                'TIN'=>'tin',
                'Contact Person'=>'contact_person',
                'Phone'=>'phone',
                'Email'=>'email',
                'Address'=>'address',
                'Performance Score'=>'performance_score',
                'Pre-qualified Until'=>fn($s)=>$s->status==='approved' ? ($s->prequalification_expires_on?->format('Y-m-d') ?? 'No expiry') : '',
                'Status'=>fn($s)=>str_replace('_',' ',(string)$s->status),
            ]);
        }

        $perPage=in_array((int)$request->get('per_page'),[10,20,25,50,100],true)
            ? (int)$request->get('per_page') : 20;

        return view('admin.procurement.suppliers.index',[
            'suppliers'=>$query->paginate($perPage)->withQueryString(),
            'stats'=>[
                'total'=>Supplier::count(),
                'pending'=>Supplier::where('status','pending')->count(),
                'approved'=>Supplier::prequalified()->count(),
                'inactive'=>Supplier::whereIn('status',['inactive','suspended'])->count(),
                'expiring'=>Supplier::where('status','approved')->whereBetween('prequalification_expires_on',[today(),today()->addDays(30)])->count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data=$this->validated($request);

        Supplier::create([
            ...collect($data)->except('bank_account_number')->all(),
            'bank_account_number_encrypted'=>$data['bank_account_number'] ?? null,
            'status'=>'pending',
        ]);

        return back()->with('success','Supplier added. Pre-qualify it before it can quote.');
    }

    public function importTemplate()
    {
        return \App\Services\Procurement\SupplierImporter::templateDownload('supplier_upload_template.csv');
    }

    /** Add many suppliers from a spreadsheet; nothing is saved if any row has a problem. */
    public function import(Request $request, \App\Services\Procurement\SupplierImporter $importer)
    {
        $request->validate(['file'=>['required','file','mimes:csv,txt,xls,xlsx','max:10240']]);

        $result=$importer->import(\Maatwebsite\Excel\Facades\Excel::toArray([], $request->file('file'))[0] ?? []);

        if($result['errors']){
            return back()->with('error','Nothing was imported. Fix these rows and upload the file again.')->with('import_errors',$result['errors']);
        }

        return back()->with('success',$result['created'].' supplier(s) added. Pre-qualify them before they can quote.');
    }

    public function update(Request $request, Supplier $supplier)
    {
        $data=$this->validated($request,$supplier);
        $changes=collect($data)->except('bank_account_number')->all();
        // A blank account number keeps the one on file.
        if(filled($data['bank_account_number'] ?? null)) $changes['bank_account_number_encrypted']=$data['bank_account_number'];
        $supplier->update($changes);

        return back()->with('success','Supplier updated.');
    }

    /** Pre-qualify (approve) a supplier, optionally until a date; only pre-qualified suppliers can quote. */
    public function approve(Request $request, Supplier $supplier)
    {
        $data=$request->validate([
            'prequalification_expires_on'=>['nullable','date','after:today'],
            'prequalification_notes'=>['nullable','string','max:2000'],
        ]);

        $supplier->update($data+[
            'status'=>'approved',
            'prequalified_at'=>now(),
            'prequalified_by'=>$request->user()->id,
        ]);

        return back()->with('success',"{$supplier->name} is pre-qualified".($supplier->prequalification_expires_on ? ' until '.$supplier->prequalification_expires_on->format('d M Y') : '').'.');
    }

    public function status(Request $request, Supplier $supplier)
    {
        $data=$request->validate(['status'=>['required','in:suspended,inactive,pending']]);
        $supplier->update($data);

        return back()->with('success',"{$supplier->name} is now ".$data['status'].'. It cannot quote until pre-qualified again.');
    }

    private function validated(Request $request, ?Supplier $supplier=null): array
    {
        return $request->validate([
            'name'=>['required','string','max:190',\Illuminate\Validation\Rule::unique('suppliers','name')->ignore($supplier?->id)],
            'category'=>['nullable','string','max:150'],
            'registration_number'=>['nullable','string','max:100'],
            'tin'=>['nullable','string','max:100'],
            'contact_person'=>['nullable','string','max:190'],
            'phone'=>['nullable','string','max:30'],
            'email'=>['nullable','email','max:190'],
            'address'=>['nullable','string','max:255'],
            'bank_name'=>['nullable','string','max:190'],
            'bank_account_name'=>['nullable','string','max:190'],
            'bank_account_number'=>['nullable','string','max:100'],
        ]);
    }
}
