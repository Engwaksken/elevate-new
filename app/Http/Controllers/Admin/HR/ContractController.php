<?php
namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmploymentContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ContractController extends Controller
{
    /** Contracts are private: never the public disk, where anyone with the link could open them. */
    public const DISK = 'local';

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
            $data['document_path'] = $request->file('document')->store('contracts', self::DISK);
        }

        $employee->contracts()->create($data);

        return back()->with('success','Contract added.');
    }

    public function document(EmploymentContract $contract)
    {
        abort_unless($contract->document_path && Storage::disk(self::DISK)->exists($contract->document_path), 404);

        return Storage::disk(self::DISK)->download($contract->document_path, 'contract-'.$contract->id.'.'.pathinfo($contract->document_path, PATHINFO_EXTENSION));
    }
}
