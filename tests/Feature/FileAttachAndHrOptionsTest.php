<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\DocumentFile;
use App\Models\DocumentFolder;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\FilePickers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FileAttachAndHrOptionsTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $name, array $permissions = []): User
    {
        $user = User::factory()->create(['name' => $name, 'user_type' => 'staff', 'status' => 'active', 'email_verified_at' => now()]);
        if ($permissions) {
            $role = Role::firstOrCreate(['slug' => 'hr'], ['name' => 'HR']);
            $role->permissions()->syncWithoutDetaching(collect($permissions)->map(fn ($slug) => Permission::firstOrCreate(
                ['slug' => $slug], ['name' => $slug, 'module' => 'hr'],
            )->id)->all());
            $user->roles()->attach($role);
        }

        return $user;
    }

    private function admin(): User
    {
        $user = $this->staff('Ada Admin');
        $user->roles()->attach(Role::firstOrCreate(['slug' => 'administrator'], ['name' => 'Administrator']));

        return $user;
    }

    /* ------------------------------------------------------------- HR dropdowns */

    public function test_contract_and_employee_forms_offer_the_fixed_choices(): void
    {
        $hr = $this->staff('Harriet HR', ['hr.view', 'hr.manage']);
        Employee::create(['user_id' => $this->staff('Eve Employee')->id, 'employee_number' => 'E-1']);

        $page = $this->actingAs($hr)->get(route('admin.hr.employees.index'))->assertOk();
        $page->assertSee('<select id="contract-type-', false)
            ->assertSee('<option value="Employment">Employment</option>', false)
            ->assertSee('<option value="Consultant">Consultant</option>', false)
            ->assertSee('<option value="Agreement">Agreement</option>', false)
            ->assertSee('<option value="UGX" selected>UGX</option>', false)
            ->assertSee('<option value="USD" >USD</option>', false)
            ->assertDontSee('<input name="contract_type">', false)
            ->assertSee('name="work_location" data-work-location-select', false);
        foreach (['WITU-Kampala', 'WITU-Gulu', 'WITU-Cadence', 'WITU/Hive Colab', 'Hybrid', 'Other (specify)'] as $location) {
            $page->assertSee($location);
        }
    }

    public function test_contracts_only_accept_the_listed_type_and_currency(): void
    {
        $hr = $this->staff('Harriet HR', ['hr.view', 'hr.manage']);
        $employee = Employee::create(['user_id' => $this->staff('Eve Employee')->id, 'employee_number' => 'E-1']);
        $base = ['start_date' => '2027-01-01', 'status' => 'active'];

        $this->actingAs($hr)->post(route('admin.hr.contracts.store', $employee), $base + ['contract_type' => 'Freelance', 'currency' => 'EUR'])
            ->assertSessionHasErrors(['contract_type', 'currency']);

        $this->post(route('admin.hr.contracts.store', $employee), $base + ['contract_type' => 'Consultant', 'currency' => 'USD'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employment_contracts', ['employee_id' => $employee->id, 'contract_type' => 'Consultant', 'currency' => 'USD']);
    }

    public function test_work_location_saves_a_listed_site_or_the_typed_other(): void
    {
        $hr = $this->staff('Harriet HR', ['hr.view', 'hr.manage']);

        $this->actingAs($hr)->post(route('admin.hr.employees.store'), [
            'user_id' => $this->staff('Gulu Staff')->id, 'employee_number' => 'E-10', 'status' => 'active', 'work_location' => 'WITU-Gulu',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('employees', ['employee_number' => 'E-10', 'work_location' => 'WITU-Gulu']);

        $other = $this->staff('Field Staff');
        $this->post(route('admin.hr.employees.store'), [
            'user_id' => $other->id, 'employee_number' => 'E-11', 'status' => 'active', 'work_location' => \App\Support\HrOptions::OTHER,
        ])->assertSessionHasErrors('work_location_other');

        $this->post(route('admin.hr.employees.store'), [
            'user_id' => $other->id, 'employee_number' => 'E-11', 'status' => 'active',
            'work_location' => \App\Support\HrOptions::OTHER, 'work_location_other' => ' Lira field office ',
        ])->assertSessionHasNoErrors();
        $employee = Employee::where('employee_number', 'E-11')->firstOrFail();
        $this->assertSame('Lira field office', $employee->work_location);

        // The edit form shows the typed location under "Other (specify)".
        $this->get(route('admin.hr.employees.show', $employee))->assertOk()
            ->assertSee('value="Lira field office"', false)
            ->assertSee('<option value="__other" selected>Other (specify)</option>', false);
    }

    /* ------------------------------------------------- document library picker */

    public function test_library_picker_lists_only_what_the_user_can_open(): void
    {
        Storage::fake('local');
        $member = $this->staff('Mark Member');
        $outsider = $this->staff('Olga Outsider');
        $finance = Department::create(['name' => 'Finance Unit', 'code' => 'TFIN', 'is_active' => true]);
        $programmes = Department::create(['name' => 'Programmes Unit', 'code' => 'TPRG', 'is_active' => true]);
        Employee::create(['user_id' => $member->id, 'employee_number' => 'E1', 'department_id' => $finance->id]);
        Employee::create(['user_id' => $outsider->id, 'employee_number' => 'E2', 'department_id' => $programmes->id]);

        $this->actingAs($member)->post(route('staff.documents.upload', $finance), [
            'files' => [UploadedFile::fake()->createWithContent('Budget 2027.pdf', '%PDF-1.4 budget')],
        ])->assertSessionHas('success');
        $reports = DocumentFolder::create(['department_id' => $finance->id, 'name' => 'Reports', 'created_by' => $member->id]);
        $this->post(route('staff.documents.upload', $finance), [
            'folder_id' => $reports->id, 'files' => [UploadedFile::fake()->createWithContent('Q1 report.docx', 'q1')],
        ])->assertSessionHas('success');
        $budget = DocumentFile::where('name', 'Budget 2027.pdf')->firstOrFail();

        // Home: sites and recent files.
        $this->getJson(route('staff.documents.picker'))->assertOk()
            ->assertJsonPath('sites.0.name', 'Finance Unit')
            ->assertJsonCount(1, 'sites')
            ->assertJsonFragment(['name' => 'Budget 2027.pdf', 'url' => route('staff.documents.download', $budget)]);

        // Inside the site: the folder and the root file; inside the folder: its file.
        $this->getJson(route('staff.documents.picker', ['site' => $finance->id]))->assertOk()
            ->assertJsonPath('folders.0.name', 'Reports')
            ->assertJsonPath('files.0.name', 'Budget 2027.pdf')
            ->assertJsonCount(1, 'files');
        $this->getJson(route('staff.documents.picker', ['site' => $finance->id, 'folder' => $reports->id]))->assertOk()
            ->assertJsonPath('files.0.name', 'Q1 report.docx')
            ->assertJsonPath('crumbs.1.label', 'Reports');

        // Search.
        $this->getJson(route('staff.documents.picker', ['q' => 'q1']))->assertOk()
            ->assertJsonCount(1, 'files')->assertJsonPath('files.0.name', 'Q1 report.docx');

        // Someone from another department sees nothing of Finance and cannot browse it.
        $this->actingAs($outsider)->getJson(route('staff.documents.picker'))->assertOk()
            ->assertJsonMissing(['name' => 'Budget 2027.pdf'])->assertJsonMissing(['name' => 'Finance Unit']);
        $this->getJson(route('staff.documents.picker', ['site' => $finance->id]))->assertForbidden();
    }

    public function test_pages_carry_the_attach_config_for_the_user(): void
    {
        $staff = $this->staff('Sam Staff');
        $this->actingAs($staff)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('window.EH_ATTACH', false)
            ->assertSee('"library":"'.str_replace('/', '\/', route('staff.documents.picker')).'"', false)
            ->assertSee('"onedrive":null', false)
            ->assertSee('"google":null', false);
    }

    /* ---------------------------------------------- OneDrive / Google settings */

    public function test_admin_enables_cloud_pickers_and_the_csp_allows_them(): void
    {
        $this->actingAs($this->admin());

        $csp = $this->get(route('admin.platform-settings.index'))->assertOk()
            ->assertSee('OneDrive and Google')->assertSee('OneDrive / SharePoint')->assertSee('Google Drive')
            ->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('js.live.net', $csp);

        $this->put(route('admin.platform-settings.file-pickers'), ['onedrive_client_id' => 'bad id!'])
            ->assertSessionHasErrors('onedrive_client_id');

        $this->put(route('admin.platform-settings.file-pickers'), [
            'onedrive_client_id' => '3f2504e0-4f89-11d3-9a0c-0305e82c3301',
            'google_client_id' => '1234567890-abc.apps.googleusercontent.com',
            'google_api_key' => 'AIzaSyTestKey_123',
            'google_app_id' => '1234567890',
        ])->assertSessionHas('success');

        $this->assertTrue(FilePickers::oneDriveEnabled());
        $this->assertTrue(FilePickers::googleEnabled());

        $page = $this->get(route('admin.dashboard'))->assertOk()
            ->assertSee('"clientId":"3f2504e0-4f89-11d3-9a0c-0305e82c3301"', false)
            ->assertSee('"apiKey":"AIzaSyTestKey_123"', false);
        $csp = $page->headers->get('Content-Security-Policy');
        $this->assertStringContainsString('script-src \'self\' \'unsafe-inline\' https://js.live.net https://apis.google.com', $csp);
        $this->assertStringContainsString('frame-src \'self\'', $csp);
        $this->assertStringContainsString('https://www.googleapis.com', $csp);

        $this->get(route('file-pickers.onedrive-callback'))->assertOk();

        // Clearing the IDs turns the options off again.
        $this->put(route('admin.platform-settings.file-pickers'), [])->assertSessionHas('success');
        $this->assertFalse(FilePickers::oneDriveEnabled());
        $this->assertFalse(FilePickers::googleEnabled());
    }
}
