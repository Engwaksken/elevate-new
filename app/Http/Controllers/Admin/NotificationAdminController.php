<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\NotificationDispatcher;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NotificationAdminController extends Controller
{
    use ExportsTables;

    /**
     * Administrators see everyone's notifications; people who may send them see those
     * they sent. Everyone else goes to their own notifications.
     */
    public function index(Request $request)
    {
        $user=$request->user();
        $isAdmin=$user->isSuperAdmin();
        if(! $isAdmin && ! $user->hasPermission('notifications.send')){
            return redirect()->route('notifications.index');
        }

        $visible=fn()=>UserNotification::query()->when(! $isAdmin,fn($q)=>$q->where('data->sent_by',$user->id));
        $query=$visible()->with('user')->latest();

        if($search=trim((string)$request->get('search'))){
            $query->where(function($q) use($search){
                $q->where('title','like',"%{$search}%")
                    ->orWhere('message','like',"%{$search}%")
                    ->orWhere('type','like',"%{$search}%")
                    ->orWhereHas('user',fn($u)=>$u
                        ->where('name','like',"%{$search}%")
                        ->orWhere('email','like',"%{$search}%"));
            });
        }

        if($type=$request->get('type')) $query->where('type',$type);

        if($read=$request->get('read_status')){
            if($read==='unread') $query->whereNull('read_at');
            if($read==='read') $query->whereNotNull('read_at');
        }

        if($format=$this->exportFormat($request)){
            return $this->exportTable($format,'Notification History',$query,[
                'Recipient'=>'user.name',
                'Recipient email'=>'user.email',
                'Type'=>'type',
                'Title'=>'title',
                'Message'=>'message',
                'Created'=>'created_at',
                'Read at'=>'read_at',
            ]);
        }

        $perPage=in_array((int)$request->get('per_page'),[10,25,50,100],true)
            ? (int)$request->get('per_page') : 25;

        return view('admin.notifications.index',[
            'notifications'=>$query->paginate($perPage)->withQueryString(),
            'types'=>$visible()
                ->select('type')->distinct()->orderBy('type')->pluck('type'),
            'stats'=>[
                'total'=>$visible()->count(),
                'unread'=>$visible()->whereNull('read_at')->count(),
                'read'=>$visible()->whereNotNull('read_at')->count(),
                'today'=>$visible()->whereDate('created_at',today())->count(),
            ],
            'canSend' => $request->user()->hasPermission('notifications.send'),
            'isAdmin' => $isAdmin,
            'recipientUsers' => $request->user()->hasPermission('notifications.send')
                ? User::where('status', 'active')->orderBy('name')->limit(1000)->get(['id','name','email','user_type'])
                : collect(),
            'recipientRoles' => $request->user()->hasPermission('notifications.send')
                ? Role::orderBy('name')->get(['id','name','slug'])
                : collect(),
        ]);
    }

    public function send(Request $request, NotificationDispatcher $dispatcher)
    {
        $data = $request->validate([
            'title' => ['required','string','max:190'],
            'message' => ['required','string','max:5000'],
            'action_url' => ['nullable','url','max:2048'],
            'user_ids' => ['nullable','array','max:200'],
            'user_ids.*' => ['integer','distinct','exists:users,id'],
            'role_ids' => ['nullable','array','max:100'],
            'role_ids.*' => ['integer','distinct','exists:roles,id'],
        ]);

        $userIds = $data['user_ids'] ?? [];
        $roleIds = $data['role_ids'] ?? [];
        if ($userIds === [] && $roleIds === []) {
            throw ValidationException::withMessages([
                'recipients' => 'Select one or more users or roles. Notifications are never sent to everyone by default.',
            ]);
        }

        $directUsers = User::where('status', 'active')->whereKey($userIds)->get();
        $roleUsers = $roleIds === []
            ? collect()
            : User::where('status', 'active')
                ->whereHas('roles', fn ($query) => $query->whereIn('roles.id', $roleIds))
                ->get();
        $recipients = $directUsers->merge($roleUsers)->unique('id')->values();

        if ($recipients->isEmpty()) {
            throw ValidationException::withMessages([
                'recipients' => 'None of the selected users or roles has an active recipient.',
            ]);
        }

        // People reached only through a role see which role it was for.
        $roleNames = Role::whereKey($roleIds)->pluck('name', 'id');
        $roleUsers->each(fn (User $u) => $u->loadMissing('roles:id,name'));
        $forRole = $roleUsers->keyBy('id')->diffKeys($directUsers->keyBy('id'))
            ->map(fn (User $u) => $u->roles->pluck('id')->map(fn ($id) => $roleNames[$id] ?? null)->filter()->implode(', '));

        foreach ($recipients as $recipient) {
            $dispatcher->notify($recipient, 'account_admin_notice', $data['title'], $data['message'], $data['action_url'] ?? null, array_filter([
                'sent_by' => $request->user()->id,
                'recipient_role_ids' => $roleIds,
                'for_role' => $forRole[$recipient->id] ?? null,
            ]));
        }
        $count = $recipients->count();

        return redirect()->route('admin.notifications.index')
            ->with('success', "Notification sent to {$count} selected user(s).");
    }

    public function bulkAction(Request $request)
    {
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'integer', 'distinct', 'exists:user_notifications,id'],
            'action' => ['required', 'in:mark_read,delete'],
        ]);

        $query = UserNotification::query()->whereIn('id', $data['ids']);
        if ($data['action'] === 'delete') {
            $count = $query->delete();
            $message = $count.' notification'.($count === 1 ? '' : 's').' deleted.';
        } else {
            $count = $query->whereNull('read_at')->update(['read_at' => now()]);
            $message = "Marked {$count} notification(s) as read.";
        }

        return redirect()->route('admin.notifications.index')
            ->with('success', $message);
    }
}
