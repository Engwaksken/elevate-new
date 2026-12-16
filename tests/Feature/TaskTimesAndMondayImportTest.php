<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class TaskTimesAndMondayImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2026-12-16 10:00:00');
    }

    private function staff(string $name, ?User $supervisor = null): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        if ($supervisor) {
            Employee::create(['user_id' => $user->id, 'supervisor_user_id' => $supervisor->id, 'employee_number' => 'E'.$user->id]);
        }

        return $user;
    }

    private function manager(): User
    {
        $user = $this->staff('Mary Manager');
        $role = Role::firstOrCreate(['slug' => 'planner'], ['name' => 'Planner']);
        $role->permissions()->attach(Permission::firstOrCreate(['slug' => 'tasks.manage'], ['name' => 'Tasks', 'module' => 'tasks'])->id);
        $user->roles()->attach($role);

        return $user;
    }

    /** The layout monday.com uses: board name, then each group with its own header and totals row. */
    private function board(array $rows): UploadedFile
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->fromArray($rows, null, 'A1', true);
        $book->createSheet()->setTitle('updates')->fromArray([['Item ID', 'Item Name', 'Content'], [1, 'Call partners', 'An update']]);
        $path = tempnam(sys_get_temp_dir(), 'mon').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'Outreach.xlsx', null, null, true);
    }

    private function exported(): UploadedFile
    {
        $header = ['Name', 'Subitems', 'Person', 'Status', 'Due Date', 'Priority', 'Notes', 'Budget', 'Item ID (auto generated)'];

        return $this->board([
            ['Outreach plan'],
            ['Everything for the quarter'],
            [],
            ['This month'],
            $header,
            ['Call partners', 'Draft script', 'Nakato Jane', 'Working on it', ExcelDate::PHPToExcel(new \DateTime('2026-12-18 14:30')), 'High', 'Start with Gulu', 500, 9001],
            ['Subitems', 'Name', 'Owner', 'Status', 'Date'],
            ['', 'Draft script', 'Jane Nakato', 'Done', '2026-12-10', ''],
            ['Print flyers', '', 'Peter Okello, Jane Nakato', 'Stuck', '05/01/2027', 'Critical ⚠️', '', '', 9002],
            ['Nobody yet', '', '', '', 'soon', '', '', '', 9003],
            ['', '', '', '', '', '', '', 500],
            [],
            ['Finished'],
            $header,
            ['Book hall', '', 'Jane Nakato', 'Done', ExcelDate::PHPToExcel(new \DateTime('2026-12-01')), 'Low', '', '', 9004],
        ]);
    }

    public function test_tasks_take_a_start_and_due_time(): void
    {
        $jane = $this->staff('Jane Nakato');
        $this->actingAs($jane)->get(route('staff.tasks.index'))->assertOk()->assertSee('tasks[0][due_time]', false)->assertSee('Import from monday.com');
        $add = fn (array $row) => $this->post(route('staff.tasks.store'), ['tasks' => [$row + ['title' => 'Report', 'priority' => 'medium']]]);

        $add(['start_date' => '2026-12-16', 'start_time' => '09:00', 'due_date' => '2026-12-16', 'due_time' => '09:30'])->assertSessionHasNoErrors();
        $late = Task::sole();
        $this->assertSame(['09:00', '09:30'], [$late->timeOf('start'), $late->timeOf('due')]);
        $this->assertTrue($late->isOverdue());

        $add(['title' => 'Later', 'due_date' => '2026-12-16', 'due_time' => '17:00'])->assertSessionHasNoErrors();
        $add(['title' => 'Any time today', 'due_date' => '2026-12-16'])->assertSessionHasNoErrors();
        $page = $this->get(route('staff.tasks.index'))->assertSee('Today, 17:00');
        $this->assertSame(['Report'], $page->viewData('today')['overdue']->pluck('title')->all());
        $this->assertSame(['Later', 'Any time today'], $page->viewData('today')['due_today']->pluck('title')->values()->all());
        $this->assertSame([2, 1], [$page->viewData('stats')['due_today'], $page->viewData('stats')['overdue']]);

        $add(['start_date' => '2026-12-17', 'start_time' => '15:00', 'due_date' => '2026-12-17', 'due_time' => '14:00'])->assertSessionHasErrors('tasks');
        $add(['due_time' => '14:00'])->assertSessionHasErrors('tasks.0.due_date');

        $this->put(route('staff.tasks.update', $late), ['title' => 'Report', 'priority' => 'high', 'status' => 'in_progress', 'due_date' => '2026-12-20', 'due_time' => '08:15'])->assertSessionHasNoErrors();
        $this->assertSame('Sun 20 Dec, 08:15', $late->refresh()->whenLabel('due'));
    }

    public function test_admin_new_task_takes_times(): void
    {
        $activity = Activity::create(['workplan_id' => \App\Models\Workplan::create(['title' => 'Plan'])->id, 'title' => 'Outreach']);
        $this->actingAs($this->manager())->post(route('admin.tasks.store', $activity), ['title' => 'Visit', 'due_date' => '2026-12-18', 'due_time' => '16:45'])->assertSessionHasNoErrors();
        $this->get(route('admin.tasks.index'))->assertOk()->assertSee('18 Dec 2026, 16:45')->assertSee('Import from monday.com');
    }

    public function test_staff_import_their_own_tasks_from_a_monday_export(): void
    {
        $jane = $this->staff('Jane Nakato');
        $this->staff('Peter Okello'); // not on Jane's team
        $upload = fn () => $this->actingAs($jane)->post(route('staff.tasks.import.upload'), ['file' => $this->exported()])->assertSessionHasNoErrors()->headers->get('Location');

        $url = $upload();
        $page = $this->get($url)->assertOk()->assertSee('Outreach plan · This month')->assertSee('18 Dec 2026, 14:30')->assertSee('Budget')->assertSee('Nobody yet: &quot;soon&quot;', false);
        $this->assertCount(5, $page->viewData('tasks'));
        $this->assertSame(0, Task::count());

        $people = collect($page->viewData('people'));
        $this->assertSame(['', 'Jane Nakato', 'Nakato Jane', 'Peter Okello, Jane Nakato'], $people->pluck('name')->all());
        $this->assertSame([null, $jane->id, $jane->id, $jane->id], $people->pluck('user_id')->all());

        $choices = ['skip', (string) $jane->id, (string) $jane->id, (string) $jane->id];
        $all = ['people' => $choices, 'groups' => $page->viewData('groups')->keys()->all(), 'completed' => 1, 'subitems' => 1];
        $this->post($url, $all)->assertRedirect(route('staff.tasks.index', ['view' => 'week']))->assertSessionHas('success');

        $this->assertSame(4, Task::where('assigned_to', $jane->id)->count());
        $call = Task::where('title', 'Call partners')->sole();
        $this->assertSame(['in_progress', 'high', '2026-12-18', '14:30', 'monday:9001', $jane->id],
            [$call->status, $call->priority, $call->due_date->toDateString(), $call->timeOf('due'), $call->external_ref, $call->created_by]);
        $this->assertStringContainsString('Start with Gulu', $call->description);
        $this->assertSame('completed', Task::where('title', 'Call partners: Draft script')->sole()->status);
        $flyers = Task::where('title', 'Print flyers')->sole();
        $this->assertSame(['2027-01-05', 'urgent', 'in_progress'], [$flyers->due_date->toDateString(), $flyers->priority, $flyers->status]);
        $this->assertStringContainsString('Stuck', $flyers->description);
        $hall = Task::where('title', 'Book hall')->sole();
        $this->assertSame(['2026-12-01', '100.00'], [$hall->completed_at->toDateString(), $hall->progress_percent]);

        // The same file again adds nothing, and a used import cannot be replayed.
        $this->post($url, $all)->assertRedirect(route('staff.tasks.index'))->assertSessionHas('error');
        $this->post($upload(), $all)->assertSessionHasErrors('people');
        $this->assertSame(4, Task::count());
    }

    public function test_staff_cannot_import_for_people_outside_their_team_or_open_another_import(): void
    {
        $jane = $this->staff('Jane Nakato');
        $other = $this->staff('Peter Okello');
        $url = $this->actingAs($jane)->post(route('staff.tasks.import.upload'), ['file' => $this->exported()])->headers->get('Location');

        $this->post($url, ['people' => [(string) $other->id, 'none', 'skip', 'skip'], 'groups' => ['Outreach plan · This month', 'Outreach plan · Finished'], 'completed' => 1, 'subitems' => 1])
            ->assertSessionHasErrors('people');
        $this->assertSame(0, Task::count());

        $this->actingAs($other)->get($url)->assertRedirect(route('staff.tasks.index'));
        $this->actingAs($jane)->get(str_replace('/staff/tasks/', '/admin/tasks/', $url))->assertForbidden();
    }

    public function test_managers_import_for_any_staff_member_and_each_gets_one_message(): void
    {
        $manager = $this->manager();
        $jane = $this->staff('Jane Nakato');
        $url = $this->actingAs($manager)->post(route('admin.tasks.import.upload'), ['file' => $this->exported()])->headers->get('Location');
        $this->get($url)->assertOk()->assertSee('Workplan activity');

        $this->post($url, ['people' => ['none', (string) $jane->id, (string) $jane->id, (string) $jane->id], 'groups' => ['Outreach plan · This month']])->assertSessionHas('success');
        // No finished tasks, no subitems, only the chosen group.
        $this->assertEqualsCanonicalizing(['Call partners', 'Print flyers', 'Nobody yet'], Task::pluck('title')->all());
        $this->assertNull(Task::where('title', 'Nobody yet')->sole()->assigned_to);
        $this->assertSame(1, UserNotification::where('user_id', $jane->id)->count());
    }

    public function test_files_that_are_not_an_export_are_refused(): void
    {
        $this->actingAs($this->staff('Jane Nakato'));
        $this->post(route('staff.tasks.import.upload'), ['file' => UploadedFile::fake()->create('a.pdf', 5)])->assertSessionHasErrorsIn('mondayImport', 'file');
        $this->post(route('staff.tasks.import.upload'), ['file' => UploadedFile::fake()->createWithContent('a.xlsx', 'nonsense')])->assertSessionHasErrorsIn('mondayImport', 'file');
        $this->post(route('staff.tasks.import.upload'), ['file' => $this->board([['Budget'], ['Rent', 500]])])->assertSessionHasErrorsIn('mondayImport', 'file');
    }
}
