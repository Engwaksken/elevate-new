<?php

namespace Tests\Feature;

use App\Http\Middleware\ForceHttps;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\LoginAudit;
use App\Models\Role;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Services\SignInGuard;
use App\Support\SafeCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']));

        return $admin;
    }

    public function test_guessing_a_password_is_blocked_for_that_address_only(): void
    {
        $staff = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'password' => 'Right-pass1']);

        for ($i = 0; $i < SignInGuard::TRIES_PER_ACCOUNT; $i++) {
            $this->post(route('admin.login.attempt'), ['email' => $staff->email, 'password' => 'wrong'])
                ->assertSessionHasErrors(['email' => 'The supplied staff credentials are incorrect.']);
        }
        // Even the right password is refused now, and on the other sign-in forms too.
        $this->post(route('admin.login.attempt'), ['email' => strtoupper($staff->email), 'password' => 'Right-pass1']);
        $this->assertStringContainsString('Too many failed', session('errors')->first('email'));
        $this->assertGuest();
        $this->post(route('login.attempt'), ['email' => $staff->email, 'password' => 'Right-pass1']);
        $this->assertStringContainsString('Too many failed', session('errors')->first('email'));
        $this->postJson('/api/v1/auth/login', ['email' => $staff->email, 'password' => 'Right-pass1'])->assertStatus(422);

        $this->assertSame(5, LoginAudit::where('successful', false)->where('email', $staff->email)->count());
        $this->assertSame(1, SecurityEvent::where('event_type', 'sign_in_blocked')->count());

        // The owner, somewhere else, is not locked out.
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.8.7'])
            ->post(route('admin.login.attempt'), ['email' => $staff->email, 'password' => 'Right-pass1'])
            ->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($staff);
    }

    public function test_a_good_sign_in_forgets_earlier_mistakes(): void
    {
        $staff = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'password' => 'Right-pass1']);
        foreach (['wrong', 'wrong', 'wrong', 'wrong', 'Right-pass1'] as $password) {
            $this->post(route('admin.login.attempt'), ['email' => $staff->email, 'password' => $password]);
        }
        $this->assertAuthenticatedAs($staff);
        $this->post(route('admin.logout'));
        $this->post(route('admin.login.attempt'), ['email' => $staff->email, 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => 'The supplied staff credentials are incorrect.']);
    }

    public function test_password_reset_does_not_reveal_which_emails_have_accounts(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'known@example.org']);

        $this->post(route('password.email'), ['email' => 'known@example.org'])->assertSessionHasNoErrors();
        $known = session('success');
        $this->post(route('password.email'), ['email' => 'nobody@example.org'])->assertSessionHasNoErrors();

        $this->assertNotEmpty($known);
        $this->assertSame($known, session('success'));
    }

    public function test_changing_a_password_signs_out_other_devices(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->admin();
        $user->forceFill(['password' => Hash::make('Old-pass1'), 'remember_token' => 'old-token'])->save();
        DB::table('sessions')->insert(['id' => 'stolen', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        DB::table('sessions')->insert(['id' => 'mine', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        app(\App\Services\AccountSessions::class)->endOthers($user, 'mine');

        $this->assertSame(['mine'], DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all());
        $this->assertNotSame('old-token', $user->fresh()->remember_token);

        config(['session.driver' => 'array']);
        $this->actingAs($user)->put(route('admin.profile.password'), ['current_password' => 'Old-pass1', 'password' => 'weakpass', 'password_confirmation' => 'weakpass'])
            ->assertSessionHasErrors('password');
        $this->put(route('admin.profile.password'), ['current_password' => 'Old-pass1', 'password' => 'Newer-pass2', 'password_confirmation' => 'Newer-pass2'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('Newer-pass2', $user->fresh()->password));
    }

    public function test_a_suspended_user_is_signed_out_at_once(): void
    {
        $user = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        $this->actingAs($user);
        $user->update(['status' => 'suspended']);

        $this->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_program_files_cannot_be_uploaded(): void
    {
        Storage::fake('local');
        Route::post('/_upload', fn () => 'saved')->middleware('web');
        $this->actingAs($this->admin());

        foreach (['shell.php', 'photo.php.jpg', 'a.PHTML', 'x.phar', '.htaccess', 'run.sh', 'shell.php.'] as $name) {
            $this->post('/_upload', ['files' => [UploadedFile::fake()->createWithContent($name, 'x')]])->assertSessionHasErrors(['files', 'files.0']);
        }
        foreach (['report.pdf', 'my.phone.photo.jpg', 'notes v2.docx', 'graphic.png'] as $name) {
            $this->post('/_upload', ['files' => [UploadedFile::fake()->createWithContent($name, 'x')]])->assertOk();
        }
        $this->assertSame(7, SecurityEvent::where('event_type', 'upload_blocked')->count());
    }

    public function test_participants_cannot_open_or_delete_everyones_certificates(): void
    {
        $participant = User::factory()->create(['user_type' => 'participant', 'status' => 'active']);
        $course = Course::create(['title' => 'Digital', 'slug' => 'digital', 'code' => 'D1', 'status' => 'published']);
        $certificate = Certificate::create(['user_id' => $participant->id, 'course_id' => $course->id, 'certificate_number' => 'C-1', 'issued_on' => today(), 'verification_token' => 'tok']);

        $this->actingAs($participant)->get(route('admin.elearning.certificates.index', ['export' => 'csv']))->assertForbidden();
        $this->delete(route('admin.elearning.certificates.bulk-destroy'), ['ids' => [$certificate->id]])->assertForbidden();
        $this->assertModelExists($certificate);

        $this->actingAs($this->admin())->get(route('admin.elearning.certificates.index'))->assertOk();
    }

    public function test_uploaded_import_files_and_ai_settings_need_the_settings_permission(): void
    {
        $this->actingAs(User::factory()->create(['user_type' => 'staff', 'status' => 'active']));
        $this->get(route('admin.import-centre.index'))->assertForbidden();
        $this->post(route('admin.import-centre.upload'))->assertForbidden();
        $this->put(route('admin.career-ai.update'))->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.import-centre.index'))->assertOk();
    }

    public function test_contract_documents_are_private(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $employee = Employee::create(['user_id' => User::factory()->create(['user_type' => 'staff', 'status' => 'active'])->id, 'employee_number' => 'E-1']);

        $this->actingAs($this->admin())->post(route('admin.hr.contracts.store', $employee), [
            'start_date' => '2026-01-01', 'status' => 'active', 'document' => UploadedFile::fake()->create('contract.pdf', 10, 'application/pdf'),
        ])->assertSessionHasNoErrors();
        $contract = EmploymentContract::firstOrFail();
        Storage::disk('local')->assertExists($contract->document_path);
        Storage::disk('public')->assertMissing($contract->document_path);
        $this->get(route('admin.hr.contracts.document', $contract))->assertOk()->assertDownload();
        $this->actingAs($employee->user)->get(route('admin.hr.contracts.document', $contract))->assertForbidden();

        // Files saved publicly before are moved by the migration.
        Storage::disk('public')->put('contracts/old.pdf', 'old contract');
        $contract->update(['document_path' => 'contracts/old.pdf']);
        (require database_path('migrations/2026_12_31_000023_move_contract_files_to_private_storage.php'))->up();
        Storage::disk('public')->assertMissing('contracts/old.pdf');
        $this->assertSame('old contract', Storage::disk('local')->get('contracts/old.pdf'));
    }

    public function test_every_public_form_has_a_rate_limit(): void
    {
        $open = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => array_diff($r->methods(), ['GET', 'HEAD', 'OPTIONS']))
            ->filter(fn ($r) => ! collect($r->middleware())->contains(fn ($m) => is_string($m) && preg_match('/^(auth\b|throttle:)|Authenticate/', $m)))
            ->map(fn ($r) => $r->uri())->values()->all();

        $this->assertSame([], $open);
    }

    public function test_live_visitors_are_sent_to_https_with_strict_headers(): void
    {
        config(['app.url' => 'https://site.example.org']);
        $this->app['env'] = 'production';
        $ok = fn () => response('ok');
        $go = fn (string $url, string $method = 'GET', array $server = []) => (new ForceHttps)->handle(Request::create($url, $method, [], [], [], $server), $ok);

        $this->assertSame('https://site.example.org/login?a=1', $go('http://site.example.org/login?a=1')->headers->get('Location'));
        $this->assertSame(200, $go('https://site.example.org/login')->getStatusCode());
        $this->assertSame(200, $go('http://site.example.org/login', 'GET', ['HTTP_X_FORWARDED_PROTO' => 'https'])->getStatusCode());
        $this->assertSame(200, $go('http://evil.example.com/login')->getStatusCode());

        $headers = (new \App\Http\Middleware\SecurityHeaders)->handle(Request::create('https://site.example.org/'), $ok)->headers;
        $this->assertSame('max-age=31536000', $headers->get('Strict-Transport-Security'));
        $this->assertStringContainsString("object-src 'none'; base-uri 'self';", $headers->get('Content-Security-Policy'));
        $this->app['env'] = 'testing';
    }

    public function test_public_text_cannot_become_a_formula_in_exports(): void
    {
        $out = fopen('php://temp', 'r+');
        SafeCsv::put($out, ['=HYPERLINK("http://evil")', '-12.5', 7, null, 'Amina']);
        rewind($out);
        $this->assertSame(["'=HYPERLINK(\"http://evil\")", '-12.5', '7', '', 'Amina'], fgetcsv($out));
    }

    public function test_security_log_shows_failures_to_support_roles_only(): void
    {
        LoginAudit::create(['email' => 'target@example.org', 'successful' => false, 'channel' => 'web', 'ip_address' => '203.0.113.9', 'attempted_at' => now()]);
        SecurityEvent::create(['event_type' => 'upload_blocked', 'severity' => 'high', 'ip_address' => '203.0.113.9', 'context' => ['file' => 'shell.php'], 'occurred_at' => now()]);

        $this->actingAs($this->admin())->get(route('admin.security-log.index'))->assertOk()->assertSee('target@example.org')->assertSee('Attacks blocked');
        $this->get(route('admin.security-log.index', ['tab' => 'events']))->assertOk()->assertSee('Dangerous file refused')->assertSee('shell.php');
        $this->assertStringContainsString('target@example.org', $this->get(route('admin.security-log.index', ['export' => 'csv']))->streamedContent());

        $this->actingAs(User::factory()->create(['user_type' => 'staff', 'status' => 'active']))->get(route('admin.security-log.index'))->assertForbidden();
    }
}
