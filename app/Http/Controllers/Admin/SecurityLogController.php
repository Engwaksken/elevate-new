<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\LoginAudit;
use App\Models\SecurityEvent;
use App\Support\PeriodFilter;
use Illuminate\Http\Request;

/** Failed sign-ins and blocked attacks (App\Services\SignInGuard, App\Http\Middleware\BlockDangerousUploads). */
class SecurityLogController extends Controller
{
    use ExportsTables;

    public const EVENTS = [
        'sign_in_blocked' => 'Sign-in blocked for an account',
        'address_blocked' => 'Address blocked: many accounts tried',
        'upload_blocked' => 'Dangerous file refused',
    ];

    public function index(Request $request)
    {
        $tab = $request->query('tab') === 'events' ? 'events' : 'sign-ins';
        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';

        if ($tab === 'events') {
            $query = SecurityEvent::query()
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('ip_address', 'like', "%{$search}%")->orWhere('event_type', 'like', "%{$search}%")->orWhere('context', 'like', "%{$search}%")));
            PeriodFilter::apply($query, 'occurred_at', $request);
            $query->latest('occurred_at')->latest('id');
        } else {
            $query = LoginAudit::query()->where('successful', false)
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('ip_address', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")));
            PeriodFilter::apply($query, 'attempted_at', $request);
            $query->latest('attempted_at')->latest('id');
        }

        if ($format = $this->exportFormat($request)) {
            return $tab === 'events'
                ? $this->exportTable($format, 'Blocked attacks', $query, [
                    'Time' => 'occurred_at',
                    'What happened' => fn ($e) => self::EVENTS[$e->event_type] ?? $e->event_type,
                    'Details' => fn ($e) => self::details($e),
                    'IP address' => 'ip_address',
                ])
                : $this->exportTable($format, 'Failed sign-ins', $query, [
                    'Time' => 'attempted_at',
                    'Email tried' => 'email',
                    'IP address' => 'ip_address',
                    'Device' => fn ($a) => $a->deviceLabel(),
                ]);
        }

        $failed = fn () => LoginAudit::where('successful', false);

        return view('admin.security-log.index', [
            'tab' => $tab,
            'rows' => $query->paginate(25)->withQueryString(),
            'stats' => [
                'day' => $failed()->where('attempted_at', '>=', now()->subDay())->count(),
                'accounts' => $failed()->where('attempted_at', '>=', now()->subWeek())->distinct()->count('email'),
                'addresses' => $failed()->where('attempted_at', '>=', now()->subWeek())->distinct()->count('ip_address'),
                'blocked' => SecurityEvent::whereIn('event_type', array_keys(self::EVENTS))->where('occurred_at', '>=', now()->subWeek())->count(),
            ],
        ]);
    }

    public static function details(SecurityEvent $event): string
    {
        return collect($event->context ?? [])->map(fn ($value, $key) => ucfirst(str_replace('_', ' ', $key)).': '.(is_scalar($value) ? $value : json_encode($value)))->implode(' · ');
    }
}
