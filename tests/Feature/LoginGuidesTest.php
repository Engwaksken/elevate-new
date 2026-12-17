<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Services\SettingsService;
use App\Support\LoginGuides;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginGuidesTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = [
        'participant' => 'login',
        'mentor' => 'partners.mentor.login',
        'employer' => 'partners.employer.login',
        'staff' => 'admin.login',
    ];

    private function staff(string $role): void
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $user->roles()->attach(Role::firstOrCreate(['slug' => $role], ['name' => $role]));
        $this->actingAs($user);
    }

    private function save(array $guides)
    {
        return $this->from(route('admin.platform-settings.index'))
            ->put(route('admin.platform-settings.login-guides'), ['guides' => $guides]);
    }

    public function test_each_login_page_shows_only_its_own_guides(): void
    {
        $this->staff('super-admin');
        $guides = [];
        foreach (array_keys(self::PAGES) as $audience) {
            $guides[$audience] = [['title' => "Guide for $audience", 'url' => "https://example.org/$audience.pdf"]];
        }
        $this->save($guides)->assertSessionHasNoErrors()->assertSessionHas('platform_settings_tab', 'guides');
        $this->get(route('admin.platform-settings.index'))->assertOk()
            ->assertSee('name="guides[mentor][0][title]"', false)->assertSee('https://example.org/mentor.pdf');
        auth()->logout();

        foreach (self::PAGES as $audience => $route) {
            $page = $this->get(route($route))->assertOk()->assertSee('href="https://example.org/'.$audience.'.pdf"', false);
            foreach (array_diff(array_keys(self::PAGES), [$audience]) as $other) {
                $page->assertDontSee("Guide for $other");
            }
        }
    }

    public function test_login_pages_show_no_guides_section_by_default_or_after_removal(): void
    {
        $this->staff('super-admin');
        $this->save(['staff' => [['title' => 'Old', 'url' => 'https://example.org']]]);
        $this->assertCount(1, LoginGuides::for('staff'));
        $this->put(route('admin.platform-settings.login-guides'))->assertSessionHasNoErrors();
        auth()->logout();

        foreach (self::PAGES as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('eh-login-guides');
        }
    }

    public function test_blank_rows_are_dropped_and_https_is_added(): void
    {
        $this->staff('super-admin');
        $this->save(['mentor' => [3 => ['title' => '', 'url' => ''], 7 => ['title' => 'Video', 'url' => 'example.org/video']]])
            ->assertSessionHasNoErrors();

        $this->assertSame([['title' => 'Video', 'url' => 'https://example.org/video']], LoginGuides::for('mentor'));
    }

    public function test_bad_or_incomplete_links_are_refused_and_the_typed_rows_are_kept(): void
    {
        $this->staff('super-admin');
        $this->save(['staff' => [['title' => 'Bad', 'url' => 'javascript:alert(1)']]])->assertSessionHasErrors('guides.staff.0.url');
        $this->save(['staff' => [['title' => 'Typed name', 'url' => '']]])->assertSessionHasErrors('guides.staff.0.url');
        $this->get(route('admin.platform-settings.index'))->assertOk()
            ->assertSee('value="Typed name"', false)->assertSee('requestedTab="guides"', false);
        $this->save(['staff' => [['title' => '', 'url' => 'https://example.org']]])->assertSessionHasErrors('guides.staff.0.title');
        $this->save(['staff' => array_fill(0, 11, ['title' => 'A', 'url' => 'https://example.org'])])->assertSessionHasErrors('guides.staff');
        $this->assertSame([], LoginGuides::for('staff'));
    }

    public function test_unsafe_links_saved_elsewhere_are_not_shown(): void
    {
        app(SettingsService::class)->set('login_guides.participant', [['title' => 'X', 'url' => 'javascript:alert(1)'], 'junk'], 'json');
        $this->get(route('login'))->assertOk()->assertDontSee('javascript:alert(1)', false);
    }

    public function test_staff_without_settings_permission_cannot_change_guides(): void
    {
        $this->staff('some-staff-role');
        $this->save(['staff' => [['title' => 'A', 'url' => 'https://example.org']]]);
        $this->assertSame([], LoginGuides::for('staff'));
    }
}
