<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Event;
use App\Models\Job;
use App\Services\CmsContentService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Search engine and link-preview helpers for the public site: canonical
 * addresses, which pages stay out of search, the share image, and
 * schema.org structured data for jobs, events, courses and the organisation.
 */
class Seo
{
    public const ORGANISATION = 'Women in Technology Uganda';

    /** Pages that should never appear in search results. */
    private const NOINDEX_ROUTES = [
        'login', 'register', 'logout', 'password.*', 'verification.*', 'admin.*', 'staff.*',
        'partners.*', 'participant.*', 'dashboard', 'profile.*', 'jobs.saved', 'jobs.recommendations',
        'my-learning.*', 'learning.course.dashboard', 'notifications.*', 'certificates.*',
        'career.*', 'account-deletion.*', 'email.track', 'events.certificates.*',
    ];

    /** The page's one official address: no tracking or filter parameters, but keeps ?page=N. */
    public static function canonical(): string
    {
        $url = url()->current();
        $page = (int) request()->query('page', 1);

        return $page > 1 ? $url.'?page='.$page : $url;
    }

    public static function noindex(): bool
    {
        if (auth()->check() && ! request()->routeIs('home', 'public.*', 'legal.*', 'learning.index', 'learning.course.show', 'jobs.index', 'jobs.show', 'events.index', 'events.show')) {
            return true;
        }

        return request()->routeIs(...self::NOINDEX_ROUTES)
            // Search results repeat the main lists.
            || filled(request()->query('search')) || filled(request()->query('q'));
    }

    /** The image shown when a page is shared: the brand logo, or the app icon. */
    public static function defaultImage(): string
    {
        $logo = app(SettingsService::class)->get('branding.logo_path');
        if ($logo && Route::has('branding.asset')) {
            return route('branding.asset', ['type' => 'logo', 'v' => md5((string) $logo)]);
        }

        return asset('icons/pwa-512.png');
    }

    public static function plain(?string $text, int $limit = 300): string
    {
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return Str::limit(trim(preg_replace('/\s+/u', ' ', $text)), $limit);
    }

    /** A <script type="application/ld+json"> block, safe to print unescaped. */
    public static function script(?array $data): string
    {
        if (! $data) return '';

        return '<script type="application/ld+json">'
            .json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
            .'</script>';
    }

