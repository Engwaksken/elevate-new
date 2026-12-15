<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\DocumentEditSession;
use App\Models\DocumentFile;
use App\Models\Employee;
use App\Models\User;
use App\Services\SettingsService;
use App\Support\FilePickers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** "Open in desktop app" (WebDAV save-back), "Sign in with Google / Microsoft" and the Back link. */
class DesktopEditingAndCloudSignInTest extends TestCase
{
    use RefreshDatabase;

    private Department $site;
    private User $member;
    private User $colleague;
    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->member = $this->staff('Mark Member', 'mark@witu.org');
        $this->colleague = $this->staff('Cathy Colleague', 'cathy@witu.org');
        $this->outsider = $this->staff('Olga Outsider', 'olga@witu.org');
        $this->site = Department::create(['name' => 'Finance Unit', 'code' => 'TFIN', 'is_active' => true]);
        $other = Department::create(['name' => 'Other Unit', 'code' => 'TOTH', 'is_active' => true]);
        Employee::create(['user_id' => $this->member->id, 'employee_number' => 'E1', 'department_id' => $this->site->id]);
        Employee::create(['user_id' => $this->colleague->id, 'employee_number' => 'E2', 'department_id' => $this->site->id]);
        Employee::create(['user_id' => $this->outsider->id, 'employee_number' => 'E3', 'department_id' => $other->id]);
    }

    private function staff(string $name, string $email): User
    {
        return User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'name' => $name, 'email' => $email]);
    }

    private function libraryFile(string $name = 'Budget 2027.xlsx'): DocumentFile
    {
        $this->actingAs($this->member)->post(route('staff.documents.upload', $this->site), [
            'files' => [UploadedFile::fake()->createWithContent($name, 'original')],
        ])->assertSessionHas('success');

        return DocumentFile::where('name', $name)->firstOrFail();
    }

    /** Start "Open in desktop app" and return the WebDAV address. */
    private function davUrl(User $user, DocumentFile $file): string
    {
        $response = $this->actingAs($user)->get(route('staff.documents.desktop', $file))->assertOk()->assertSee('Opening in Excel');
        $this->assertStringStartsWith('ms-excel:ofe|u|http', $response->viewData('officeUrl'));
        app('auth')->forgetGuards(); // Office sends no cookies

        return $response->viewData('davUrl');
    }

    public function test_library_offers_open_in_desktop_app_for_office_files_only(): void
    {
        $sheet = $this->libraryFile();
        $this->libraryFile('Photo.png');

        $this->actingAs($this->member)->get(route('staff.documents.library', $this->site))
            ->assertOk()->assertSee('Open in Excel')->assertSee(route('staff.documents.desktop', $sheet), false);

        $png = DocumentFile::where('name', 'Photo.png')->firstOrFail();
        $this->actingAs($this->member)->get(route('staff.documents.desktop', $png))->assertNotFound();
        $this->actingAs($this->outsider)->get(route('staff.documents.desktop', $sheet))->assertForbidden();
    }

    public function test_office_opens_locks_and_saves_back_as_a_new_version(): void
    {
        $file = $this->libraryFile();
        $url = $this->davUrl($this->member, $file);
        $path = parse_url($url, PHP_URL_PATH);

        $this->call('OPTIONS', $path)->assertOk()->assertHeader('DAV', '1, 2');

        $this->call('PROPFIND', $path, [], [], [], ['HTTP_DEPTH' => '0'])
            ->assertStatus(207)->assertSee('<D:getcontentlength>8</D:getcontentlength>', false)->assertSee('Budget 2027.xlsx');
        $this->call('PROPFIND', dirname($path).'/', [], [], [], ['HTTP_DEPTH' => '1'])
            ->assertStatus(207)->assertSee('<D:collection/>', false)->assertSee(rawurlencode('Budget 2027.xlsx'), false);

        $get = $this->call('GET', $path);
        $get->assertOk();
        $this->assertSame('original', $get->streamedContent());

        $lock = $this->call('LOCK', $path, [], [], [], ['HTTP_TIMEOUT' => 'Second-600'],
            '<?xml version="1.0"?><D:lockinfo xmlns:D="DAV:"><D:lockscope><D:exclusive/></D:lockscope><D:locktype><D:write/></D:locktype><D:owner><D:href>Mark</D:href></D:owner></D:lockinfo>');
        $lock->assertOk()->assertSee('opaquelocktoken:', false);
        $this->assertNotEmpty($lock->headers->get('Lock-Token'));

        // A colleague opening it meanwhile cannot lock or overwrite it.
        $other = parse_url($this->davUrl($this->colleague, $file), PHP_URL_PATH);
        $this->call('LOCK', $other, [], [], [], [], '<D:lockinfo xmlns:D="DAV:"/>')->assertStatus(423)->assertSee('Mark Member');
        $this->call('PUT', $other, [], [], [], [], 'their edit')->assertStatus(423);

        $this->call('PUT', $path, [], [], [], ['CONTENT_TYPE' => 'application/octet-stream'], 'edited in excel')->assertNoContent();
        $file->refresh();
        $this->assertSame(2, (int) $file->version);
        $this->assertSame('edited in excel', Storage::disk('local')->get($file->path));
        $this->assertSame('Saved from Excel', $file->versions()->first()->comment);

        // A quick second save updates that version instead of adding another.
        $this->call('PUT', $path, [], [], [], [], 'edited again')->assertNoContent();
        $file->refresh();
        $this->assertSame(2, (int) $file->version);
        $this->assertSame(2, $file->versions()->count());
        $this->assertSame('edited again', Storage::disk('local')->get($file->path));

        $this->call('UNLOCK', $path)->assertNoContent();
        $this->call('PUT', $other, [], [], [], [], 'colleague later')->assertNoContent();
        $this->assertSame(3, (int) $file->fresh()->version);
    }

    public function test_links_are_private_to_the_file_and_expire_or_lose_access(): void
    {
        $file = $this->libraryFile();
        $path = parse_url($this->davUrl($this->member, $file), PHP_URL_PATH);

        // Save as another name or a temp file is refused; other methods are not offered.
        $this->call('PUT', dirname($path).'/'.rawurlencode('~$Budget.xlsx'), [], [], [], [], 'x')->assertForbidden();
        $this->call('DELETE', $path)->assertForbidden();
        $this->call('GET', '/dav/'.str_repeat('a', 48).'/Budget%202027.xlsx')->assertNotFound();

        // Moving the person out of the department ends their edit access at once.
        Employee::where('user_id', $this->member->id)->update(['department_id' => null]);
        $this->call('GET', $path)->assertNotFound();

        Employee::where('user_id', $this->member->id)->update(['department_id' => $this->site->id]);
        $this->call('HEAD', $path)->assertOk();
        DocumentEditSession::query()->update(['expires_at' => now()->subMinute()]);
        $this->call('GET', $path)->assertNotFound();
    }

    private function enableSignIn(): void
    {
        $settings = app(SettingsService::class);
        $settings->set('file_pickers.google_client_id', 'gid.apps.googleusercontent.com', 'string', 'file_pickers');
        $settings->set('file_pickers.onedrive_client_id', 'ms-client-id', 'string', 'file_pickers');
        $settings->set('file_pickers.microsoft_tenant', 'witu.org', 'string', 'file_pickers');
        $settings->set('file_pickers.google_client_secret', 'g-secret', 'string', 'file_pickers', false, true);
        $settings->set('file_pickers.microsoft_client_secret', 'm-secret', 'string', 'file_pickers', false, true);
        FilePickers::forget();
    }

    public function test_sign_in_buttons_only_show_once_configured(): void
    {
        $this->get(route('admin.login'))->assertOk()->assertDontSee('Sign in with Google');
        $this->get(route('auth.cloud.redirect', 'google'))->assertNotFound();

        $this->enableSignIn();
        $this->get(route('admin.login'))->assertOk()->assertSee('Sign in with Google')->assertSee('Sign in with Microsoft');
    }

    public function test_staff_sign_in_with_google_using_the_same_email(): void
    {
        $this->enableSignIn();
        $this->member->forceFill(['email_verified_at' => null])->save();

        $redirect = $this->get(route('auth.cloud.redirect', 'google'));
        $location = $redirect->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('gid.apps.googleusercontent.com', $query['client_id']);
        $this->assertSame(route('auth.cloud.callback', 'google'), $query['redirect_uri']);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok']),
            'openidconnect.googleapis.com/*' => Http::response(['email' => 'Mark@witu.org', 'email_verified' => true, 'name' => 'Mark']),
        ]);

        // A wrong state is refused.
        $this->get(route('auth.cloud.callback', ['google', 'code' => 'c', 'state' => 'wrong']))->assertRedirect(route('admin.login'));
        $this->assertGuest();

        $this->get(route('auth.cloud.redirect', 'google'));
        $state = session('cloud_sign_in.state');
        $this->get(route('auth.cloud.callback', ['google', 'code' => 'c', 'state' => $state]))->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->member);
        $this->assertNotNull($this->member->fresh()->email_verified_at);
    }

    public function test_unverified_or_unknown_emails_do_not_sign_in(): void
    {
        $this->enableSignIn();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok']),
            'openidconnect.googleapis.com/*' => Http::sequence()
                ->push(['email' => 'mark@witu.org', 'email_verified' => false])
                ->push(['email' => 'stranger@gmail.com', 'email_verified' => true]),
        ]);

        foreach (['Google did not confirm', 'No active staff account uses stranger@gmail.com'] as $message) {
            $this->get(route('auth.cloud.redirect', 'google'));
            $this->get(route('auth.cloud.callback', ['google', 'code' => 'c', 'state' => session('cloud_sign_in.state')]))
                ->assertRedirect(route('admin.login'))->assertSessionHas('error', fn ($e) => str_contains($e, $message));
            $this->assertGuest();
        }
    }

    public function test_microsoft_sign_in_matches_the_work_account_name(): void
    {
        $this->enableSignIn();
        Http::fake([
            'login.microsoftonline.com/witu.org/oauth2/v2.0/token' => Http::response(['access_token' => 'tok']),
            'graph.microsoft.com/*' => Http::response(['userPrincipalName' => 'cathy@witu.org', 'displayName' => 'Cathy']),
        ]);

        $location = $this->get(route('auth.cloud.redirect', 'microsoft'))->headers->get('Location');
        $this->assertStringStartsWith('https://login.microsoftonline.com/witu.org/oauth2/v2.0/authorize?', $location);
        $this->get(route('auth.cloud.callback', ['microsoft', 'code' => 'c', 'state' => session('cloud_sign_in.state')]))
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->colleague);
    }

    public function test_settings_keep_secrets_write_only(): void
    {
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
        $admin->roles()->attach(\App\Models\Role::where('slug', 'super-administrator')->first());

        $form = ['onedrive_client_id' => 'abc-123', 'google_client_id' => 'gid.apps.googleusercontent.com', 'google_api_key' => 'key', 'google_app_id' => '123', 'microsoft_tenant' => 'witu.org'];
        $this->actingAs($admin)->put(route('admin.platform-settings.file-pickers'), $form + ['google_client_secret' => 'g-secret', 'microsoft_client_secret' => 'm-secret'])->assertSessionHas('success');
        $this->assertTrue(FilePickers::googleSignInEnabled());
        $this->assertTrue(FilePickers::microsoftSignInEnabled());

        // Saving again with blank secrets keeps them; the page never shows them.
        $this->actingAs($admin)->put(route('admin.platform-settings.file-pickers'), $form)->assertSessionHas('success');
        $this->assertSame('g-secret', FilePickers::secret('google_client_secret'));
        $this->actingAs($admin)->get(route('admin.platform-settings.index'))->assertOk()->assertDontSee('g-secret')->assertSee('Saved - leave blank to keep');

        $this->actingAs($admin)->put(route('admin.platform-settings.file-pickers'), $form + ['remove_secrets' => ['google_client_secret']]);
        $this->assertFalse(FilePickers::googleSignInEnabled());
        $this->assertTrue(FilePickers::microsoftSignInEnabled());
    }

    public function test_pages_show_a_back_link_but_home_pages_do_not(): void
    {
        $this->actingAs($this->member)->get(route('staff.documents.index'))->assertOk()->assertSee('data-page-back', false);
        $this->actingAs($this->member)->get(route('admin.dashboard'))->assertOk()->assertDontSee('data-page-back', false);
    }
}
