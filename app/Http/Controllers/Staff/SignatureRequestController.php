<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\SignatureRequest;
use App\Models\SignatureRequestRecipient;
use App\Models\User;
use App\Services\SignatureRequestService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * My Work → E-Signatures: send a PDF to reviewers, approvers and authorisers, sign
 * documents waiting for you, and download signed files and certificates.
 * Only the sender and the people on a request can open it.
 */
class SignatureRequestController extends Controller
{
    public const TABS = [
        'action' => 'Waiting for me',
        'sent' => 'Sent by me',
        'all' => 'All',
    ];

    public function __construct(private readonly SignatureRequestService $service)
    {
    }

    public function index(Request $request)
    {
        $userId = (int) auth()->id();
        $awaitingCount = SignatureRequest::awaiting($userId)->count();
        $tab = array_key_exists($request->get('tab'), self::TABS)
            ? $request->get('tab')
            : ($awaitingCount > 0 ? 'action' : 'all');

        $query = match ($tab) {
            'action' => SignatureRequest::awaiting($userId),
            'sent' => SignatureRequest::where('sender_id', $userId),
            default => SignatureRequest::involving($userId),
        };

        if ($search = trim((string) $request->get('search'))) {
            $query->where(fn ($q) => $q->where('title', 'like', "%{$search}%")
                ->orWhere('reference', 'like', "%{$search}%")
                ->orWhere('original_name', 'like', "%{$search}%"));
        }
        if (array_key_exists($status = (string) $request->get('status'), SignatureRequest::STATUSES)) {
            $query->where('status', $status);
        }

        $involving = SignatureRequest::involving($userId);

        return view('staff.signatures.index', [
            'requests' => $query->with(['sender:id,name', 'recipients.user:id,name'])->latest()->paginate(15)->withQueryString(),
            'tab' => $tab,
            'tabs' => self::TABS,
            'statuses' => SignatureRequest::STATUSES,
            'staff' => SignatureRequestService::eligibleRecipients()->reject(fn (User $u) => $u->id === $userId)->values(),
            'stats' => [
                'action' => $awaitingCount,
                'out' => SignatureRequest::where('sender_id', $userId)->where('status', 'in_progress')->count(),
                'completed' => (clone $involving)->where('status', 'completed')->count(),
                'declined' => (clone $involving)->whereIn('status', ['declined', 'cancelled'])->count(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        // The signature boxes arrive as JSON text from the form.
        if (is_string($placements = $request->input('placements'))) {
            $request->merge(['placements' => json_decode($placements, true) ?? 'unreadable']);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'document' => ['required', 'file', 'mimes:pdf', 'max:'.SignatureRequestService::MAX_PDF_KB],
            'message' => ['nullable', 'string', 'max:2000'],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
            'sign_myself' => ['nullable', 'boolean'],
            'reviewers' => ['nullable', 'array', 'max:10'],
            'reviewers.*' => ['nullable', 'integer'],
            'approvers' => ['nullable', 'array', 'max:10'],
            'approvers.*' => ['nullable', 'integer'],
            'authorisers' => ['nullable', 'array', 'max:10'],
            'authorisers.*' => ['nullable', 'integer'],
            'placements' => ['nullable', 'array', 'max:200'],
            'placements.*.user_id' => ['required', 'integer'],
            'placements.*.page' => ['required', 'integer', 'min:1', 'max:5000'],
            'placements.*.x' => ['required', 'numeric', 'between:0,1'],
            'placements.*.y' => ['required', 'numeric', 'between:0,1'],
            'placements.*.w' => ['required', 'numeric', 'between:0.01,1'],
            'placements.*.h' => ['required', 'numeric', 'between:0.01,1'],
        ], [
            'placements.array' => 'The signature boxes could not be read. Please place them again.',
            'placements.max' => 'Use 200 signature boxes or fewer.',
        ]);
        $data['sign_myself'] = $request->boolean('sign_myself');

        $signatureRequest = $this->service->create($request->user(), $request->file('document'), $data);
        $first = $signatureRequest->currentRecipient();

        $message = $first && (int) $first->user_id === (int) auth()->id()
            ? 'Request created. Add your signature to send it on.'
            : 'Sent to '.($first?->user?->name ?? 'the first person').' to '.($first?->verb() ?? 'sign').'. You will be notified as each person signs.';

        return redirect()->route('staff.signatures.show', $signatureRequest)->with('success', $message);
    }

    public function show(Request $request, SignatureRequest $signatureRequest)
    {
        $signatureRequest->load(['sender:id,name,email', 'recipients.user:id,name,email', 'events.user:id,name', 'versions']);
        $this->authoriseView($signatureRequest);

        $user = $request->user();
        $this->service->markViewed($signatureRequest, $user);
        $current = $signatureRequest->currentRecipient();
        $myTurn = $current && (int) $current->user_id === (int) $user->id;

        return view('staff.signatures.show', [
            'signatureRequest' => $signatureRequest->fresh(['sender:id,name,email', 'recipients.user:id,name,email', 'events.user:id,name', 'versions']),
            'current' => $current,
            'myTurn' => $myTurn,
            'myFields' => $myTurn ? ($current->signature_fields ?? []) : [],
            'otherFields' => $this->pendingFields($signatureRequest, $myTurn ? $current : null),
            'isSender' => (int) $signatureRequest->sender_id === (int) $user->id,
            'savedSignature' => $myTurn ? $this->service->savedSignature($user) : null,
            'canRemind' => $current
                && (int) $current->user_id !== (int) $user->id
                && (! $signatureRequest->last_reminded_at
                    || $signatureRequest->last_reminded_at->lte(now()->subHours(SignatureRequestService::REMINDER_GAP_HOURS))),
        ]);
    }

    /**
     * The current version for the in-page viewer, as base64 text: some
     * antivirus web filters blank raw PDF responses fetched by scripts.
     */
    public function document(SignatureRequest $signatureRequest)
    {
        $signatureRequest->loadMissing('recipients');
        $this->authoriseView($signatureRequest);
        abort_unless(Storage::disk(SignatureRequestService::DISK)->exists($signatureRequest->current_path), 404);

        return response(base64_encode(Storage::disk(SignatureRequestService::DISK)->get($signatureRequest->current_path)), 200, [
            'Content-Type' => 'text/plain; charset=US-ASCII',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
            'X-Document-Hash' => $signatureRequest->current_hash,
        ]);
    }

    public function sign(Request $request, SignatureRequest $signatureRequest)
    {
        $signatureRequest->loadMissing('recipients');
        $this->authoriseView($signatureRequest);

        $data = $request->validate([
            'signed_pdf' => ['required', 'file', 'max:'.SignatureRequestService::MAX_PDF_KB],
            'signature' => ['required', 'string', 'max:1500000'],
            'base_hash' => ['required', 'string', 'size:64'],
            'remember' => ['nullable', 'boolean'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->service->sign(
            $signatureRequest,
            $request->user(),
            $request->file('signed_pdf'),
            $data['signature'],
            $data['base_hash'],
            $request->boolean('remember'),
            $data['comment'] ?? null,
        );

        $message = $updated->status === 'completed'
            ? 'Signed. Everyone has now signed, and the completed document has been shared with all of them.'
            : 'Signed. '.($updated->currentRecipient()?->user?->name ?? 'The next person').' has been notified.';
        session()->flash('success', $message);

        return $request->expectsJson()
            ? response()->json(['redirect' => route('staff.signatures.show', $updated)])
            : redirect()->route('staff.signatures.show', $updated);
    }

    public function decline(Request $request, SignatureRequest $signatureRequest)
    {
        $signatureRequest->loadMissing('recipients');
        $this->authoriseView($signatureRequest);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $this->service->decline($signatureRequest, $request->user(), $data['reason']);

        return redirect()->route('staff.signatures.show', $signatureRequest)
            ->with('success', 'Done. '.$signatureRequest->sender->name.' has been told why.');
    }

    public function remind(Request $request, SignatureRequest $signatureRequest)
    {
        $recipient = $this->service->remind($signatureRequest, $request->user());

        return back()->with('success', 'Reminder sent to '.$recipient->user->name.'.');
    }

    public function cancel(Request $request, SignatureRequest $signatureRequest)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);
        $this->service->cancel($signatureRequest, $request->user(), $data['reason'] ?? null);

        return redirect()->route('staff.signatures.show', $signatureRequest)->with('success', 'Request cancelled. Anyone it was sent to has been told.');
    }

    public function download(SignatureRequest $signatureRequest)
    {
        $signatureRequest->loadMissing('recipients');
        $this->authoriseView($signatureRequest);

        $suffix = $signatureRequest->status === 'completed' ? ' (signed)' : ' (v'.$signatureRequest->current_version.')';

        return Storage::disk(SignatureRequestService::DISK)
            ->download($signatureRequest->current_path, $this->fileName($signatureRequest, $suffix));
    }

    public function original(SignatureRequest $signatureRequest)
    {
        $signatureRequest->loadMissing('recipients');
        $this->authoriseView($signatureRequest);

        return Storage::disk(SignatureRequestService::DISK)
            ->download($signatureRequest->original_path, $this->fileName($signatureRequest, ' (original)'));
    }

    /** Certificate of completion: who signed, when, from where, and the file fingerprints. */
    public function certificate(SignatureRequest $signatureRequest)
    {
        $signatureRequest->load(['sender:id,name,email', 'recipients.user:id,name,email', 'events.user:id,name', 'versions']);
        $this->authoriseView($signatureRequest);

        $signatures = $signatureRequest->recipients
            ->filter(fn ($r) => $r->signature_path && Storage::disk(SignatureRequestService::DISK)->exists($r->signature_path))
            ->mapWithKeys(fn ($r) => [$r->id => 'data:image/png;base64,'.base64_encode(Storage::disk(SignatureRequestService::DISK)->get($r->signature_path))]);

        return Pdf::loadView('staff.signatures.certificate', [
            'signatureRequest' => $signatureRequest,
            'signatures' => $signatures,
        ])->setPaper('a4')->download($this->fileName($signatureRequest, ' - signature certificate'));
    }

    public function forgetSignature(Request $request)
    {
        $this->service->forgetSignature($request->user());

        return back()->with('success', 'Your saved signature has been removed.');
    }

    /** Boxes other people still have to sign, outlined on the document. */
    private function pendingFields(SignatureRequest $signatureRequest, ?SignatureRequestRecipient $except): array
    {
        if (! $signatureRequest->isOpen()) {
            return [];
        }

        return $signatureRequest->recipients
            ->whereIn('status', ['pending', 'waiting'])
            ->where('id', '!=', $except?->id)
            ->flatMap(fn (SignatureRequestRecipient $recipient) => collect($recipient->signature_fields)->map(fn (array $box) => [
                ...$box,
                'name' => $recipient->user?->name,
                'role' => $recipient->roleLabel(),
            ]))
            ->values()
            ->all();
    }

    private function authoriseView(SignatureRequest $signatureRequest): void
    {
        abort_unless($signatureRequest->involves(auth()->user()), 403, 'You are not part of this signature request.');
    }

    private function fileName(SignatureRequest $signatureRequest, string $suffix): string
    {
        $base = Str::of($signatureRequest->title)->replaceMatches('/[^\pL\pN\s\-_.()]+/u', '')->squish()->limit(80, '')->toString();

        return ($base !== '' ? $base : $signatureRequest->reference).$suffix.'.pdf';
    }
}
