<?php

namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ExitClearance;
use App\Models\StaffExit;
use App\Models\User;
use App\Services\ExitClearanceService;
use App\Services\ExitFormService;
use App\Services\StaffExitNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StaffExitController extends Controller
{
    use ExportsTables;

    public function index(Request $request, ExitFormService $forms, ExitClearanceService $clearance)
    {
        $query=StaffExit::with(['employee.user','clearances.responsible','handoverItems','exitForm.recipients'])->latest();

        if($status=$request->get('status')) $query->where('status',$status);

        if($format=$this->exportFormat($request)){
            return $this->exportTable($format,'Staff Exits',$query,[
                'Employee'=>'employee.user.name',
                'Employee No.'=>'employee.employee_number',
                'Exit Type'=>fn($x)=>str_replace('_',' ',(string)$x->exit_type),
                'Notice Date'=>'notice_date',
                'Last Working Day'=>'last_working_date',
                'Reason'=>'reason',
                'Destination'=>'destination_organisation',
                'Destination Department'=>'destination_sector',
                'Clearance'=>fn($x)=>$x->clearances->where('status','cleared')->count().'/'.$x->clearances->count(),
                'Status'=>fn($x)=>str_replace('_',' ',(string)$x->status),
            ]);
        }

        $perPage=in_array((int)$request->get('per_page'),[10,25,50,100],true)
            ? (int)$request->get('per_page') : 25;

        $leads = $clearance->programsLeads();

        return view('admin.hr.exits.index',[
            'exits'=>$query->paginate($perPage)->withQueryString(),
            'employees'=>Employee::with('user')->whereIn('status',['active','probation','on_leave'])->get(),
            'users'=>User::where('user_type','staff')->where('status','active')->orderBy('name')->get(),
            'departments'=>Department::with('head:id,name')->where(fn($q)=>$q->where('is_active',true)->orWhereNull('is_active'))->orderBy('name')->get(),
            'programsLeads'=>$leads,
            'exitTemplate'=>$forms->template(),
            'clearanceService'=>$clearance,
            'stats'=>[
                'total'=>StaffExit::count(),
                'initiated'=>StaffExit::where('status','initiated')->count(),
                'completed'=>StaffExit::where('status','completed')->count(),
                'exiting'=>Employee::where('status','exiting')->count(),
            ],
        ]);
    }

    public function store(Request $request, ExitClearanceService $service, StaffExitNotifier $notifier, ExitFormService $forms)
    {
        $data=$request->validate([
            'employee_id'=>['required','exists:employees,id'],
            'exit_type'=>['required','in:resignation,end_of_contract,termination,retirement,transfer,new_organisation,other'],
            'notice_date'=>['nullable','date'],
            'last_working_date'=>['required','date'],
            'reason'=>['nullable','string'],
            'destination_organisation'=>['nullable','string','max:190'],
            'new_role'=>['nullable','string','max:190'],
            'destination_sector'=>['nullable','string','max:190'],
            'handover_user_id'=>['nullable','exists:users,id'],
            'departments'=>['nullable','array'],
            'departments.*'=>['integer','exists:departments,id'],
            'programs_lead_user_id'=>['required',Rule::exists('users','id')->where('status','active')],
            'send_exit_form'=>['nullable','boolean'],
            'exit_form'=>['nullable','file','mimes:pdf','max:20480'],
        ],[
            'programs_lead_user_id.required'=>'Choose the Programs Lead who gives the final clearance sign-off.',
        ],['destination_sector'=>'destination department','exit_form'=>'exit form']);

        $sendForm = $request->boolean('send_exit_form') || $request->hasFile('exit_form');
        if ($sendForm && ! $request->hasFile('exit_form') && ! $forms->template()) {
            throw ValidationException::withMessages(['exit_form'=>'Upload an exit form, or save an exit form template first.']);
        }

        $exit = DB::transaction(function () use ($data, $service) {
            $exit=StaffExit::create(collect($data)->except(['departments','send_exit_form','exit_form'])->all()+['status'=>'initiated']);
            $service->createRoute($exit, $data['departments'] ?? [], (int) $data['programs_lead_user_id']);
            $exit->employee()->update(['status'=>'exiting']);

            return $exit;
        });

        $exit = $exit->fresh(['employee.user','employee.supervisor','clearances']);
        $notifier->started($exit);
        $service->advance($exit);

        $message = 'Staff exit process started. '.($exit->currentClearance()?->clearance_area ?? 'The first department').' has been asked to sign the clearance.';

        if ($sendForm) {
            try {
                $forms->send($exit, $request->user(), $request->file('exit_form'));
                $message .= ' The exit form was sent to '.($exit->employee?->user?->name ?? 'them').' to sign.';
            } catch (ValidationException $e) {
                return back()->with('success', $message)->with('error', 'The exit form could not be sent: '.collect($e->errors())->flatten()->first());
            }
        }

        return back()->with('success', $message);
    }

    /** HR signs a clearance step (normally on behalf of a department that cannot). */
    public function clear(Request $request, StaffExit $exit, ExitClearanceService $service)
    {
        $data = $request->validate([
            'clearance_id'=>['required','integer'],
            'remarks'=>['nullable','string','max:2000'],
        ]);
        $clearance=$exit->clearances()->findOrFail($data['clearance_id']);
        abort_unless($service->canSign($request->user(), $clearance), 403);

        $service->sign($clearance, $request->user(), $request->user()->name.' (HR, on behalf of '.$clearance->clearance_area.')', $data['remarks'] ?? null);

        return back()->with('success','Clearance signed and passed on.');
    }

    /** Send (or resend) the exit form for an exit already in progress. */
    public function sendForm(Request $request, StaffExit $exit, ExitFormService $forms)
    {
        $request->validate(['exit_form'=>['nullable','file','mimes:pdf','max:20480']]);
        abort_if($exit->status === 'completed', 422, 'This exit is already complete.');

        if (! $request->hasFile('exit_form') && ! $forms->template()) {
            throw ValidationException::withMessages(['exit_form'=>'Upload an exit form, or save an exit form template first.']);
        }

        $forms->send($exit, $request->user(), $request->file('exit_form'));

        return back()->with('success','Exit form sent to '.($exit->employee?->user?->name ?? 'the staff member').' to sign.');
    }

    public function complete(StaffExit $exit, ExitClearanceService $service, StaffExitNotifier $notifier)
    {
        if ($exit->status === 'completed') {
            return back()->with('error', 'This exit is already complete.');
        }
        if ($outstanding = $service->outstanding($exit)) {
            return back()->with('error', 'This exit cannot be completed yet. Still to sign: '.implode(', ', $outstanding).'.');
        }

        $exit->update(['status'=>'completed']);
        // Tell them before the account is switched off (email still reaches them).
        $notifier->completed($exit);
        $exit->employee()->update(['status'=>'exited']);
        $exit->employee->user()->update(['status'=>'inactive']);

        return back()->with('success','Staff exit completed and account deactivated.');
    }

    /* --------------------------------------------------------- exit form template */

    public function uploadTemplate(Request $request, ExitFormService $forms)
    {
        $request->validate(['template'=>['required','file','mimes:pdf','max:20480']], [], ['template'=>'exit form template']);
        $forms->saveTemplate($request->file('template'));

        return back()->with('success','Exit form template saved. It will be sent to staff when you start an exit.');
    }

    public function template(ExitFormService $forms)
    {
        return $forms->templateResponse();
    }

    public function removeTemplate(ExitFormService $forms)
    {
        $forms->removeTemplate();

        return back()->with('success','Exit form template removed.');
    }
}
