<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LoginAudit;
use App\Services\AppUsageService;
use App\Support\PeriodFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class AuditLogController extends Controller
{
    use ExportsTables;

    public const ACCOUNT_TYPES=['participant'=>'Participant','staff'=>'Staff','mentor'=>'Mentor','employer'=>'Employer'];

    public function index(Request $request)
    {
        return match($request->query('tab')){
            'web'=>$this->webUsers($request),
            'app'=>$this->mobileApp($request),
            default=>$this->activity($request),
        };
    }

    /** Every successful sign-in on the website, by any kind of account. */
    private function webUsers(Request $request)
    {
        // Rows from before 24 Nov 2026 have no channel; only the website recorded them.
        $web=fn()=>LoginAudit::query()->where('successful',true)
            ->where(fn($q)=>$q->whereNull('channel')->orWhere('channel','!=','app'));

        $query=$web()->with('user:id,name,email,user_type');
        if($search=$this->text($request,'search')){
            $query->where(fn($q)=>$q->where('email','like',"%{$search}%")
                ->orWhere('ip_address','like',"%{$search}%")
                ->orWhereHas('user',fn($u)=>$u->where('name','like',"%{$search}%")->orWhere('email','like',"%{$search}%")));
        }
        if($type=$this->accountType($request)) $query->whereHas('user',fn($u)=>$u->where('user_type',$type));
        PeriodFilter::apply($query,'attempted_at',$request);
        $query->latest('attempted_at')->latest('id');

        if($format=$this->exportFormat($request)){
            return $this->exportTable($format,'Website sign-ins',$query,[
                'Signed in'=>'attempted_at',
                'User'=>fn($s)=>$s->user?->name ?? 'Deleted account',
                'User email'=>fn($s)=>$s->user?->email ?? $s->email,
                'Account type'=>fn($s)=>self::ACCOUNT_TYPES[$s->user?->user_type] ?? '',
                'Device'=>fn($s)=>$s->deviceLabel(),
                'Opened from the app'=>fn($s)=>$s->channel==='app-web' ? 'Yes' : 'No',
                'IP address'=>'ip_address',
            ],$this->tabFilters($request));
        }

        $month=now()->subDays(29)->startOfDay();

        return view('admin.audit-logs.index',[
            'tab'=>'web',
            'signIns'=>$query->paginate($this->perPage($request))->withQueryString(),
            'stats'=>[
                'today'=>$web()->where('attempted_at','>=',now()->startOfDay())->count(),
                'week'=>$web()->where('attempted_at','>=',now()->subDays(6)->startOfDay())->count(),
                'month'=>$web()->where('attempted_at','>=',$month)->count(),
                'people'=>$web()->where('attempted_at','>=',$month)->distinct()->count('user_id'),
            ],
        ]);
    }

    private function mobileApp(Request $request)
    {
        $usage=app(AppUsageService::class);
        $query=$usage->people();
        if($search=$this->text($request,'search')){
            $query->where(fn($q)=>$q->where('users.name','like',"%{$search}%")->orWhere('users.email','like',"%{$search}%"));
        }
        if($type=$this->accountType($request)) $query->where('users.user_type',$type);
        if($version=$this->text($request,'version')) $query->whereHas('appDevices',fn($d)=>$d->where('app_version',$version));
        PeriodFilter::apply($query,'app_seen.seen_at',$request);

        if($format=$this->exportFormat($request)){
            return $this->exportTable($format,'Mobile app users',$query,[
                'User'=>'name',
                'User email'=>'email',
                'Account type'=>fn($u)=>self::ACCOUNT_TYPES[$u->user_type] ?? '',
                'Last used the app'=>'app_seen_at',
                'App version'=>fn($u)=>$u->appDevices->first()?->app_version ?? '',
                'Phone'=>fn($u)=>self::platform($u->appDevices->first()?->platform),
            ],$this->tabFilters($request));
        }

        return view('admin.audit-logs.index',[
            'tab'=>'app',
            'people'=>$query->paginate($this->perPage($request))->withQueryString(),
            'stats'=>$usage->stats(),
            'breakdowns'=>[
                'App version'=>['Phones, last 30 days',$usage->phonesBy('app_version')],
                'Phone type'=>['Phones, last 30 days',$usage->phonesBy('platform')->mapWithKeys(fn($n,$p)=>[self::platform($p)=>$n])],
                'Account type'=>['People, last 30 days',$usage->byAccountType()->mapWithKeys(fn($n,$t)=>[self::ACCOUNT_TYPES[$t] ?? ucfirst((string)$t)=>$n])],
            ],
            'versions'=>\App\Models\ParticipantDeviceToken::whereNotNull('app_version')->distinct()->pluck('app_version')
                ->sort(fn($a,$b)=>version_compare($b,$a))->values(),
        ]);
    }

    public static function platform(?string $platform): string
    {
        return ['android'=>'Android','ios'=>'iPhone','web'=>'Web'][$platform] ?? (string)$platform;
    }

    private function text(Request $request,string $key): string
    {
        $value=$request->query($key);

        return is_string($value) ? trim($value) : '';
    }

    private function accountType(Request $request): ?string
    {
        $type=$this->text($request,'user_type');

        return isset(self::ACCOUNT_TYPES[$type]) ? $type : null;
    }

    private function perPage(Request $request): int
    {
        return in_array((int)$request->get('per_page'),[10,25,50,100],true) ? (int)$request->get('per_page') : 25;
    }

    /** Export headers list the filters, not which tab was open. */
    private function tabFilters(Request $request): array
    {
        return Arr::except($this->exportFiltersFromRequest($request,['user_type'=>'Account type']),['Tab']);
    }

    private function activity(Request $request)
    {
        $query=AuditLog::with('user')->latest('occurred_at');

        if($search=trim((string)$request->get('search'))){
            $query->where(function($q) use($search){
                $q->where('module','like',"%{$search}%")
                    ->orWhere('action','like',"%{$search}%")
                    ->orWhere('auditable_type','like',"%{$search}%")
                    ->orWhere('ip_address','like',"%{$search}%")
                    ->orWhereHas('user',fn($u)=>$u
                        ->where('name','like',"%{$search}%")
                        ->orWhere('email','like',"%{$search}%"));
            });
        }

        if($module=$request->get('module')) $query->where('module',$module);
        if($action=$request->get('action')) $query->where('action',$action);

        if($source=$this->text($request,'source')) $query->fromSource($source);

        if($request->filled('from')){
            $query->whereDate('occurred_at','>=',$request->date('from'));
        }

        if($request->filled('to')){
            $query->whereDate('occurred_at','<=',$request->date('to'));
        }

        if($format=$this->exportFormat($request)){
            return $this->exportTable($format,'Audit Logs',$query,[
                'Time'=>'occurred_at',
                'User'=>fn($l)=>$l->user?->name ?? 'System',
                'User email'=>'user.email',
                'Module'=>'module',
                'Action'=>'action',
                'Record'=>fn($l)=>$l->auditable_type ? class_basename($l->auditable_type).' #'.$l->auditable_id : '',
                'Source'=>fn($l)=>$l->sourceLabel(),
                'IP address'=>'ip_address',
            ]);
        }

        return view('admin.audit-logs.index',[
            'tab'=>'activity',
            'logs'=>$query->paginate($this->perPage($request))->withQueryString(),
            'modules'=>AuditLog::query()
                ->whereNotNull('module')
                ->select('module')->distinct()->orderBy('module')->pluck('module'),
            'actions'=>AuditLog::query()
                ->select('action')->distinct()->orderBy('action')->pluck('action'),
            'stats'=>[
                'total'=>AuditLog::count(),
                'today'=>AuditLog::whereDate('occurred_at',today())->count(),
                'users'=>AuditLog::whereNotNull('user_id')->distinct('user_id')->count('user_id'),
                'modules'=>AuditLog::whereNotNull('module')->distinct('module')->count('module'),
            ],
        ]);
    }
}
