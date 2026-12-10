<?php

namespace App\Services;

use App\Models\CmsPage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CmsContentService
{
    public const BLOCKS = [
        'hero' => 'Hero banner',
        'text' => 'Text section',
        'image_text' => 'Image & text',
        'features' => 'Feature cards',
        'stats' => 'Statistics',
        'cta' => 'Call to action',
        'section' => 'Section / Grid',
        'gallery' => 'Image grid',
        'video' => 'Video',
    ];

    /** Background modes every section can use. */
    public const BACKGROUNDS = [
        'none' => 'Default', 'color' => 'Solid colour', 'gradient' => 'Gradient',
        'image' => 'Image', 'video' => 'Video',
    ];

    public const SOCIAL_NETWORKS = [
        'facebook' => ['Facebook', 'fa-facebook-f'], 'x' => ['X (Twitter)', 'fa-x-twitter'],
        'linkedin' => ['LinkedIn', 'fa-linkedin-in'], 'instagram' => ['Instagram', 'fa-instagram'],
        'youtube' => ['YouTube', 'fa-youtube'], 'tiktok' => ['TikTok', 'fa-tiktok'],
        'whatsapp' => ['WhatsApp', 'fa-whatsapp'],
    ];

    /** Uploadable media: extension => mime. SVG is excluded (it can carry script). */
    public const MEDIA_TYPES = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp',
        'gif' => 'image/gif', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
    ];

    public const WIDGETS = [
        'heading' => 'Heading',
        'text' => 'Text',
        'image' => 'Image',
        'button' => 'Button',
        'spacer' => 'Spacer',
        'divider' => 'Divider',
        'video' => 'Video embed',
        'html' => 'Custom HTML',
    ];

    public const COLUMN_WIDTHS = ['1/1', '1/2', '1/3', '2/3', '1/4', '3/4', '1/6', '5/6'];

    /**
     * Conservative tag => allowed-attributes whitelist for the `html` widget.
     * Anything not listed is stripped (script/style/noscript/template/object/embed/applet
     * are dropped together with their content; other unknown tags are unwrapped).
     */
    private const HTML_ALLOWLIST = [
        'p' => [], 'br' => [], 'hr' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [],
        'u' => [], 's' => [], 'del' => [], 'ins' => [], 'mark' => [],
        'small' => [], 'sub' => [], 'sup' => [],
        'blockquote' => [], 'code' => [], 'pre' => [],
        'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'ul' => [], 'ol' => [], 'li' => [],
        'a' => ['href', 'title', 'target', 'rel'],
        'span' => [], 'div' => [],
        'img' => ['src', 'alt', 'title', 'width', 'height'],
        'figure' => [], 'figcaption' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [],
        'th' => ['colspan', 'rowspan'], 'td' => ['colspan', 'rowspan'],
        'iframe' => ['src', 'title', 'width', 'height', 'allowfullscreen'],
    ];

    public const PAGES = [
        'home' => ['Home', 'home'], 'site-header' => ['ElevateHer360', null], 'site-footer' => ['ElevateHer360', null],
        'privacy-policy' => ['Privacy Policy', 'legal.privacy'], 'terms' => ['Terms of Use', 'legal.terms'],
        'learning' => ['Courses', 'learning.index'], 'jobs' => ['Jobs', 'jobs.index'],
        'library' => ['Digital Library', 'library.index'], 'events' => ['Upcoming Events', 'events.index'],
        'faqs' => ['Frequently Asked Questions', 'public.faqs'], 'mentor-signup' => ['Become a Mentor', 'public.partners.mentor'],
        'employer-signup' => ['Register an Employer', 'public.partners.employer'],
        'register' => ['Participant Registration', 'register'], 'login' => ['Participant Sign In', 'login'],
    ];

    public function published(string $slug): ?array
    {
        // Public pages must still render during deployments before CMS migrations run.
        $attributes = request()->attributes;
        if (! $attributes->has('cms.available')) {
            $attributes->set('cms.available', Schema::hasTable('cms_pages'));
        }
        if (! $attributes->get('cms.available')) return null;
        $key = 'cms.published.'.$slug;
        if (! $attributes->has($key)) {
            $attributes->set($key, CmsPage::where('slug', $slug)->value('published_data'));
        }
        return $attributes->get($key);
    }

    public function text(string $slug, string $field, string $fallback = ''): string
    {
        return (string) data_get($this->published($slug), $field, $fallback);
    }

    public function render(?string $body): string
    {
        // Render markdown and allow raw HTML so admins can paste rich content
        // (headings, links, lists, images), then sanitise the result with the
        // strict whitelist so scripts, event handlers and unsafe navigation
        // are stripped.
        $html = Str::markdown($body ?? '', ['html_input' => 'allow', 'allow_unsafe_links' => false]);
        return $this->sanitizeHtml($html);
    }

    public function publicUrl(CmsPage $page): ?string
    {
        if (in_array($page->slug, ['site-header', 'site-footer'], true)) return null;
        $route = self::PAGES[$page->slug][1] ?? null;
        return $route ? route($route) : route('public.pages.show', $page->slug);
    }

    public function sections(array $content): array
    {
        $sections = data_get($content, 'settings.sections', []);
        return is_array($sections) ? array_values(array_filter($sections, fn ($s) => is_array($s) && ! empty($s['type']))) : [];
    }

    public function safeUrl(?string $url): bool
    {
        $url = trim((string) $url);
        if ($url === '') return true;
        if (preg_match('#^/(?!/)[A-Za-z0-9/_.?=&%\#-]*$#', $url)) return true;
        // In-page anchors such as #platform (section anchor IDs).
        if (preg_match('/^#[A-Za-z][A-Za-z0-9_-]*$/', $url)) return true;
        if (filter_var($url, FILTER_VALIDATE_URL)) {
            return in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''), ['https', 'http'], true);
        }
        return false;
    }

    /** Public URL for a file stored on the public disk under cms/ (served by a route, so no storage symlink is needed). */
    public function mediaUrl(?string $path): ?string
    {
        $path = (string) $path;
        if (! $this->isMediaPath($path)) return null;
        // Relative, so images keep working whatever scheme/host Laravel sees behind the host's proxy or SSL.
        return \Illuminate\Support\Facades\Route::has('cms.media') ? route('cms.media', ['path' => $path], false) : null;
    }

    /**
     * Clean an image/video address before it is stored: percent-encode
     * characters that break src/url() (spaces, quotes, brackets) instead of
     * rejecting the whole URL, and make links to this site's own uploads relative.
     */
    public function normalizeMediaUrl(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') return '';
        $url = strtr($url, [' ' => '%20', '"' => '%22', "'" => '%27', '(' => '%28', ')' => '%29', '<' => '%3C', '>' => '%3E']);
        if (preg_match('#^https?://[^/]+(/cms-media/cms/[A-Za-z0-9/_.-]+)$#i', $url, $m)) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $own = array_filter([strtolower((string) request()->getHost()), strtolower((string) parse_url((string) config('app.url'), PHP_URL_HOST))]);
            if (in_array($host, $own, true)) return $m[1];
        }
        return $url;
    }

    public function isMediaPath(string $path): bool
    {
        if ($path === '' || str_contains($path, '\\') || str_starts_with($path, '/')) return false;
        $segments = explode('/', $path);
        return count($segments) >= 2 && $segments[0] === 'cms'
            && ! array_intersect($segments, ['', '.', '..'])
            && (bool) preg_match('#^[A-Za-z0-9/_.-]+$#', $path)
            && array_key_exists(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::MEDIA_TYPES);
    }

    /** A URL that is safe to place inside CSS url("...") and HTML src attributes. */
    public function safeMediaUrl(?string $url): bool
    {
        $url = trim((string) $url);
        return $url !== '' && $this->safeUrl($url) && ! preg_match('/["\'()\\\\\s<>]/', $url);
    }

    /** Turn YouTube watch/short links and Vimeo page links into embed URLs; anything else is returned unchanged. */
    public function toEmbedUrl(?string $url): string
    {
        $url = trim((string) $url);
        if (preg_match('#^https?://(?:www\.|m\.)?youtube\.com/watch\?(?:.*&)?v=([A-Za-z0-9_-]{6,})#', $url, $m)
            || preg_match('#^https?://youtu\.be/([A-Za-z0-9_-]{6,})#', $url, $m)
            || preg_match('#^https?://(?:www\.)?youtube\.com/(?:shorts|live)/([A-Za-z0-9_-]{6,})#', $url, $m)) {
            return 'https://www.youtube.com/embed/'.$m[1];
        }
        if (preg_match('#^https?://(?:www\.)?vimeo\.com/([0-9]+)#', $url, $m)) {
            return 'https://player.vimeo.com/video/'.$m[1];
        }
        return $url;
    }

    /** A directly playable video file (uploaded or an external .mp4/.webm). */
    public function isDirectVideo(?string $url): bool
    {
        $url = trim((string) $url);
        if (! $this->safeMediaUrl($url)) return false;
        $ext = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
        return in_array($ext, ['mp4', 'webm'], true);
    }

    /** Embed URL for a background video iframe: autoplay, muted, looping, no controls. */
    public function backgroundEmbedUrl(string $embed): string
    {
        if (preg_match('#/embed/([A-Za-z0-9_-]+)$#', $embed, $m)) {
            return $embed.'?autoplay=1&mute=1&loop=1&playlist='.$m[1].'&controls=0&showinfo=0&modestbranding=1&playsinline=1&rel=0';
        }
        return $embed.'?background=1&autoplay=1&muted=1&loop=1';
    }

    /**
     * The built-in home page (resources/views/home.blade.php) as editable
     * sections, so admins start from the existing content and layout.
     */
    public static function defaultHomeSections(): array
    {
        $none = ['bg' => 'none'];
        return [
            [
                'type' => 'hero', 'design' => 'classic', 'label' => 'Main banner',
                'eyebrow' => 'Your complete growth journey',
                'title' => 'Learn, connect, build your career and move into opportunity.',
                'text' => 'ElevateHer360 brings training, mentorship, career development, employment opportunities and digital resources together under one account.',
                'primary_label' => 'Get Started', 'primary_url' => '#get-started',
                'secondary_label' => 'Explore the Platform', 'secondary_url' => '#platform',
                'image_url' => '',
                'panel_eyebrow' => 'One connected journey', 'panel_title' => 'From registration to outcomes',
                'items' => [
                    ['title' => 'Learn', 'text' => 'Courses, assessments, attendance and certificates'],
                    ['title' => 'Connect', 'text' => 'Mentors, goals, sessions and milestones'],
                    ['title' => 'Prepare', 'text' => 'Career coaching, skills and resume building'],
                    ['title' => 'Progress', 'text' => 'Job applications, employment and outcome tracking'],
                ],
                'style' => $none,
            ],
            [
                'type' => 'features', 'design' => 'classic', 'label' => 'Platform features',
                'eyebrow' => 'Everything in one place', 'title' => 'One participant. One platform.',
                'intro' => 'Your learning, mentorship, career and employment journey stays connected to one profile.',
                'items' => [
                    ['icon' => 'fa-graduation-cap', 'title' => 'Learning', 'text' => 'Explore courses, lessons, assessments, attendance, progress tracking and certificates.', 'url' => '/learning', 'link_label' => 'Explore Learning'],
                    ['icon' => 'fa-handshake', 'title' => 'Mentorship', 'text' => 'Connect with mentors, manage goals, sessions, milestones and action plans.', 'url' => '/mentorship', 'link_label' => 'Open Mentorship'],
                    ['icon' => 'fa-briefcase', 'title' => 'Jobs', 'text' => 'Discover opportunities, save jobs, apply and track your application journey.', 'url' => '/jobs', 'link_label' => 'View Jobs'],
                    ['icon' => 'fa-book-open', 'title' => 'Digital Library', 'text' => 'Access curated learning, career and professional development resources.', 'url' => '/library', 'link_label' => 'Browse Library'],
                    ['icon' => 'fa-compass', 'title' => 'Career Development', 'text' => 'Strengthen career readiness, interview skills and workplace preparation.', 'url' => '/career/resumes', 'link_label' => 'Build Your Career'],
                    ['icon' => 'fa-file-lines', 'title' => 'Resume Builder', 'text' => 'Build and manage professional resumes for job and career opportunities.', 'url' => '/career/resumes', 'link_label' => 'Build Resume'],
                    ['icon' => 'fa-calendar-days', 'title' => 'Calendar', 'text' => 'Keep training, mentorship, deadlines and interview dates organised.', 'url' => '/dashboard', 'link_label' => 'View Calendar'],
                    ['icon' => 'fa-chart-line', 'title' => 'Your Progress', 'text' => 'Follow achievements across learning, mentorship, jobs and employment outcomes.', 'url' => '/dashboard', 'link_label' => 'View Progress'],
                ],
                'style' => $none + ['anchor' => 'platform'],
            ],
            [
                'type' => 'stats', 'design' => 'classic', 'label' => 'Impact',
                'eyebrow' => 'Designed for measurable impact', 'title' => 'Connecting programme delivery to participant outcomes.',
                'intro' => 'ElevateHer360 provides a connected view from participant registration and training through mentorship, career development, employment and self-employment outcomes.',
                'items' => [
                    ['value' => 'One', 'label' => 'Identity', 'icon' => 'fa-user', 'text' => 'One participant profile across the platform.'],
                    ['value' => '360', 'label' => 'Journey', 'icon' => 'fa-arrows-rotate', 'text' => 'Connected learning-to-opportunity journey.'],
                    ['value' => 'RBAC', 'label' => 'Access', 'icon' => 'fa-shield-halved', 'text' => 'Secure role-based access control.'],
                    ['value' => 'M&E', 'label' => 'Results', 'icon' => 'fa-chart-column', 'text' => 'Outcome tracking.'],
                ],
                'style' => $none + ['anchor' => 'impact'],
            ],
            [
                'type' => 'cta', 'design' => 'classic', 'label' => 'Closing call to action',
                'eyebrow' => 'Take the next step', 'title' => 'Ready to begin your ElevateHer360 journey?',
                'content' => 'Create one participant account for learning, mentorship, careers, jobs and digital resources.',
                'button_label' => 'Create Account', 'button_url' => '/register',
                'secondary_label' => 'Sign In', 'secondary_url' => '/login',
                'style' => $none,
            ],
        ];
    }

    public const LEGAL = [
        'privacy-policy' => [
            'title' => 'Privacy Policy', 'route' => 'legal.privacy', 'icon' => 'fa-user-shield', 'partial' => 'legal.partials.privacy-body',
            'intro' => 'This policy explains what personal data ElevateHer360 collects through its website and participant mobile app, why we collect it, who we share it with, how long we keep it, and the choices and rights you have.',
        ],
        'terms' => [
            'title' => 'Terms of Use', 'route' => 'legal.terms', 'icon' => 'fa-file-contract', 'partial' => 'legal.partials.terms-body',
            'intro' => 'These terms set out the rules for using the ElevateHer360 website and participant mobile app. Please read them together with our Privacy Policy.',
        ],
    ];

    /** Starter FAQs (category, question, Markdown answer) that admins edit and publish. */
    public static function defaultFaqs(): array
    {
        $email = config('legal.support_email') ?: 'support@elevateher360.org';
        return [
            ['category' => 'Getting started', 'question' => 'What is ElevateHer360?', 'answer' => 'ElevateHer360 is one platform for your learning, mentorship, career development and job journey. With a single account you can take courses, connect with mentors, build your resume, explore jobs and use the digital library.'],
            ['category' => 'Getting started', 'question' => 'Who can join ElevateHer360?', 'answer' => "There are three ways to take part:\n\n- **Participants** register to learn, get mentored and find opportunities.\n- **Mentors** sign up to guide women in technology.\n- **Employers** register to post jobs and find skilled talent.\n\nChoose your path on the [home page](/#get-started)."],
            ['category' => 'Getting started', 'question' => 'How do I create an account?', 'answer' => "Select **Register**, fill in your details and submit the form. We then send you an email with a verification link. Open it to confirm your address and activate your account."],
            ['category' => 'Getting started', 'question' => 'I did not receive my verification email. What should I do?', 'answer' => "Check your spam or junk folder first. If it is not there, sign in and select **Resend verification email** on the verification screen. Make sure you registered with an email address you can access."],
            ['category' => 'Account & sign-in', 'question' => 'I forgot my password. How do I reset it?', 'answer' => "Select **Sign In**, then **Forgot password?**. Enter the email address on your account and we will send you a link to choose a new password. The link expires after a short time, so use it promptly."],
            ['category' => 'Account & sign-in', 'question' => 'How do I update my profile details?', 'answer' => 'Sign in and open **Profile** from your dashboard. Keeping your details up to date helps us match you with the right courses, mentors and opportunities.'],
            ['category' => 'Account & sign-in', 'question' => 'How do I delete my account?', 'answer' => 'You can ask us to delete your account and personal data at any time from the [account deletion page](/account-deletion). Read our [Privacy Policy](/privacy-policy) to see what happens to your data.'],
            ['category' => 'Learning & certificates', 'question' => 'How do I enrol in a course?', 'answer' => "Browse the [course catalogue](/learning), open a course and follow the instructions to apply or enrol. Some courses open for applications at set times; you will be told when your application is accepted. Your courses then appear under **My Learning**."],
            ['category' => 'Learning & certificates', 'question' => 'How is my progress tracked?', 'answer' => 'Your lessons, assessments and attendance are recorded as you go. Open a course from **My Learning** to see your progress and what is left to complete.'],
            ['category' => 'Learning & certificates', 'question' => 'Will I receive a certificate?', 'answer' => "Yes, for courses that award one, once you meet the completion requirements set by the course team. Your certificates appear in your account, where you can download or share them. Each certificate can be verified online by employers and partners."],
            ['category' => 'Mentorship', 'question' => 'How does mentorship work?', 'answer' => "Open **Mentorship** from your dashboard to find mentors and send a request. Once a mentor accepts, you can agree goals, schedule sessions and track milestones together."],
            ['category' => 'Mentorship', 'question' => 'How do I become a mentor?', 'answer' => 'Complete the [mentor sign-up form](/mentors/signup). Our team reviews every application and will contact you once your mentor account is approved.'],
            ['category' => 'Careers & jobs', 'question' => 'How do I apply for jobs?', 'answer' => 'Browse open opportunities on the [jobs page](/jobs), open a job and select **Apply**. You can save jobs to come back to later and follow the status of your applications from your dashboard.'],
            ['category' => 'Careers & jobs', 'question' => 'Can ElevateHer360 help me build a resume?', 'answer' => 'Yes. The resume builder lets you create professional resumes from templates, keep several versions and download them. Career tools can also help you strengthen your resume and prepare cover letters.'],
            ['category' => 'Careers & jobs', 'question' => 'How can my organisation post jobs?', 'answer' => 'Register your organisation on the [employer sign-up page](/employers/signup). After approval you can post opportunities and review applicants.'],
            ['category' => 'Digital library', 'question' => 'What is in the digital library?', 'answer' => 'The [digital library](/library) has curated learning, career and professional development resources. Many can be read online; some downloads need approval, which you can request from the resource page.'],
            ['category' => 'Mobile app', 'question' => 'Is there a mobile app?', 'answer' => 'Yes. The ElevateHer360 participant mobile app uses the same account as the website, so you can sign in with your existing details.'],
            ['category' => 'Mobile app', 'question' => 'Can I use the app offline?', 'answer' => 'Some content you have already opened stays available offline, and certain actions are saved on your device and sent to us automatically when you reconnect.'],
            ['category' => 'Privacy & support', 'question' => 'How is my personal data protected?', 'answer' => 'We collect only what we need to run the platform, protect it with security controls and never sell it. Our [Privacy Policy](/privacy-policy) explains what we collect, why, who we share it with and your rights.'],
            ['category' => 'Privacy & support', 'question' => 'How do I get help?', 'answer' => "Signed-in participants can use **Help & Support** in their dashboard. You can also email us at [{$email}](mailto:{$email}) and our team will get back to you."],
        ];
    }

    /** The built-in (draft) text of a legal page as HTML, used until an admin publishes their own. */
    public function legalDefaultHtml(string $slug): string
    {
        $partial = self::LEGAL[$slug]['partial'] ?? null;
        return $partial && view()->exists($partial) ? trim(view($partial)->render()) : '';
    }

    /** The built-in legal text tidied for the editor textarea (no indentation, single blank lines). */
    public function legalEditorText(string $slug): string
    {
        $html = preg_replace('/^[ \t]+/m', '', $this->legalDefaultHtml($slug));
        return trim(preg_replace("/\n{3,}/", "\n\n", $html));
    }

    /**
     * Everything the professional legal layout needs: published CMS text when
     * there is some, otherwise the built-in draft.
     */
    public function legalDocument(string $slug): array
    {
        $meta = self::LEGAL[$slug];
        $content = $this->published($slug);
        $hasPublished = filled($content['body'] ?? null);
        $html = $hasPublished ? $this->render($content['body']) : $this->legalDefaultHtml($slug);
        [$html, $toc] = $this->withHeadingAnchors($html);
        $publishedAt = $hasPublished ? \App\Models\CmsPage::where('slug', $slug)->value('published_at') : null;
        return [
            'slug' => $slug,
            'title' => trim((string) ($content['title'] ?? '')) ?: $meta['title'],
            'intro' => trim((string) ($content['summary'] ?? '')) ?: $meta['intro'],
            'updated' => $publishedAt ? \Illuminate\Support\Carbon::parse($publishedAt)->format('j F Y') : config('legal.last_updated', '30 September 2026'),
            'version' => config('app.policy_version', '1.0'),
            'html' => $html,
            'toc' => $toc,
            'is_default' => ! $hasPublished,
            'email' => config('legal.support_email') ?: 'support@elevateher360.org',
        ];
    }

    /** Give every <h2> a stable id and return [html, [[id, label], ...]] for a table of contents. */
    public function withHeadingAnchors(string $html): array
    {
        if (trim($html) === '') return ['', []];
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?><div id="__root">'.$html.'</div>');
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        // HTML parsing does not consistently register arbitrary id attributes
        // with DOMDocument::getElementById across libxml versions. Use XPath so
        // anchor generation and heading renumbering always run.
        $root = (new \DOMXPath($dom))->query('//*[@id="__root"]')->item(0);
        if (! $root) return [$html, []];
        $toc = [];
        $used = [];
        $sectionNumber = 0;
        foreach ($root->getElementsByTagName('h2') as $h2) {
            $label = trim(preg_replace('/\s+/', ' ', $h2->textContent));
            if ($label === '') continue;
            // CMS-authored copies sometimes repeat "1." on every heading.
            // Re-number all section headings consistently for both legal pages.
            $label = preg_replace('/^\d+[.)]\s*/', '', $label);
            $sectionNumber++;
            $h2->textContent = $sectionNumber.'. '.$label;
            // The built-in text wraps each heading in <section id="...">; reuse that anchor.
            $parent = $h2->parentNode;
            if ($parent instanceof \DOMElement && $parent->tagName === 'section' && $parent->getAttribute('id') !== '') {
                $id = $parent->getAttribute('id');
            } else {
                $id = Str::slug(preg_replace('/^\d+[.)]\s*/', '', $label)) ?: 'section';
                $base = $id;
                for ($i = 2; isset($used[$id]); $i++) $id = $base.'-'.$i;
                $h2->setAttribute('id', $id);
            }
            $used[$id] = true;
            $toc[] = [$id, $label];
        }
        $out = '';
        foreach ($root->childNodes as $child) $out .= $dom->saveHTML($child);
        return [$out, $toc];
    }

    /** Return $raw[$key] when it is one of $allowed, otherwise $default. */
    public static function pick(array $raw, string $key, array $allowed, string $default): string
    {
        $value = $raw[$key] ?? $default;
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    public function hexColor($value): string
    {
        $value = trim((string) $value);
        return preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value) ? strtolower($value) : '';
    }

    /** Normalise the "Background & layout" options posted for a section. */
    public function parseStyle($raw, string $legacyBackground = ''): array
    {
        $raw = is_array($raw) ? $raw : [];
        $bg = (string) ($raw['bg'] ?? 'none');
        if (! array_key_exists($bg, self::BACKGROUNDS)) $bg = 'none';
        $image = $this->normalizeMediaUrl($raw['bg_image'] ?? '');
        $video = $this->toEmbedUrl($this->normalizeMediaUrl($raw['bg_video'] ?? ''));
        $style = [
            'bg' => $bg,
            'bg_color' => $this->hexColor($raw['bg_color'] ?? ''),
            'bg_color2' => $this->hexColor($raw['bg_color2'] ?? ''),
            'gradient_angle' => max(0, min(360, (int) ($raw['gradient_angle'] ?? 135))),
            'bg_image' => $this->safeMediaUrl($image) ? $image : '',
            'bg_size' => self::pick($raw, 'bg_size', ['cover', 'contain', 'repeat'], 'cover'),
            'bg_position' => self::pick($raw, 'bg_position', ['center', 'top', 'bottom', 'left', 'right'], 'center'),
            'parallax' => ! empty($raw['parallax']),
            'bg_video' => ($this->isDirectVideo($video) || $this->isValidVideoEmbed($video)) ? $video : '',
            'overlay_color' => $this->hexColor($raw['overlay_color'] ?? ''),
            'overlay_opacity' => max(0, min(90, (int) ($raw['overlay_opacity'] ?? 0))),
            'text_tone' => self::pick($raw, 'text_tone', ['auto', 'light', 'dark'], 'auto'),
            'padding' => self::pick($raw, 'padding', ['none', 'sm', 'md', 'lg', 'xl'], 'md'),
            'align' => self::pick($raw, 'align', ['left', 'center'], 'left'),
            'full_width' => ! empty($raw['full_width']),
            'min_height' => max(0, min(100, (int) ($raw['min_height'] ?? 0))),
            'anchor' => preg_match('/^[a-z][a-z0-9-]{0,40}$/', (string) ($raw['anchor'] ?? '')) ? $raw['anchor'] : '',
        ];
        // Older "Section / Grid" blocks stored a single background field (hex or "soft").
        if ($bg === 'none' && $legacyBackground !== '') {
            if ($legacyBackground === 'soft') $style['bg_color'] = '#fffaf5';
            elseif ($hex = $this->hexColor($legacyBackground)) $style['bg_color'] = $hex;
            if ($style['bg_color'] !== '') $style['bg'] = 'color';
        }
        return $style;
    }

    /**
     * Presentation for a section's outer element: extra classes, inline style,
     * and the optional video/overlay layers. Inputs are re-validated here so
     * stored data that bypassed the editor still cannot inject CSS or markup.
     */
    public function appearance(array $section): array
    {
        $s = is_array($section['style'] ?? null) ? $section['style'] : [];
        if (($section['type'] ?? '') === 'section' && empty($s) && ! empty($section['background'])) {
            $s = $this->parseStyle([], (string) $section['background']);
            $s['full_width'] = ! empty($section['full_width']);
        }
        $bg = (string) ($s['bg'] ?? 'none');
        $css = [];
        $classes = [];
        $video = null;
        $iframe = null;
        $color = $this->hexColor($s['bg_color'] ?? '');
        if ($bg === 'color' && $color) {
            $css[] = 'background:'.$color;
        } elseif ($bg === 'gradient' && $color) {
            $color2 = $this->hexColor($s['bg_color2'] ?? '') ?: $color;
            $css[] = 'background:linear-gradient('.((int) ($s['gradient_angle'] ?? 135)).'deg,'.$color.','.$color2.')';
        } elseif ($bg === 'image' && $this->safeMediaUrl($s['bg_image'] ?? '')) {
            $size = $s['bg_size'] ?? 'cover';
            $pos = in_array($s['bg_position'] ?? 'center', ['center', 'top', 'bottom', 'left', 'right'], true) ? $s['bg_position'] : 'center';
            $css[] = 'background-color:'.($color ?: '#222');
            $css[] = 'background-image:url("'.$s['bg_image'].'")';
            $css[] = 'background-position:'.$pos;
            $css[] = $size === 'repeat' ? 'background-repeat:repeat' : 'background-repeat:no-repeat;background-size:'.($size === 'contain' ? 'contain' : 'cover');
            if (! empty($s['parallax'])) $classes[] = 'cms-bg-parallax';
        } elseif ($bg === 'video') {
            $url = (string) ($s['bg_video'] ?? '');
            if ($this->isDirectVideo($url)) $video = $url;
            elseif ($this->isValidVideoEmbed($url)) $iframe = $this->backgroundEmbedUrl($url);
            if ($video || $iframe) $css[] = 'background:'.($color ?: '#111');
        }
        $hasMedia = $video || $iframe || ($bg === 'image' && $css);
        $tone = $s['text_tone'] ?? 'auto';
        if ($tone === 'auto' && $hasMedia) $tone = 'light';
        if (in_array($tone, ['light', 'dark'], true)) $classes[] = 'cms-tone-'.$tone;
        if ($css || $video || $iframe) $classes[] = 'cms-has-bg';
        $padding = $s['padding'] ?? 'md';
        if (in_array($padding, ['none', 'sm', 'lg', 'xl'], true)) $classes[] = 'cms-pad-'.$padding;
        if (($s['align'] ?? 'left') === 'center') $classes[] = 'cms-align-center';
        if (($h = (int) ($s['min_height'] ?? 0)) > 0) {
            $css[] = 'min-height:'.min(100, $h).'vh';
            $classes[] = 'cms-min-height';
        }
        $overlayOpacity = (int) ($s['overlay_opacity'] ?? 0);
        $overlay = $overlayOpacity > 0
            ? 'background:'.($this->hexColor($s['overlay_color'] ?? '') ?: '#000000').';opacity:'.round(min(90, $overlayOpacity) / 100, 2)
            : null;
        if ($overlay) $classes[] = 'cms-has-bg';

        return [
            'class' => implode(' ', array_unique($classes)),
            'style' => implode(';', $css),
            'video' => $video,
            'iframe' => $iframe,
            'overlay' => $overlay,
            'full_width' => ! empty($s['full_width']),
            'anchor' => preg_match('/^[a-z][a-z0-9-]{0,40}$/', (string) ($s['anchor'] ?? '')) ? $s['anchor'] : null,
        ];
    }

    /**
     * The participant app's Google Play listing, from the published footer.
     * Null until an admin adds the link and publishes the footer.
     *
     * @return array{play_url:string,package:string,heading:string}|null
     */
    public function mobileApp(): ?array
    {
        $app = (array) data_get($this->published('site-footer'), 'settings.footer.app', []);
        $url = trim((string) ($app['play_url'] ?? ''));
        $package = $url !== '' ? self::playStorePackage($url) : null;
        if ($package === null) return null;

        return [
            'play_url' => 'https://play.google.com/store/apps/details?id='.$package,
            'package' => $package,
            'heading' => trim((string) ($app['heading'] ?? '')) ?: 'Get the ElevateHer360 app',
        ];
    }

    /** The package name in a Google Play listing link, or null if it isn't one. */
    public static function playStorePackage(string $url): ?string
    {
        $parts = parse_url($url);
        if (! is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== 'play.google.com'
            || ! str_starts_with((string) ($parts['path'] ?? ''), '/store/apps/details')) {
            return null;
        }
        parse_str((string) ($parts['query'] ?? ''), $query);
        $id = (string) ($query['id'] ?? '');

        return preg_match('/^[a-zA-Z][a-zA-Z0-9_]*(\.[a-zA-Z][a-zA-Z0-9_]*)+$/', $id) ? $id : null;
    }

    /** Published header/footer settings merged over defaults, for the public layout. */
    public function siteChrome(): array
    {
        $header = $this->published('site-header');
        $footer = $this->published('site-footer');
        $h = (array) data_get($header, 'settings.header', []);
        $a = (array) data_get($header, 'settings.announcement', []);
        $f = (array) data_get($footer, 'settings.footer', []);
        $media = fn ($content) => ($p = $content['image_path'] ?? null) ? $this->mediaUrl($p) : null;
        return [
            'header' => $header,
            'footer' => $footer,
            'site_name' => trim((string) ($header['title'] ?? '')) ?: 'ElevateHer360',
            'tagline' => $header ? (string) ($header['summary'] ?? '') : 'Women in Technology Uganda',
            'header_logo' => $media($header),
            'footer_logo' => $media($footer),
            'h' => $h + ['logo_height' => 48, 'show_name' => true, 'show_tagline' => true, 'sticky' => true, 'show_partners' => true, 'show_auth' => true],
            'announcement' => $a,
            'f' => $f + ['show_logo' => true],
            'app' => $this->mobileApp(),
        ];
    }

    /**
     * Validate a video `embed_url` as an HTTPS YouTube or Vimeo embed only.
     * Accepts youtube.com/embed, youtube-nocookie.com/embed and player.vimeo.com/video.
     */
    public function isValidVideoEmbed(?string $url): bool
    {
        $url = trim((string) $url);
        if ($url === '') return false;
        $parts = parse_url($url);
        if (! is_array($parts)) return false;
        if (strtolower((string) ($parts['scheme'] ?? '')) !== 'https') return false;
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');
        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true)) {
            return (bool) preg_match('#^/embed/[A-Za-z0-9_-]+$#', $path);
        }
        if (in_array($host, ['player.vimeo.com', 'www.player.vimeo.com'], true)) {
            return (bool) preg_match('#^/video/[0-9]+$#', $path);
        }
        return false;
    }

    /**
     * Sanitize raw HTML for the `html` widget using a strict whitelist.
     * Removes <script>/<style>/<noscript>/<template>/<object>/<embed>/<applet>,
     * every on* event attribute, inline style attributes, javascript:/vbscript:/data:/file:
     * URIs, and any non-HTTPS iframe. Unknown tags are unwrapped (children kept).
     */
    public function sanitizeHtml(string $html): string
    {
        $html = trim($html);
        if ($html === '') return '';

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) return strip_tags($html);

        $body = $dom->getElementsByTagName('body')->item(0);
        if (! $body) return '';

        $this->sanitizeNodes($body);

        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }
        return trim($out);
    }

    private function sanitizeNodes(\DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }
        foreach ($children as $child) {
            if ($child->nodeType === XML_ELEMENT_NODE) {
                $this->sanitizeElement($child);
            } elseif ($child->nodeType !== XML_TEXT_NODE) {
                $node->removeChild($child);
            }
        }
    }

    private function sanitizeElement(\DOMElement $element): void
    {
        $tag = strtolower($element->nodeName);

        if (in_array($tag, ['script', 'style', 'noscript', 'template', 'object', 'embed', 'applet'], true)) {
            if ($element->parentNode) $element->parentNode->removeChild($element);
            return;
        }

        if (! isset(self::HTML_ALLOWLIST[$tag])) {
            $this->unwrapElement($element);
            return;
        }

        $this->sanitizeAttributes($element, self::HTML_ALLOWLIST[$tag]);

        if ($tag === 'iframe' && ! $this->isHttpsUri($element->getAttribute('src'))) {
            if ($element->parentNode) $element->parentNode->removeChild($element);
            return;
        }

        $this->sanitizeNodes($element);
    }

    private function unwrapElement(\DOMElement $element): void
    {
        $parent = $element->parentNode;
        if (! $parent) return;
        $this->sanitizeNodes($element);
        while ($element->childNodes->length > 0) {
            $parent->insertBefore($element->childNodes->item(0), $element);
        }
        $parent->removeChild($element);
    }

    private function sanitizeAttributes(\DOMElement $element, array $allowed): void
    {
        $names = [];
        foreach ($element->attributes as $attr) {
            $names[] = $attr->name;
        }
        foreach ($names as $name) {
            $lower = strtolower($name);
            $value = trim($element->getAttribute($name));

            if (str_starts_with($lower, 'on') || $lower === 'style') {
                $element->removeAttribute($name);
                continue;
            }
            if (! in_array($lower, $allowed, true)) {
                $element->removeAttribute($name);
                continue;
            }
            if ($lower === 'href' || $lower === 'src') {
                if (! $this->isSafeUri($value)) $element->removeAttribute($name);
            } elseif ($lower === 'target' && ! in_array(strtolower($value), ['_blank', '_self'], true)) {
                $element->removeAttribute($name);
            }
        }
    }

    private function isSafeUri(string $value): bool
    {
        $value = trim($value);
        if ($value === '' || $value[0] === '#') return true;
        if (preg_match('#^(javascript|vbscript|data|file):#i', $value)) return false;
        if (str_starts_with($value, '//')) return true;
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        if ($scheme === '') return true;
        return in_array($scheme, ['http', 'https', 'mailto'], true);
    }

    private function isHttpsUri(string $value): bool
    {
        $value = trim($value);
        if ($value === '') return false;
        return strtolower((string) parse_url($value, PHP_URL_SCHEME)) === 'https';
    }
}