    public static function organisation(): array
    {
        $chrome = app(CmsContentService::class)->siteChrome();
        $footer = $chrome['f'] ?? [];
        $sameAs = array_values(array_filter((array) ($footer['social'] ?? [])));
        if ($app = $chrome['app'] ?? null) {
            $sameAs[] = $app['play_url'];
        }

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => self::ORGANISATION,
            'alternateName' => $chrome['site_name'] ?? 'ElevateHer360',
            'url' => url('/'),
            'logo' => self::defaultImage(),
            'email' => $footer['email'] ?? null,
            'telephone' => $footer['phone'] ?? null,
            'address' => ! empty($footer['address']) ? ['@type' => 'PostalAddress', 'streetAddress' => $footer['address'], 'addressCountry' => 'UG'] : null,
            'sameAs' => $sameAs ?: null,
        ]);
    }

    public static function website(): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => app(CmsContentService::class)->siteChrome()['site_name'] ?? 'ElevateHer360',
            'url' => url('/'),
        ];
    }

    /**
     * Google job search data. Null when the job can't be listed (closed, or
     * missing what Google requires), so nothing misleading is published.
     */
    public static function jobPosting(Job $job): ?array
    {
        if ($job->status !== 'published' || ($job->application_deadline && $job->application_deadline->isPast() && ! $job->application_deadline->isToday())) {
            return null;
        }
        $description = trim(implode("\n\n", array_filter([
            $job->description,
            filled($job->responsibilities) ? "Responsibilities:\n".$job->responsibilities : null,
            filled($job->requirements) ? "Requirements:\n".$job->requirements : null,
        ])));
        if ($description === '') return null;

        $types = [
            'full_time' => 'FULL_TIME', 'part_time' => 'PART_TIME', 'contract' => 'CONTRACTOR',
            'internship' => 'INTERN', 'temporary' => 'TEMPORARY', 'volunteer' => 'VOLUNTEER',
        ];
        $employer = $job->employer;
        $country = self::countryCode($job->country ?: $employer?->country);

        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'JobPosting',
            'title' => $job->title,
            'description' => nl2br(e($description), false),
            'datePosted' => ($job->published_at ?? $job->created_at)?->toDateString(),
            'validThrough' => $job->application_deadline?->copy()->endOfDay()->toIso8601String(),
            'employmentType' => $types[$job->employment_type] ?? null,
            'hiringOrganization' => array_filter([
                '@type' => 'Organization',
                'name' => $employer?->company_name ?: self::ORGANISATION,
                'sameAs' => filter_var($employer?->website, FILTER_VALIDATE_URL) ?: null,
            ]),
            'identifier' => ['@type' => 'PropertyValue', 'name' => 'ElevateHer360', 'value' => 'JOB-'.$job->id],
            'directApply' => true,
            'url' => route('jobs.show', $job),
        ];

        if ($job->work_arrangement === 'remote') {
            $data['jobLocationType'] = 'TELECOMMUTE';
            $data['applicantLocationRequirements'] = ['@type' => 'Country', 'name' => $country ?: 'UG'];
        } else {
            $data['jobLocation'] = [
                '@type' => 'Place',
                'address' => array_filter([
                    '@type' => 'PostalAddress',
                    'addressLocality' => $job->location ?: $employer?->location ?: 'Kampala',
                    'addressCountry' => $country ?: 'UG',
                ]),
            ];
        }

        if ((float) $job->salary_min > 0 || (float) $job->salary_max > 0) {
            $data['baseSalary'] = [
                '@type' => 'MonetaryAmount',
                'currency' => strtoupper($job->salary_currency ?: 'UGX'),
                'value' => array_filter([
                    '@type' => 'QuantitativeValue',
                    'minValue' => (float) $job->salary_min ?: null,
                    'maxValue' => (float) $job->salary_max ?: null,
                ]),
            ];
        }

        return array_filter($data, fn ($v) => $v !== null);
    }

    public static function event(Event $event): ?array
    {
        if (! $event->is_published || ! $event->starts_at) return null;

        $online = $event->delivery_mode === 'online';
        $physicalPlace = [
            '@type' => 'Place',
            'name' => $event->venue ?: ($event->district ?: 'Uganda'),
            'address' => array_filter(['@type' => 'PostalAddress', 'addressLocality' => $event->district ?: $event->venue, 'addressCountry' => 'UG']),
        ];
        $virtual = ['@type' => 'VirtualLocation', 'url' => route('events.show', $event)];

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Event',
            'name' => $event->title,
            'description' => self::plain($event->description, 500) ?: null,
            'startDate' => $event->starts_at->toIso8601String(),
            'endDate' => ($event->ends_at ?? $event->starts_at)->toIso8601String(),
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => match ($event->delivery_mode) {
                'online' => 'https://schema.org/OnlineEventAttendanceMode',
                'hybrid' => 'https://schema.org/MixedEventAttendanceMode',
                default => 'https://schema.org/OfflineEventAttendanceMode',
            },
            'location' => $online ? $virtual : ($event->delivery_mode === 'hybrid' ? [$physicalPlace, $virtual] : $physicalPlace),
            'image' => [self::defaultImage()],
            'organizer' => ['@type' => 'Organization', 'name' => self::ORGANISATION, 'url' => url('/')],
            'offers' => [
                '@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'UGX',
                'availability' => 'https://schema.org/InStock', 'url' => route('events.show', $event),
            ],
            'url' => route('events.show', $event),
        ]);
    }

    public static function course(Course $course): ?array
    {
        if ($course->status !== 'published') return null;
        $description = $course->briefDescription();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Course',
            'name' => $course->title,
            'description' => $description !== '' ? $description : $course->title,
            'courseCode' => $course->code ?: null,
            'url' => route('learning.course.show', $course),
            'image' => $course->thumbnail_path ? url($course->thumbnail_url) : null,
            'provider' => ['@type' => 'Organization', 'name' => self::ORGANISATION, 'sameAs' => url('/')],
            'offers' => ['@type' => 'Offer', 'category' => 'Free', 'price' => '0', 'priceCurrency' => 'UGX'],
            'hasCourseInstance' => [array_filter([
                '@type' => 'CourseInstance',
                'courseMode' => match ($course->delivery_mode) {
                    'online', 'self_paced' => 'Online',
                    'physical', 'in_person', 'onsite' => 'Onsite',
                    'blended', 'hybrid' => 'Blended',
                    default => null,
                },
                'startDate' => $course->start_date?->toDateString(),
                'endDate' => $course->end_date?->toDateString(),
                'courseWorkload' => $course->duration_hours ? 'PT'.(int) $course->duration_hours.'H' : null,
            ])],
        ]);
    }

    private static function countryCode(?string $country): ?string
    {
        $country = trim((string) $country);
        if ($country === '') return null;
        if (preg_match('/^[A-Za-z]{2}$/', $country)) return strtoupper($country);

        return [
            'uganda' => 'UG', 'kenya' => 'KE', 'tanzania' => 'TZ', 'rwanda' => 'RW', 'burundi' => 'BI',
            'south sudan' => 'SS', 'ethiopia' => 'ET', 'democratic republic of the congo' => 'CD', 'drc' => 'CD',
            'nigeria' => 'NG', 'ghana' => 'GH', 'south africa' => 'ZA',
        ][strtolower($country)] ?? $country;
    }
}
