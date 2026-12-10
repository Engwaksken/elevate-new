<?php

namespace Tests\Feature;

use App\Models\CmsPage;
use App\Models\Role;
use App\Models\User;
use App\Services\CmsContentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CmsMobileAppLinkTest extends TestCase
{
    use RefreshDatabase;

    private const PLAY = 'https://play.google.com/store/apps/details?id=org.elevateher360.app';

    private function admin(): void
    {
        $user = User::factory()->create(['user_type' => 'staff', 'status' => 'active']);
        $user->roles()->attach(Role::firstOrCreate(['slug' => 'administrator'], ['name' => 'Administrator']));
        $this->actingAs($user);
    }

    private function publishFooter(array $app)
    {
        $page = CmsPage::where('slug', 'site-footer')->firstOrFail();

        return $this->put(route('admin.cms.update', $page), [
            'title' => $page->title,
            'action' => 'publish',
            'footer' => ['app' => $app],
        ]);
    }

    public function test_footer_editor_has_the_mobile_app_fields(): void
    {
        $this->admin();
        $this->get(route('admin.cms.edit', CmsPage::where('slug', 'site-footer')->first()))
            ->assertOk()->assertSee('Mobile app')->assertSee('name="footer[app][play_url]"', false);
    }

    public function test_published_play_link_shows_the_badge_and_app_page_with_structured_data(): void
    {
        $this->admin();
        $this->publishFooter(['play_url' => self::PLAY.'&hl=en', 'heading' => 'Learn on the go'])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/faqs')->assertOk()
            ->assertSee('Get it on Google Play')
            ->assertSee('href="'.self::PLAY.'"', false)
            ->assertSee('Learn on the go')
            ->assertSee('<meta name="google-play-app" content="app-id=org.elevateher360.app">', false);

        $this->get(route('home'))->assertOk()->assertSee('"@type":"MobileApplication"', false);

        $this->get(route('public.app'))->assertOk()
            ->assertSee('Download the ElevateHer360 app', false)
            ->assertSee('"downloadUrl":"'.self::PLAY.'"', false)
            ->assertSee('<link rel="canonical" href="'.route('public.app').'">', false);
    }

    public function test_only_real_play_store_links_are_accepted(): void
    {
        $this->admin();
        foreach (['https://example.com/app.apk', 'http://play.google.com/store/apps/details?id=org.x.app', 'https://play.google.com/store/apps/details', 'javascript:alert(1)'] as $bad) {
            $this->publishFooter(['play_url' => $bad])->assertSessionHasErrors('footer.app.play_url');
        }

        $this->assertSame('org.elevateher360.app', CmsContentService::playStorePackage(self::PLAY));
        $this->assertNull(CmsContentService::playStorePackage('https://play.google.com.evil.test/store/apps/details?id=a.b'));
    }

    public function test_without_a_link_nothing_shows_and_app_page_redirects_home(): void
    {
        $this->get('/faqs')->assertOk()->assertDontSee('Get it on Google Play')->assertDontSee('google-play-app');
        $this->get(route('public.app'))->assertRedirect(route('home'));
    }

    public function test_sitemap_lists_public_pages_and_the_app_page(): void
    {
        $this->get(route('public.sitemap'))->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
            ->assertSee('<loc>'.route('home').'</loc>', false)
            ->assertSee('<loc>'.route('legal.privacy').'</loc>', false)
            ->assertDontSee(route('public.app'), false);

        $this->admin();
        $this->publishFooter(['play_url' => self::PLAY])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get(route('public.sitemap'))->assertOk()->assertSee('<loc>'.route('public.app').'</loc>', false);
    }
}
