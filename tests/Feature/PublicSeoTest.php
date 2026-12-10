<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Employer;
use App\Models\Event;
use App\Models\Job;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Search engines and link previews: structured data for jobs, events and
 * courses, the sitemap, canonical addresses, share tags and noindex.
 */
class PublicSeoTest extends TestCase
{
    use RefreshDatabase;

    private function job(array $attributes = []): Job
    {
        $owner = User::factory()->create(['user_type' => 'employer', 'status' => 'active']);
        $employer = Employer::create(['owner_user_id' => $owner->id, 'company_name' => 'Kampala Tech Hub', 'status' => 'approved', 'website' => 'https://hub.example.org']);

        return Job::create([
            'employer_id' => $employer->id, 'title' => 'Junior Web Developer', 'status' => 'published',
            'location' => 'Kampala', 'country' => 'Uganda', 'employment_type' => 'internship', 'work_arrangement' => 'onsite',
            'description' => 'Build websites <b>with us</b>.', 'requirements' => 'HTML and CSS.',
            'salary_min' => 800000, 'salary_max' => 1200000, 'salary_currency' => 'ugx',
            'application_deadline' => now()->addWeeks(2)->toDateString(), 'published_at' => now()->subDay(),
            ...$attributes,
        ]);
    }

    /** The decoded JSON-LD block of the given @type on a page. */
    private function ld(string $html, string $type): ?array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        foreach ($m[1] as $json) {
            $data = json_decode($json, true);
            if (($data['@type'] ?? null) === $type) return $data;
        }

