<?php
namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Http\Request;

class ContractController extends Controller
{
    public function store(Request $request, Employee $employee)
    {
        $data = $request->validate([
            'contract_type'=>['nullable', \Illuminate\Validation\Rule::in(\App\Support\HrOptions::CONTRACT_TYPES)],
            'start_date'=>['required','date'],
            'end_date'=>['nullable','date','after_or_equal:start_date'],
            'gross_salary'=>['nullable','numeric','min:0'],
            'currency'=>['nullable', \Illuminate\Validation\Rule::in(\App\Support\HrOptions::CURRENCIES)],
            'status'=>['required','in:draft,active,expired,terminated'],
            'document'=>['nullable','file','mimes:pdf,doc,docx,jpg,jpeg,png','max:10240'],
        ]);

        if ($request->hasFile('document')) {
            $data['document_path'] = $request->file('document')->store('contracts', 'public');
        }

        $employee->contracts()->create($data);

        return back()->with('success','Contract added.');
    }
}
