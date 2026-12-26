<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\GreetingMessage;
use App\Services\AuditService;
use App\Services\GreetingService;
use App\Services\LeaveSettings;
use App\Support\GreetingAccess;
use App\Support\LeaveApprovalAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Birthday, public holiday and special-day messages: HR, the Communications Lead and administrators. */
class GreetingMessageController extends Controller
{
    public function __construct(private GreetingService $greetings, private LeaveSettings $holidays, private AuditService $audit)
    {
    }

    public function index(Request $request): View
    {
        $this->authorise($request);
        $tab = in_array($request->get('tab'), [...array_keys(GreetingMessage::KINDS), 'sent'], true) ? $request->get('tab') : 'birthday';
        $audienceOrder = array_flip(array_keys(GreetingMessage::AUDIENCES));
        $holidays = $this->holidays->publicHolidays();

        return view('admin.greetings.index', [
            'tab' => $tab,
            'messages' => $tab === 'sent' ? collect() : GreetingMessage::with('editor')->where('kind', $tab)->get()
                ->sortBy(fn ($m) => [$m->send_on ? -$m->send_on->timestamp : 0, mb_strtolower((string) $m->holiday), $audienceOrder[$m->audience] ?? 9])->values(),
            'birthdays' => $tab === 'birthday' ? $this->greetings->upcomingStaffBirthdays() : collect(),
            'noBirthDate' => $tab === 'birthday' ? $this->greetings->audienceQuery('staff')->whereDoesntHave('profile', fn ($p) => $p->whereNotNull('date_of_birth'))->count() : 0,
            'upcomingHolidays' => $holidays->filter(fn ($h) => $h['date'] >= today()->toDateString())->take(8)->map(fn ($h) => ['name' => $h['name'], 'date' => Carbon::parse($h['date'])])->values(),
            'holidayNames' => $holidays->pluck('name')->merge(GreetingMessage::whereNotNull('holiday')->pluck('holiday'))->unique(fn ($n) => mb_strtolower($n))->sort()->values(),
            'canEditHolidays' => LeaveApprovalAccess::isHr($request->user()),
            'sent' => $tab === 'sent' ? DB::table('greeting_sends')->selectRaw('sent_for, occasion, label, count(*) as total')
                ->groupBy('sent_for', 'occasion', 'label')->orderByDesc('sent_for')->orderBy('label')->paginate(25)->withQueryString() : null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorise($request);
        $request->validate(['kind' => ['required', Rule::in(array_keys(GreetingMessage::KINDS))]]);
        $message = GreetingMessage::create($this->validated($request, $request->input('kind')));
        $this->audit->log('greetings', 'created', $message, [], $message->toArray());

        return $this->back($message, 'Message added.');
    }

    public function update(Request $request, GreetingMessage $greeting): RedirectResponse
    {
        $this->authorise($request);
        $old = $greeting->toArray();
        $greeting->update($this->validated($request, $greeting->kind, $greeting));
        $this->audit->log('greetings', 'updated', $greeting, $old, $greeting->fresh()->toArray());

        return $this->back($greeting, 'Message saved.');
    }

    public function destroy(Request $request, GreetingMessage $greeting): RedirectResponse
    {
        $this->authorise($request);
        $this->audit->log('greetings', 'deleted', $greeting, $greeting->toArray());
        $greeting->delete();

        return $this->back($greeting, 'Message deleted.');
    }

    /** Send the saved message to yourself to see how it reads. */
    public function test(Request $request, GreetingMessage $greeting): RedirectResponse
    {
        $this->authorise($request);
        $holiday = $greeting->kind === 'holiday' ? ($greeting->holiday ?: 'Public Holiday') : null;
        $this->greetings->deliver($request->user(), $greeting, $holiday, 'Test: ');

        return $this->back($greeting, 'Test sent to you'.($greeting->send_email ? ' in the app and by email.' : ' in the app.'));
    }

    private function validated(Request $request, string $kind, ?GreetingMessage $current = null): array
    {
        $sameDay = $current?->send_on && $request->input('send_on') === $current->send_on->toDateString();
        $data = $request->validate([
            'audience' => ['required', Rule::in(array_keys(GreetingMessage::AUDIENCES))],
            'holiday' => ['nullable', 'string', 'max:120'],
            'send_on' => [$kind === 'special' ? 'required' : 'nullable', 'date', ...($sameDay ? [] : ['after_or_equal:today'])],
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:2000'],
        ], [], ['send_on' => 'date to send', 'body' => 'message']);

        $holiday = $kind === 'holiday' ? (trim((string) ($data['holiday'] ?? '')) ?: null) : null;

        // One message per group and holiday, so it is always clear which one is sent.
        if ($kind !== 'special' && GreetingMessage::where('kind', $kind)->where('audience', $data['audience'])
            ->when($holiday, fn ($q) => $q->whereRaw('LOWER(holiday) = ?', [mb_strtolower($holiday)]), fn ($q) => $q->whereNull('holiday'))
            ->when($current, fn ($q) => $q->whereKeyNot($current->id))->exists()) {
            throw ValidationException::withMessages(['audience' => 'There is already a message for this group'.($kind === 'holiday' ? ' and holiday' : '').'. Edit that one instead.']);
        }

        return [
            'kind' => $kind,
            'audience' => $data['audience'],
            'holiday' => $holiday,
            'send_on' => $kind === 'special' ? $data['send_on'] : null,
            'title' => trim($data['title']),
            'body' => trim($data['body']),
            'send_email' => $request->boolean('send_email'),
            'is_active' => $request->boolean('is_active'),
            'updated_by' => $request->user()->id,
        ];
    }

    private function authorise(Request $request): void
    {
        abort_unless(GreetingAccess::manages($request->user()), 403, 'Only HR, the Communications Lead and administrators can manage these messages.');
        abort_unless(GreetingAccess::ready(), 503, 'This page is being set up. Please try again shortly.');
    }

    private function back(GreetingMessage $message, string $text): RedirectResponse
    {
        return redirect()->route('admin.greetings.index', ['tab' => $message->kind])->with('success', $text);
    }
}
