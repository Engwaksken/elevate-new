<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Services\CmsContentService;

class ContentPageController extends Controller
{
    public function home(CmsContentService $cms)
    {
        $content = $cms->published('home');
        return $content ? view('cms.page', compact('content')) : view('home');
    }

    public function privacy(CmsContentService $cms)
    {
        return view('legal.document', ['doc' => $cms->legalDocument('privacy-policy')]);
    }

    public function terms(CmsContentService $cms)
    {
        return view('legal.document', ['doc' => $cms->legalDocument('terms')]);
    }

    public function faqs(CmsContentService $cms)
    {
        $content = $cms->published('faqs');
        // Published FAQ items, else the built-in starter list (unless the page was published with text only).
        $faqs = data_get($content, 'settings.faqs');
        if (! is_array($faqs) || $faqs === []) {
            $faqs = filled($content['body'] ?? null) ? [] : CmsContentService::defaultFaqs();
        }
        return view('cms.faqs', ['content' => $content ?? ['title' => 'Frequently Asked Questions'], 'faqs' => $faqs]);
    }

    /**
     * Public download page for the participant app. Gives search engines a
     * page about the app that links to its Google Play listing; desktop
     * visitors get a QR code to scan with their phone.
     */
    public function app(CmsContentService $cms)
    {
        $app = $cms->mobileApp();
        if (! $app) {
            return redirect()->route('home');
        }

        $qr = null;
        if (class_exists(\SimpleSoftwareIO\QrCode\Facades\QrCode::class)) {
            try {
                $qr = (string) \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(220)->margin(1)->errorCorrection('M')->generate($app['play_url']);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return view('cms.app', ['app' => $app, 'qr' => $qr]);
    }

    /** XML sitemap of the public pages, so search engines find them (including /app). */
    public function sitemap(CmsContentService $cms)
    {
        $urls = [route('home')];
        if ($cms->mobileApp()) {
            $urls[] = route('public.app');
        }

        // Built-in public pages, skipping any that need signing in.
        foreach (CmsContentService::PAGES as [, $routeName]) {
            $route = $routeName ? \Illuminate\Support\Facades\Route::getRoutes()->getByName($routeName) : null;
            if (! $route || $routeName === 'home') continue;
            $needsLogin = collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && (str_starts_with($m, 'auth') || $m === 'verified'));
            if (! $needsLogin && ! str_contains($route->uri(), '{')) {
                $urls[] = route($routeName);
            }
        }

        // Published custom CMS pages.
        if (\Illuminate\Support\Facades\Schema::hasTable('cms_pages')) {
            \App\Models\CmsPage::query()->whereNotNull('published_data')
                ->whereNotIn('slug', array_keys(CmsContentService::PAGES))
                ->pluck('slug')
                ->each(function (string $slug) use (&$urls) {
                    if (preg_match('/^[a-z][a-z0-9-]*$/', $slug)) $urls[] = route('public.pages.show', $slug);
                });
        }

        $urls = array_values(array_unique($urls));

        return response()->view('cms.sitemap', ['urls' => $urls], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function show(string $slug, CmsContentService $cms)
    {
        abort_if(array_key_exists($slug, CmsContentService::PAGES), 404);
        $content = $cms->published($slug);
        abort_unless($content, 404);
        return view('cms.page', compact('content'));
    }
}
