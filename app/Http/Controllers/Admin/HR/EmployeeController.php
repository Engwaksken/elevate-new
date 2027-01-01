<?php

namespace App\Http\Controllers\Admin\HR;

use App\Http\Controllers\Admin\Concerns\BulkDeletesRecords;
use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Employee;
use App\Models\StaffDocument;
use App\Models\HrDocumentRequirement;
use App\Models\HrPolicyAssignment;
use App\Models\Position;
use App\Models\User;
use App\Services\AuditService;
use App\Services\HR\EmployeeProvisioner;
use App\Services\HR\HrComplianceService;
use App\Support\EmployeeDirectoryAccess;
use App\Support\EmployeeNumber;
use App\Support\PersonalDetails;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    use ExportsTables;
    use BulkDeletesRecords;

    protected function bulkDeleteModel(): string
    {
        return Employee::class;
    }

    public function index(Request $request)
    {
        // Staff accounts are the employees; "All records" also shows older records
        // whose account is no longer a staff account.
        $showAll=$request->get('people')==='all';
        $staffOnly=fn($q)=>$q->whereHas('user',fn($u)=>$u->where('user_type','staff'));

        $query=Employee::with(['user.profile','supervisor'])->orderBy(User::select('name')->whereColumn('users.id','employees.user_id')->limit(1))->orderBy('id');
        // Disability details are for people who manage employee records.
        $canSeeDisability=EmployeeDirectoryAccess::canManage($request->user());
        if(! $showAll) $staffOnly($query);
        if($department=$request->get('department')) $query->where('department_id',$department);

        if($search=trim((string)$request->get('search'))){
            $query->where(function($q) use($search){
                $q->where('employee_number','like',"%{$search}%")
                    ->orWhere('employment_type','like',"%{$search}%")
                    ->orWhere('work_location','like',"%{$search}%")
                    ->orWhereIn('department_id',Department::where('name','like',"%{$search}%")->pluck('id'))
                    ->orWhereIn('position_id',Position::where('title','like',"%{$search}%")->pluck('id'))
                    ->orWhereHas('user',fn($u)=>$u
                        ->where('name','like',"%{$search}%")
                        ->orWhere('email','like',"%{$search}%"));
            });
        }

        if($status=$request->get('status')) $query->where('status',$status);

        if($request->filled('gender') || ($canSeeDisability && $request->filled('pwd'))){
            $query->whereHas('user',fn($u)=>PersonalDetails::filterUsers($u,$request,$canSeeDisability));
        }

        if($format=$this->exportFormat($request)){
            $departments=Department::pluck('name','id');
            $positions=Position::pluck('title','id');

            $no=0;

            return $this->exportTable($format,'Employees',$query,[
                'No.'=>function() use(&$no){ return ++$no; },
                'Employee'=>'user.name',
                'Email'=>'user.email',
                'Employee No.'=>'employee_number',
                'Gender'=>fn($e)=>PersonalDetails::genderLabel($e->user?->profile,''),
                ...($canSeeDisability ? [
                    'Date of birth'=>fn($e)=>PersonalDetails::birthDateLabel($e->user?->profile,''),
                    'PWD'=>fn($e)=>$e->user?->profile?->is_pwd ? 'Yes' : 'No',
                    'Type of impairment'=>fn($e)=>PersonalDetails::impairmentsLabel($e->user?->profile),
                ] : []),
                'Department'=>fn($e)=>$departments[$e->department_id]??'',
                'Job title'=>fn($e)=>$positions[$e->position_id]??'',
                'Employment Type'=>fn($e)=>str_replace('_',' ',(string)$e->employment_type),
                'Location'=>'work_location',
                'Start Date'=>'start_date',
                'Probation Ends'=>'probation_end_date',
                'Status'=>fn($e)=>str_replace('_',' ',(string)$e->status),
            ]);
        }

        $perPage=in_array((int)$request->get('per_page'),[10,25,50,100],true)
            ? (int)$request->get('per_page') : 25;

        $employees=$query->paginate($perPage)->withQueryString();
        $compliance=app(HrComplianceService::class)->summary($employees->getCollection()->pluck('user')->filter()->values())
            ->keyBy(fn($row)=>$row['user']->id);

        $base=fn()=>$showAll ? Employee::query() : $staffOnly(Employee::query());
        $provisioner=app(EmployeeProvisioner::class);

        return view('admin.hr.employees.index',[
            'employees'=>$employees,
            'compliance'=>$compliance,
            'departmentNames'=>Department::pluck('name','id'),
            'positionNames'=>Position::pluck('title','id'),
            // Staff without a record yet (for "New employee"); any staff member may supervise.
            'users'=>$provisioner->missingStaffQuery()->orderBy('name')->get(['id','name','email']),
            'supervisors'=>User::where('user_type','staff')->orderBy('name')->get(['id','name']),
            'missingStaff'=>$provisioner->missingStaffQuery()->count(),
            'nextNumber'=>EmployeeNumber::next(),
            'departments'=>Department::where('is_active',true)->orderBy('name')->get(),
            'positions'=>Position::where('is_active',true)->orderBy('title')->get(),
            'showAll'=>$showAll,
            'stats'=>[
                'total'=>$base()->count(),
                'active'=>$base()->where('status','active')->count(),
                'probation'=>$base()->where('status','probation')->count(),
                'on_leave'=>$base()->where('status','on_leave')->count(),
                'female'=>$base()->whereHas('user.profile',fn($p)=>$p->where('gender','female'))->count(),
                'male'=>$base()->whereHas('user.profile',fn($p)=>$p->where('gender','male'))->count(),
                'no_gender'=>$base()->whereDoesntHave('user.profile',fn($p)=>$p->whereNotNull('gender'))->count(),
                'pwd'=>$canSeeDisability ? $base()->whereHas('user.profile',fn($p)=>$p->where('is_pwd',true))->count() : null,
            ],
        ]);
    }

    public function store(Request $request, HrComplianceService $compliance, AuditService $audit)
    {
        $details=PersonalDetails::validated($request,User::find($request->input('user_id'))?->profile)+PersonalDetails::birthDate($request);
        $data=$this->validated($request);
        $data['employee_number']=$data['employee_number'] ?? EmployeeNumber::next();
        $employee=Employee::create($data);
        \App\Support\RoleJobTitles::fillBlank($employee);
        if($employee->user) PersonalDetails::save($employee->user,$details);
        $audit->log('employees','created',$employee,[],$employee->fresh()->toArray());

        $shared=$employee->user ? $compliance->onboard($employee->user,$request->user()) : 0;

        return back()->with('success',"Employee {$employee->employee_number} created.".($shared ? " {$shared} onboarding polic".($shared===1?'y':'ies')." shared with them." : ''));
    }

    public function update(Request $request, Employee $employee, AuditService $audit)
    {
        $old=$employee->toArray();
        // A record always stays with its own account.
        $request->merge(['user_id'=>$employee->user_id]);
        $details=PersonalDetails::validated($request,$employee->user?->profile)+PersonalDetails::birthDate($request);
        $employee->update($this->validated($request,$employee));
        if($employee->user) PersonalDetails::save($employee->user,$details);
        \App\Support\RoleJobTitles::fillBlank($employee->fresh());
        $audit->log('employees','updated',$employee,$old,$employee->fresh()->toArray());

        return back()->with('success','Employee record updated.');
    }

    /**
     * Remove a record from the directory. Contracts, leave, appraisals and KPIs
     * recorded against it go too; the person's user account is kept.
     */
    public function destroy(Employee $employee, AuditService $audit)
    {
        $name=$employee->user?->name ?? $employee->employee_number;
        $old=$employee->toArray();
        $employee->delete();
        $audit->log('employees','deleted',null,$old,[]);

        return redirect()->route('admin.hr.employees.index')->with('success',"{$name} was removed from the employee directory. Their user account was not changed.");
    }

    /** Add every staff account that has no employee record yet. */
    public function syncStaff(EmployeeProvisioner $provisioner)
    {
        $added=$provisioner->syncAllStaff();
        $titled=$provisioner->fillBlankJobTitles();
        $message=$added ? "{$added} staff member(s) added to the directory with automatic employee numbers." : 'Every staff member already has an employee record.';

        return back()->with('success',$message.($titled ? " {$titled} blank job title(s) filled from staff roles." : ''));
    }

    public function show(Employee $employee, HrComplianceService $compliance)
    {
        $employee->load(['user.profile','supervisor','contracts']);
        $user=$employee->user;

        return view('admin.hr.employees.show',[
            'employee'=>$employee,
            'department'=>Department::find($employee->department_id),
            'position'=>Position::find($employee->position_id),
            'documents'=>$user ? StaffDocument::with('requirement')->where('user_id',$user->id)->latest()->get() : collect(),
            'missing'=>$user ? $compliance->missingDocuments($user) : collect(),
            'policies'=>$user ? HrPolicyAssignment::with('policy')->where('user_id',$user->id)->latest()->get() : collect(),
            'requirements'=>HrDocumentRequirement::where('is_active',true)->orderBy('position')->get(),
            'supervisors'=>User::where('user_type','staff')->orderBy('name')->get(['id','name']),
            'departments'=>Department::where('is_active',true)->orderBy('name')->get(),
            'positions'=>Position::where('is_active',true)->orderBy('title')->get(),
        ]);
    }

    private function validated(Request $request, ?Employee $employee=null): array
    {
        // "Other (specify)" on the work-location dropdown: the typed location is stored.
        if ($request->input('work_location') === \App\Support\HrOptions::OTHER) {
            $request->validate(['work_location_other' => ['required', 'string', 'max:190']], [], ['work_location_other' => 'work location']);
            $request->merge(['work_location' => trim((string) $request->input('work_location_other'))]);
        }

        // "New job title" on the job title dropdown: reuse a position with that title or add it.
        if ($request->input('position_id') === 'new') {
            $title = trim((string) $request->validate(['new_position_title' => ['required', 'string', 'max:150']], [], ['new_position_title' => 'job title'])['new_position_title']);
            $position = Position::whereRaw('LOWER(title) = ?', [mb_strtolower($title)])->first()
                ?? Position::create(['title' => $title, 'department_id' => $request->integer('department_id') ?: null, 'is_active' => true]);
            if (! $position->is_active) {
                $position->update(['is_active' => true]);
            }
            $request->merge(['position_id' => $position->id]);
        }

        return $request->validate([
            // New records are for staff accounts; an edit keeps whichever account the record has.
            'user_id'=>['required',Rule::unique('employees','user_id')->ignore($employee?->id),
                $employee ? Rule::exists('users','id') : Rule::exists('users','id')->where('user_type','staff')],
            // Blank on a new record: the next automatic number (EmployeeNumber) is used.
            'employee_number'=>[$employee ? 'required' : 'nullable','string','max:50',Rule::unique('employees','employee_number')->ignore($employee?->id)],
            // New placements need an active department; an edit may keep the current (since deactivated) one.
            'department_id'=>['nullable',Rule::exists('departments','id')->where(fn($q)=>$q->where('is_active',true)
                ->when($employee?->department_id,fn($w,$current)=>$w->orWhere('id',$current)))],
            'position_id'=>['nullable','exists:positions,id'],
            'supervisor_user_id'=>['nullable','exists:users,id'],
            // From the list; a value saved before the list existed may be kept.
            'employment_type'=>['nullable','string','max:100',Rule::in(array_values(array_filter([...\App\Support\HrOptions::EMPLOYMENT_TYPES, $employee?->employment_type])))],
            'work_location'=>['nullable','string','max:190'],
            'start_date'=>['nullable','date'],
            'probation_end_date'=>['nullable','date','after_or_equal:start_date'],
            'status'=>['required','in:active,probation,on_leave,suspended,exiting,exited'],
            'emergency_contact_name'=>['nullable','string','max:190'],
            'emergency_contact_phone'=>['nullable','string','max:60'],
        ]);
    }
}