        return null;
    }

    public function test_open_job_has_google_job_posting_data_and_share_tags(): void
    {
        $job = $this->job();
        $html = $this->get(route('jobs.show', $job))->assertOk()
            ->assertSee('<title>Junior Web Developer at Kampala Tech Hub, Kampala | ElevateHer360 Jobs</title>', false)
            ->assertSee('<link rel="canonical" href="'.route('jobs.show', $job).'">', false)
            ->assertSee('<meta property="og:title" content="Junior Web Developer at Kampala Tech Hub, Kampala | ElevateHer360 Jobs">', false)
            ->assertSee('Sign in to apply')
            ->assertDontSee('name="robots"', false)
            ->getContent();

        $posting = $this->ld($html, 'JobPosting');
        $this->assertNotNull($posting);
        $this->assertSame('Junior Web Developer', $posting['title']);
        $this->assertSame('INTERN', $posting['employmentType']);
        $this->assertSame('Kampala Tech Hub', $posting['hiringOrganization']['name']);
        $this->assertSame('UG', $posting['jobLocation']['address']['addressCountry']);
        $this->assertSame('UGX', $posting['baseSalary']['currency']);
        $this->assertStringStartsWith(now()->addWeeks(2)->toDateString(), $posting['validThrough']);
        $this->assertStringNotContainsString('<b>', $posting['description']);
    }

    public function test_closed_job_is_kept_out_of_search(): void
    {
        $job = $this->job(['application_deadline' => now()->subDays(3)->toDateString()]);
        $html = $this->get(route('jobs.show', $job))->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('Applications for this opportunity have closed')
            ->getContent();
        $this->assertNull($this->ld($html, 'JobPosting'));

        $remote = $this->job(['work_arrangement' => 'remote', 'title' => 'Remote Tester']);
        $posting = $this->ld($this->get(route('jobs.show', $remote))->getContent(), 'JobPosting');
        $this->assertSame('TELECOMMUTE', $posting['jobLocationType']);
    }

    public function test_event_and_course_pages_have_structured_data(): void
    {
        $event = Event::create(['title' => 'Girls Code Day', 'event_type' => 'workshop', 'starts_at' => now()->addWeek(), 'delivery_mode' => 'hybrid', 'venue' => 'Innovation Village', 'district' => 'Kampala', 'is_published' => true, 'description' => 'A day of coding.']);
        $data = $this->ld($this->get(route('events.show', $event))->assertOk()->getContent(), 'Event');
        $this->assertSame('Girls Code Day', $data['name']);
        $this->assertSame('https://schema.org/MixedEventAttendanceMode', $data['eventAttendanceMode']);
        $this->assertCount(2, $data['location']);

        $course = Course::create(['title' => 'Web Basics', 'status' => 'published', 'summary' => 'Learn HTML.', 'delivery_mode' => 'online', 'duration_hours' => 12]);
        $data = $this->ld($this->get(route('learning.course.show', $course))->assertOk()->getContent(), 'Course');
        $this->assertSame('Web Basics', $data['name']);
        $this->assertSame('Learn HTML.', $data['description']);
        $this->assertSame('Online', $data['hasCourseInstance'][0]['courseMode']);
        $this->assertSame('PT12H', $data['hasCourseInstance'][0]['courseWorkload']);
    }

    public function test_home_has_organisation_data_and_private_pages_are_noindex(): void
    {
        $html = $this->get(route('home'))->assertOk()->assertSee('<link rel="canonical" href="'.route('home').'">', false)->getContent();
        $this->assertSame('Women in Technology Uganda', $this->ld($html, 'Organization')['name']);
        $this->assertNotNull($this->ld($html, 'WebSite'));

        $this->get(route('login'))->assertOk()->assertSee('<meta name="robots" content="noindex, follow">', false)->assertDontSee('rel="canonical"', false);
        $this->get(route('register'))->assertOk()->assertSee('noindex', false);
        $this->get(route('jobs.index', ['search' => 'dev']))->assertOk()->assertSee('noindex', false);

        // Tracking parameters don't create a second address.
        $this->get(route('jobs.index', ['utm_source' => 'whatsapp']))->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('jobs.index').'">', false);

        $admin = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $admin->roles()->attach(Role::firstOrCreate(['slug' => 'administrator'], ['name' => 'Administrator']));
        $this->actingAs($admin)->get(route('admin.profile.edit'))->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_sitemap_lists_open_jobs_events_and_courses_with_dates(): void
    {
        $open = $this->job();
        $closed = $this->job(['title' => 'Old role', 'application_deadline' => now()->subDays(3)->toDateString()]);
        $draft = $this->job(['title' => 'Draft role', 'status' => 'draft']);
        $event = Event::create(['title' => 'Career Fair', 'event_type' => 'career_fair', 'starts_at' => now()->addDay(), 'delivery_mode' => 'physical', 'is_published' => true]);
        $hidden = Event::create(['title' => 'Staff retreat', 'event_type' => 'meeting', 'starts_at' => now()->addDay(), 'delivery_mode' => 'physical', 'is_published' => false]);
        $course = Course::create(['title' => 'Web Basics', 'status' => 'published']);
        $draftCourse = Course::create(['title' => 'Unfinished', 'status' => 'draft']);

        $xml = $this->get(route('public.sitemap'))->assertOk()->getContent();
        $this->assertStringContainsString('<loc>'.route('jobs.show', $open).'</loc><lastmod>', $xml);
        $this->assertStringContainsString('<loc>'.route('events.show', $event).'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('learning.course.show', $course).'</loc>', $xml);
        foreach ([route('jobs.show', $closed), route('jobs.show', $draft), route('events.show', $hidden), route('learning.course.show', $draftCourse)] as $url) {
            $this->assertStringNotContainsString('<loc>'.$url.'</loc>', $xml);
        }
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_assetlinks_lets_the_android_app_open_site_links(): void
    {
        config(['app_links.android_sha256' => [
            '81:F8:63:0B:E6:E9:A5:9D:61:07:CE:FF:BE:7C:70:5D:1D:3D:92:8D:E1:6C:96:C1:DA:62:E2:EA:50:82:F6:3C',
            'not-a-fingerprint',
        ]]);

        $this->get('/.well-known/assetlinks.json')->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([[
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => 'org.elevateher360.app',
                    'sha256_cert_fingerprints' => ['81:F8:63:0B:E6:E9:A5:9D:61:07:CE:FF:BE:7C:70:5D:1D:3D:92:8D:E1:6C:96:C1:DA:62:E2:EA:50:82:F6:3C'],
                ],
            ]]);
    }
}
