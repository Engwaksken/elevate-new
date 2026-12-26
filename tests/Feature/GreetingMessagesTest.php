<?php

namespace Tests\Feature;

use App\Mail\SystemMail;
use App\Models\Employee;
use App\Models\GreetingMessage;
use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\GreetingService;
use App\Services\LeaveSettings;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Automatic birthday, public holiday and special-day messages; staff date of birth. */
class GreetingMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-08 09:00:00');
        $this->seed(RolePermissionSeeder::class);
        Mail::fake();
    }

    private function person(string $name, string $type = 'staff', ?string $born = null, ?string $role = null, array $extra = []): User
    {
        $user = User::factory()->create(array_merge(['name' => $name, 'user_type' => $type, 'status' => 'active', 'email_verified_at' => now()], $extra));
        if ($born) {
            $user->profile()->create(['date_of_birth' => $born]);
        }
        if ($role) {
            $user->roles()->attach(Role::where('slug', $role)->sole());
        }

        return $user;
    }

    private function received(User $user): array
    {
        return UserNotification::where('user_id', $user->id)->where('type', 'like', 'greeting%')->pluck('title')->all();
    }

    private function apply(User $user): void
    {
        $call = \App\Models\CourseCall::create(['title' => 'Open call', 'slug' => 'open-call', 'status' => 'published']);
        DB::table('course_applications')->insert(['course_call_id' => $call->id, 'user_id' => $user->id, 'status' => 'submitted', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_birthdays_are_sent_once_to_each_group_and_never_mention_age(): void
    {
        $staff = $this->person('Asha Staff', 'staff', '1990-03-08');
        $member = $this->person('Mary Member', 'participant', '2003-03-08');
        $mentor = $this->person('Moses Mentor', 'mentor', '1980-03-08');
        $other = $this->person('Olive Other', 'staff', '1990-03-09');
        $inactive = $this->person('Ida Inactive', 'staff', '1990-03-08', null, ['status' => 'inactive']);
        $optedOut = $this->person('Opal Out', 'staff', '1990-03-08', null, ['notification_preferences' => ['disabled' => ['greetings']]]);
        $left = $this->person('Leo Left', 'staff', '1990-03-08');
        Employee::updateOrCreate(['user_id' => $left->id], ['employee_number' => 'EMP-X1', 'status' => 'exited']);

        $this->artisan('greetings:send')->assertSuccessful();
        $this->artisan('greetings:send')->assertSuccessful();

        $this->assertSame(['Happy birthday, Asha!'], $this->received($staff));
        $this->assertSame(['Happy birthday, Mary!'], $this->received($member));
        $this->assertSame(['Happy birthday, Moses!'], $this->received($mentor));
        foreach ([$other, $inactive, $optedOut, $left] as $user) {
            $this->assertSame([], $this->received($user));
        }
        Mail::assertSent(SystemMail::class, 3);
        $this->assertDoesNotMatchRegularExpression('/\b(37|24|47|1990|2003)\b/', UserNotification::where('type', 'greeting_birthday')->pluck('message')->join(' '));

        $this->travelTo('2028-03-08 09:00:00');
        $this->artisan('greetings:send');
        $this->assertCount(2, $this->received($staff));
    }

    public function test_applicants_and_members_get_their_own_message(): void
    {
        GreetingMessage::where('audience', 'applicants')->update(['title' => 'Applicant wishes']);
        $applicant = $this->person('Ann Applicant', 'participant', '2003-03-08');
        $this->apply($applicant);
        $member = $this->person('Mary Member', 'participant', '2003-03-08');
        $this->artisan('greetings:send');
        $this->assertSame(['Applicant wishes'], $this->received($applicant));
        $this->assertSame(['Happy birthday, Mary!'], $this->received($member));
    }

    public function test_leap_day_birthdays_are_greeted_on_the_28th(): void
    {
        $user = $this->person('Lea Leap', 'staff', '1992-02-29');
        $service = app(GreetingService::class);
        $this->assertSame(1, $service->sendDue(now()->setDate(2027, 2, 28)));
        $this->assertSame(0, $service->sendDue(now()->setDate(2028, 2, 28)));
        $this->assertSame(1, $service->sendDue(now()->setDate(2028, 2, 29)));
        $this->assertCount(2, $this->received($user));
    }

    public function test_the_most_specific_holiday_message_is_used_and_switching_it_off_sends_nothing(): void
    {
        app(LeaveSettings::class)->addHoliday('2027-03-08', "Women's Day");
        $staff = $this->person('Asha Staff');
        $member = $this->person('Mary Member', 'participant');
        $mentor = $this->person('Moses Mentor', 'mentor');
        GreetingMessage::create(['kind' => 'holiday', 'audience' => 'members', 'holiday' => "women's day", 'title' => 'To you, {first_name}', 'body' => 'Happy {holiday}']);
        GreetingMessage::create(['kind' => 'holiday', 'audience' => 'partners', 'title' => 'Off', 'body' => 'Off', 'is_active' => false]);

        // Batches: the rest go out on the next run.
        $this->artisan('greetings:send', ['--limit' => 1]);
        $this->assertSame(1, DB::table('greeting_sends')->count());
        $this->artisan('greetings:send');

        $this->assertSame(["Women's Day: best wishes"], $this->received($staff));
        $this->assertSame(['To you, Mary'], $this->received($member));
        $this->assertSame([], $this->received($mentor));
        Mail::assertSent(SystemMail::class, 1);
        $this->travelTo('2027-03-09 09:00:00');
        $this->artisan('greetings:send');
        $this->assertSame(2, DB::table('greeting_sends')->count());
    }

    public function test_hr_communications_and_administrators_manage_the_messages(): void
    {
        foreach (['hr', 'communications-lead', 'administrator'] as $role) {
            $this->actingAs($this->person(ucfirst($role), 'staff', null, $role));
            foreach (['birthday', 'holiday', 'special', 'sent'] as $tab) {
                $this->get(route('admin.greetings.index', ['tab' => $tab]))->assertOk()->assertSee('Birthday &amp; Holiday Messages', false);
            }
            $this->get(route('admin.dashboard'))->assertSee(route('admin.greetings.index'), false);
        }

        $lead = $this->person('Comms Lead', 'staff', null, 'communications-lead');
        $this->actingAs($lead);
        $message = GreetingMessage::where('kind', 'birthday')->where('audience', 'staff')->sole();
        $this->put(route('admin.greetings.update', $message), ['audience' => 'staff', 'title' => 'Cheers {first_name}', 'body' => 'Have a great day', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['Cheers {first_name}', false, true, $lead->id], [$message->fresh()->title, $message->fresh()->send_email, $message->fresh()->is_active, $message->fresh()->updated_by]);
        $this->post(route('admin.greetings.store'), ['kind' => 'birthday', 'audience' => 'staff', 'title' => 'Two', 'body' => 'Two'])->assertSessionHasErrors('audience');
        $this->post(route('admin.greetings.store'), ['kind' => 'special', 'audience' => 'staff', 'title' => 'Old', 'body' => 'x', 'send_on' => '2027-03-01'])->assertSessionHasErrors('send_on');
        $this->post(route('admin.greetings.test', $message))->assertSessionHas('success');
        $this->assertSame(['Test: Cheers Comms'], $this->received($lead));

        $this->post(route('admin.greetings.store'), ['kind' => 'special', 'audience' => 'everyone', 'title' => 'Our anniversary', 'body' => 'Thank you', 'send_on' => '2027-03-08', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->artisan('greetings:send');
        $this->assertContains('Our anniversary', $this->received($lead));
        $special = GreetingMessage::where('kind', 'special')->sole();
        $this->delete(route('admin.greetings.destroy', $special))->assertSessionHas('success');
        $this->get(route('admin.greetings.index', ['tab' => 'sent']))->assertSee('Our anniversary');

        foreach ([null, 'finance', 'operations-lead'] as $role) {
            $this->actingAs($this->person('Other '.$role, 'staff', null, $role))->get(route('admin.greetings.index'))->assertForbidden();
            $this->put(route('admin.greetings.update', $message), ['audience' => 'staff', 'title' => 'x', 'body' => 'x'])->assertForbidden();
        }
    }

    public function test_staff_pages_show_the_date_of_birth_and_never_an_age(): void
    {
        $staff = $this->person('Asha Staff');
        $employee = Employee::updateOrCreate(['user_id' => $staff->id], ['employee_number' => 'EMP-X1', 'status' => 'active']);
        $this->actingAs($this->person('Hr Person', 'staff', null, 'hr'));
        $form = ['employee_number' => 'EMP-X1', 'status' => 'active'];
        $this->put(route('admin.hr.employees.update', $employee), $form + ['date_of_birth' => '2027-05-01'])->assertSessionHasErrors('date_of_birth');
        $this->put(route('admin.hr.employees.update', $employee), $form + ['date_of_birth' => '1990-03-20'])->assertSessionHasNoErrors();
        // A form without the field leaves it alone.
        $this->put(route('admin.hr.employees.update', $employee), $form)->assertSessionHasNoErrors();
        $this->assertSame('1990-03-20', $staff->profile()->first()->date_of_birth->toDateString());

        foreach ([route('admin.hr.employees.show', $employee), route('admin.hr.employees.index')] as $page) {
            $this->get($page)->assertOk()->assertSee('20 Mar 1990')->assertDontSee('>Age<', false)->assertDontSee('years old');
        }
        // The birthday list has the day only.
        $this->get(route('admin.greetings.index'))->assertSee('Asha Staff')->assertSee('Saturday 20 March')->assertDontSee('1990');

        $this->actingAs($staff)->put(route('admin.profile.update'), ['name' => $staff->name, 'email' => $staff->email,
            'date_of_birth_day' => 21, 'date_of_birth_month' => 3, 'date_of_birth_year' => 1990])->assertSessionHasNoErrors();
        $this->assertSame('1990-03-21', $staff->profile()->first()->date_of_birth->toDateString());
    }
}
