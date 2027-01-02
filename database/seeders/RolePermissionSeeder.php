<?php
namespace Database\Seeders;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
class RolePermissionSeeder extends Seeder {
    public function run(): void {
        $roles=[
            ['Super Administrator','super-administrator'],['Administrator','administrator'],['Communications Lead','communications-lead'],['Programs Lead','programs-lead'],['Program Manager','program-manager'],['Program Officer','program-officer'],['M&E / MEAL Lead','meal-lead'],['M&E Officer','me-officer'],['Operations Lead','operations-lead'],['Operations Officer','operations-officer'],['Instructor / Trainer','instructor'],['Mentorship Coordinator','mentorship-coordinator'],['Career Coach','career-coach'],['Jobs / Placement Officer','placement-officer'],['Library Administrator','library-administrator'],['HR','hr'],['Procurement Officer','procurement-officer'],['Asset / Stores Officer','asset-stores-officer'],['Finance','finance'],['Accountant','accountant'],['Consultant','consultant'],['Viewer','viewer'],['Student / Learner','student'],['Graduate / Alumni','alumni'],['Job Seeker','job-seeker'],['Mentor','mentor'],['Employer','employer'],['IT Support','it-lead'],['Executive Director','executive-director'],['Board Member','board-member'],['Board Chair','board-chair'],['Safeguarding Officer','safeguarding-officer'],['Office Assistant','office-assistant']
        ];
        foreach($roles as [$name,$slug]) Role::updateOrCreate(['slug'=>$slug],['name'=>$name,'is_system'=>true]);
        $permissions=['users.view','users.create','users.edit','users.delete','roles.manage','permissions.manage','notifications.send','programmes.view','programmes.manage','cohorts.view','cohorts.manage','courses.view','courses.create','courses.edit','courses.delete','students.view','students.edit','mentors.view','mentors.manage','mentorship.match','jobs.view','jobs.manage','employers.approve','library.manage','workplans.view','workplans.create','workplans.edit','workplans.approve','milestones.manage','activities.manage','tasks.manage','indicators.view','indicators.manage','indicators.verify','meal.view','meal.manage','calendar.manage','hr.view','hr.manage','leave.view','leave.approve','appraisals.view','appraisals.manage','staff_exit.manage','assets.view','assets.manage','assets.dispose','procurement.view','procurement.create','procurement.approve','procurement.receive','reports.view','reports.export','settings.manage','it_support_tickets.view','it_support_tickets.manage','employees.view','employees.manage','finance.view','finance.manage','finance.approve','concept_notes.approve','payroll.prepare','administration.view','administration.manage','refunds.request'];
        foreach($permissions as $slug) Permission::updateOrCreate(['slug'=>$slug],['name'=>ucwords(str_replace(['.','_'],' ',$slug)),'module'=>explode('.',$slug)[0]]);
        // Refund claims are an employee self-service action, not a Finance-only privilege.
        $refundRequest = Permission::where('slug', 'refunds.request')->value('id');
        Role::whereNotIn('slug', \App\Http\Controllers\Admin\UserController::PARTICIPANT_ROLE_SLUGS)
            ->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$refundRequest]));
        foreach (['cms.manage', 'timetable.manage'] as $slug) Permission::firstOrCreate(['slug' => $slug], ['name' => ucwords(str_replace('.', ' ', $slug)), 'module' => explode('.', $slug)[0]]);
        $super=Role::where('slug','super-administrator')->firstOrFail();
        $super->permissions()->sync(Permission::pluck('id'));
        Role::where('slug','administrator')->first()?->permissions()->syncWithoutDetaching(
            Permission::whereIn('slug',['roles.manage','permissions.manage','notifications.send','users.delete'])->pluck('id')
        );
        $viewer=Role::where('slug','viewer')->firstOrFail();
        $viewer->permissions()->sync(Permission::where('slug','like','%.view')->pluck('id'));
        $itSupportPermissions=Permission::whereIn('slug',['it_support_tickets.view','it_support_tickets.manage'])->pluck('id');
        Role::whereIn('slug',['it-lead','it-assistant'])->each(function (Role $role) use ($itSupportPermissions): void {
            $role->permissions()->syncWithoutDetaching($itSupportPermissions);
        });
        // Programme delivery roles (see App\Support\ProgrammeRoles and the 2026_12_09 grant migration).
        foreach (\App\Support\ProgrammeRoles::grants() as $slug=>$grants) {
            $role=Role::where('slug',$slug)->first();
            if (! $role) continue;
            if (blank($role->description)) $role->update(['description'=>\App\Support\ProgrammeRoles::DESCRIPTIONS[$slug] ?? null]);
            $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug',$grants)->pluck('id'));
        }
        // Employee directory (see App\Support\EmployeeDirectoryAccess and the 2026_12_17 migration).
        $employeePermissions=Permission::whereIn('slug',['employees.view','employees.manage'])->pluck('id');
        Role::whereIn('slug',\App\Support\EmployeeDirectoryAccess::MANAGER_ROLES)->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching($employeePermissions));
        // Finance module (see the 2026_12_19 migration).
        foreach (['finance'=>['finance.view','finance.manage','finance.approve'],'accountant'=>['finance.view','finance.manage','procurement.view'],'executive-director'=>['finance.view','finance.approve'],'operations-lead'=>['finance.view']] as $slug=>$grants) {
            Role::where('slug',$slug)->first()?->permissions()->syncWithoutDetaching(Permission::whereIn('slug',$grants)->pluck('id'));
        }
        // Payroll: HR prepares it, finance processes it (see App\Support\PayrollAccess).
        Role::where('slug','hr')->first()?->permissions()->syncWithoutDetaching(Permission::where('slug','payroll.prepare')->pluck('id'));
        // Concept note approval (see the 2026_12_20 migration).
        Role::whereIn('slug',['executive-director','programs-lead','operations-lead'])->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug',['concept_notes.approve'])->pluck('id')));
        // The Communications Lead looks after events (see App\Support\EventAccess).
        Role::where('slug','communications-lead')->first()?->permissions()->syncWithoutDetaching(Permission::where('slug','calendar.manage')->pluck('id'));
        Role::where('slug','placement-officer')->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug',\App\Support\RoleDashboards::PLACEMENT_PERMISSIONS)->pluck('id')));
        // Operations dashboard (see the 2026_12_31_000016 migration).
        $board = Permission::firstOrCreate(['slug'=>'operations.board'],['name'=>'Operations Board Snapshot','module'=>'operations']);
        Role::whereIn('slug',['board-member','board-chair','executive-director','operations-lead','operations-officer'])->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching([$board->id]));
        // Planning and performance framework (see the 2026_12_31_000026 migration).
        foreach (['planning.monitor'=>'Planning Monitor','planning.manage'=>'Planning Manage','planning.approve'=>'Planning Approve'] as $slug=>$name) {
            Permission::firstOrCreate(['slug'=>$slug],['name'=>$name,'module'=>'planning']);
        }
        Role::firstOrCreate(['slug'=>'pm-team-lead'],['name'=>'PM / Team Lead','is_system'=>true]);
        foreach (\App\Support\PlanningAccess::ROLE_GRANTS as $slug=>$grants) {
            Role::where('slug',$slug)->first()?->permissions()->syncWithoutDetaching(Permission::whereIn('slug',$grants)->pluck('id'));
        }
        // Fundraising and income (see the 2026_12_31_000029 migration).
        foreach (\App\Support\FundingAccess::PERMISSIONS as $slug=>$name) {
            Permission::firstOrCreate(['slug'=>$slug],['name'=>$name,'module'=>'fundraising']);
        }
        foreach (\App\Support\FundingAccess::ROLE_GRANTS as $slug=>$grants) {
            Role::where('slug',$slug)->first()?->permissions()->syncWithoutDetaching(Permission::whereIn('slug',$grants)->pluck('id'));
        }
        // Staff attendance (see the 2026_12_31_000032 migration).
        foreach (\App\Support\AttendanceAccess::PERMISSIONS as $slug=>$name) {
            Permission::firstOrCreate(['slug'=>$slug],['name'=>$name,'module'=>'attendance']);
        }
        foreach (\App\Support\AttendanceAccess::ROLE_GRANTS as $slug=>$grants) {
            Role::where('slug',$slug)->first()?->permissions()->syncWithoutDetaching(Permission::whereIn('slug',$grants)->pluck('id'));
        }
        // Office administration registers and stores (see the 2026_12_31_000017 migration).
        Role::whereIn('slug',['executive-director','operations-lead','operations-officer'])->each(fn (Role $role) => $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug',['administration.view','administration.manage'])->pluck('id')));
        // Procurement Admin access (see the 2026_10_07 grant migration).
        foreach (['procurement-officer'=>['procurement.view','procurement.create','procurement.approve','procurement.receive'],'finance'=>['procurement.view','procurement.approve']] as $slug=>$grants) {
            Role::where('slug',$slug)->first()?->permissions()->syncWithoutDetaching(Permission::whereIn('slug',$grants)->pluck('id'));
        }
    }
}
