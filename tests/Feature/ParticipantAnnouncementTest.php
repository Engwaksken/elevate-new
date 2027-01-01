<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\{MigrationBatch, ParticipantAnnouncement, Role, User};
use App\Services\Import\LegacyLearningImporter;
use App\Services\ParticipantAnnouncementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Mail, Notification, Password};
use Tests\TestCase;

/** The email to people imported from the old learning site, sent in batches. */
class ParticipantAnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private MigrationBatch $batch;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-05 10:00:00');
        $this->admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active', 'email' => 'admin@example.org']);
        $this->admin->roles()->attach(Role::create(['name' => 'Super Administrator', 'slug' => 'super-administrator']));
        $this->batch = MigrationBatch::create(['source_system' => LegacyLearningImporter::SOURCE, 'batch_name' => LegacyLearningImporter::BATCH.' 2026-12-30 12:00', 'source_file' => 'x', 'status' => 'completed']);
    }

    private function imported(int $n, string $match = 'new', array $extra = []): array
    {
        return User::factory()->count($n)->create($extra + ['user_type' => 'participant', 'status' => 'pending', 'last_login_at' => null])
            ->each(fn ($u) => DB::table('migration_staging_records')->insert([
                'migration_batch_id' => $this->batch->id, 'source_table' => '4_participants.csv', 'source_record_id' => 'u'.$u->id, 'entity_type' => 'user',
                'source_payload' => '{}', 'match_status' => $match, 'matched_user_id' => $u->id, 'created_at' => now(), 'updated_at' => now(),
            ]))->pluck('email')->all();
    }

    private function sending(array $extra = []): ParticipantAnnouncement
    {
        return tap(ParticipantAnnouncement::current())->update($extra + ['status' => 'sending', 'tested_at' => now()]);
    }

    private function sendDue(int $limit = 10): void
    {
        $this->artisan('participants:send-announcement', ['--limit' => $limit])->assertSuccessful();
    }

    public function test_only_new_imported_people_who_never_signed_in_are_emailed_once(): void
    {
        Mail::fake();
        $wanted = $this->imported(3);
        $this->imported(1, 'matched');
        $this->imported(1, 'new', ['last_login_at' => now()]);
        $this->imported(1, 'new', ['status' => 'suspended']);
        User::factory()->create(['user_type' => 'participant', 'status' => 'active', 'last_login_at' => null]);

        $this->sendDue();
        Mail::assertNothingSent();

        $announcement = $this->sending();
        $this->sendDue(2);
        Mail::assertSentCount(2);
        $this->assertSame('sending', $announcement->fresh()->status);
        $this->sendDue(2);
        $this->sendDue(2);
        Mail::assertSentCount(3);
        foreach ($wanted as $email) {
            Mail::assertSent(SystemMail::class, fn ($m) => $m->hasTo($email) && $m->actionUrl === route('password.request'));
        }
        $this->assertSame('finished', $announcement->fresh()->status);
        $this->assertSame(3, app(ParticipantAnnouncementService::class)->stats($announcement)['sent']);
    }

    public function test_the_daily_limit_holds_and_starts_again_the_next_day(): void
    {
        Mail::fake();
        $this->imported(5);
        $this->sending(['per_day' => 3]);
        $this->sendDue();
        $this->sendDue();
        Mail::assertSentCount(3);
        $this->travelTo('2027-01-06 08:00:00');
        $this->sendDue();
        Mail::assertSentCount(5);
    }

    public function test_repeated_failures_pause_sending_and_can_be_tried_again(): void
    {
        $this->imported(7);
        $announcement = $this->sending();
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);
        $this->sendDue();

        $this->assertSame('paused', $announcement->fresh()->status);
        $this->assertSame(['failed' => 5], DB::table('participant_announcement_sends')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all());
        $this->actingAs($this->admin)->get(route('admin.participant-announcement.index'))->assertOk()->assertSee('Sending was paused')->assertSee('Try the failed ones again');

        Mail::fake();
        $this->post(route('admin.participant-announcement.retry'))->assertSessionHas('success');
        $this->post(route('admin.participant-announcement.start'))->assertSessionHas('success');
        $this->sendDue();
        Mail::assertSentCount(7);
    }

    public function test_sending_needs_a_test_of_the_current_text(): void
    {
        Mail::fake();
        $this->imported(1);
        $this->actingAs($this->admin);
        $page = route('admin.participant-announcement.index');
        $this->get($page)->assertOk()->assertSee('Not started')->assertSee(route('password.request'))->assertSee('Send yourself a test first');
        $this->post(route('admin.participant-announcement.start'))->assertSessionHas('error');

        $this->post(route('admin.participant-announcement.test'))->assertSessionHas('success');
        Mail::assertSent(SystemMail::class, fn ($m) => $m->hasTo('admin@example.org') && str_starts_with($m->subjectLine, 'Test: '));
        $text = ['subject' => 'New subject', 'body' => "First line\r\n\r\nSecond line", 'per_day' => 100];
        $this->put(route('admin.participant-announcement.update'), $text)->assertSessionHasNoErrors();
        $this->post(route('admin.participant-announcement.start'))->assertSessionHas('error');

        // Saving the same text, or only a new daily limit, does not need another test.
        $this->post(route('admin.participant-announcement.test'));
        $this->put(route('admin.participant-announcement.update'), ['per_day' => 50] + $text);
        $this->post(route('admin.participant-announcement.start'))->assertSessionHas('success');
        $this->assertSame(['sending', 50], [ParticipantAnnouncement::sole()->status, ParticipantAnnouncement::sole()->per_day]);

        $this->put(route('admin.participant-announcement.update'), ['subject' => 'Changed'] + $text)->assertSessionHas('error');
        $this->assertSame('New subject', ParticipantAnnouncement::sole()->subject);
        $this->post(route('admin.participant-announcement.pause'))->assertSessionHas('success');
        $this->sendDue();
        Mail::assertSentCount(2);
    }

    public function test_an_imported_person_can_follow_the_email_and_sign_in(): void
    {
        Mail::fake();
        Notification::fake();
        [$email] = $this->imported(1, 'new', ['email_verified_at' => null]);
        $person = User::where('email', $email)->sole();

        $this->post(route('password.email'), ['email' => $email])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $email]);

        $password = 'Str0ng-Pass!2027';
        $this->post(route('password.update'), ['token' => Password::createToken($person), 'email' => $email, 'password' => $password, 'password_confirmation' => $password])->assertSessionHasNoErrors();
        $this->post(route('login.attempt'), ['email' => $email, 'password' => $password])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($person);
        $this->assertSame('active', $person->fresh()->status);
        $this->assertSame(0, app(ParticipantAnnouncementService::class)->audience()->count());
    }

    public function test_others_cannot_open_or_send_it(): void
    {
        $this->actingAs(User::factory()->create(['user_type' => 'staff', 'status' => 'active']));
        $this->get(route('admin.participant-announcement.index'))->assertForbidden();
        $this->post(route('admin.participant-announcement.start'))->assertForbidden();
    }
}
