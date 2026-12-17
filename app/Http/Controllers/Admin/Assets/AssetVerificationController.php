<?php

namespace App\Http\Controllers\Admin\Assets;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetStocktake;
use App\Models\AssetStocktakeItem;
use App\Models\User;
use App\Services\NotificationDispatcher;
use App\Support\OperationsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Physical checks of the asset register. The register changes only when somebody else approves the result. */
class AssetVerificationController extends Controller
{
    use ExportsTables;

    public const CONDITIONS = ['new', 'good', 'fair', 'poor', 'damaged'];

    public function __construct(private NotificationDispatcher $notifications) {}

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($this->views($user) || AssetStocktake::where('conducted_by', $user->id)->exists(), 403);

        return view('admin.assets.verification.index', [
            'checks' => AssetStocktake::with(['checker:id,name', 'approver:id,name'])->withCount(['items', 'items as checked_count' => fn ($q) => $q->whereNotNull('checked_at'), 'items as missing_count' => fn ($q) => $q->whereNotNull('checked_at')->where('found', false)])
                ->when(! $this->views($user), fn ($q) => $q->where('conducted_by', $user->id))->orderByDesc('stocktake_date')->orderByDesc('id')->paginate(25),
            'manages' => $user->hasPermission('assets.manage'),
            'locations' => Asset::whereNotNull('location')->where('location', '!=', '')->distinct()->orderBy('location')->pluck('location'),
            'categories' => AssetCategory::orderBy('name')->get(['id', 'name']),
            'staff' => OperationsAccess::staff()->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->hasPermission('assets.manage'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'], 'stocktake_date' => ['required', 'date'], 'location' => ['nullable', 'string', 'max:255'],
            'asset_category_id' => ['nullable', 'integer', 'exists:asset_categories,id'],
            'conducted_by' => ['required', 'integer', Rule::in(OperationsAccess::staff()->pluck('id')->all())], 'notes' => ['nullable', 'string', 'max:2000'],
        ], [], ['conducted_by' => 'checker', 'stocktake_date' => 'date']);
        $assets = Asset::whereNotIn('status', ['disposed', 'retired'])->when($data['location'] ?? null, fn ($q, $l) => $q->where('location', $l))
            ->when($data['asset_category_id'] ?? null, fn ($q, $c) => $q->where('asset_category_id', $c))->pluck('id');
        if ($assets->isEmpty()) {
            throw ValidationException::withMessages(['location' => 'No assets match, so there is nothing to check.']);
        }
        unset($data['asset_category_id']);
        $check = DB::transaction(function () use ($data, $assets, $request) {
            $check = AssetStocktake::create($data + ['status' => 'in_progress', 'created_by' => $request->user()->id]);
            foreach ($assets->chunk(500) as $chunk) {
                AssetStocktakeItem::insert($chunk->map(fn ($id) => ['asset_stocktake_id' => $check->id, 'asset_id' => $id, 'found' => false, 'created_at' => now(), 'updated_at' => now()])->all());
            }

            return $check;
        });
        if ((int) $check->conducted_by !== (int) $request->user()->id) {
            $this->tell([$check->conducted_by], $check, 'Assets to check', $assets->count().' asset(s) to find and check, starting '.$check->stocktake_date->format('d M Y').'.');
        }

        return redirect()->route('admin.assets.verification.show', $check)->with('success', $assets->count().' asset(s) to check.');
    }

    public function show(Request $request, AssetStocktake $check)
    {
        $user = $request->user();
        $this->authorizeView($user, $check);
        $result = (string) $request->query('result', '');
        $query = $check->items()->with(['asset', 'checkedBy:id,name'])->join('assets', 'assets.id', '=', 'asset_stocktake_items.asset_id')->select('asset_stocktake_items.*')
            ->when($result === 'unchecked', fn ($q) => $q->whereNull('checked_at'))
            ->when($result === 'found', fn ($q) => $q->where('found', true))
            ->when($result === 'missing', fn ($q) => $q->whereNotNull('checked_at')->where('found', false))
            ->when($result === 'changed', fn ($q) => $q->where('found', true)->where(fn ($w) => $w->whereColumn('observed_condition', '!=', 'assets.condition')->orWhereRaw("coalesce(observed_location, '') != coalesce(assets.location, '')")))
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($w) => $w->where('assets.asset_code', 'like', "%{$s}%")->orWhere('assets.asset_tag', 'like', "%{$s}%")->orWhere('assets.serial_number', 'like', "%{$s}%")->orWhere('assets.description', 'like', "%{$s}%")))
            ->orderBy('assets.asset_code');

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, "Asset Verification {$check->name}", $query->get(), ['Asset' => fn ($i) => $i->asset->asset_code, 'Description' => fn ($i) => $i->asset->description, 'Tag' => fn ($i) => $i->asset->asset_tag,
                'Result' => fn ($i) => $i->checked_at ? ($i->found ? 'Found' : 'Missing') : 'Not checked', 'Registered location' => fn ($i) => $i->asset->location, 'Found at' => 'observed_location', 'Registered condition' => fn ($i) => $i->asset->condition,
                'Condition found' => 'observed_condition', 'Note' => 'variance_notes', 'Checked by' => fn ($i) => $i->checkedBy?->name, 'Checked on' => fn ($i) => $i->checked_at?->format('d M Y H:i')]);
        }

        $count = fn () => $check->items();

        return view('admin.assets.verification.show', [
            'check' => $check->load(['checker:id,name', 'approver:id,name']), 'items' => $query->paginate(50)->withQueryString(), 'result' => $result,
            'stats' => ['all' => $count()->count(), 'unchecked' => $count()->whereNull('checked_at')->count(), 'found' => $count()->where('found', true)->count(), 'missing' => $count()->whereNotNull('checked_at')->where('found', false)->count()],
            'canCheck' => $check->canCheck($user), 'canApprove' => $check->canApprove($user), 'manages' => $user->hasPermission('assets.manage'),
        ]);
    }

    /** Saves the rows on the page that were marked found or missing; the others stay unchecked. */
    public function record(Request $request, AssetStocktake $check)
    {
        abort_unless($check->canCheck($request->user()), 403);
        $data = $request->validate([
            'items' => ['required', 'array', 'max:50'], 'items.*.result' => ['nullable', Rule::in(['found', 'missing'])], 'items.*.condition' => ['nullable', Rule::in(self::CONDITIONS)],
            'items.*.location' => ['nullable', 'string', 'max:190'], 'items.*.note' => ['nullable', 'string', 'max:1000'],
        ]);
        $saved = 0;
        foreach ($check->items()->whereIn('id', array_keys($data['items']))->get() as $item) {
            $row = $data['items'][$item->id];
            if (empty($row['result'])) {
                continue;
            }
            $found = $row['result'] === 'found';
            $item->fill(['found' => $found, 'observed_condition' => $found ? ($row['condition'] ?? null) : null, 'observed_location' => $found ? ($row['location'] ?? null) : null, 'variance_notes' => $row['note'] ?? null]);
            // Saving the page again does not put a new name on rows somebody else checked.
            if (! $item->checked_at || $item->isDirty()) {
                $item->fill(['checked_by' => $request->user()->id, 'checked_at' => now()])->save();
                $saved++;
            }
        }

        return back()->with($saved ? 'success' : 'error', $saved ? "{$saved} asset(s) saved." : 'Nothing new to save. Mark assets as found or missing first.');
    }

    public function submit(Request $request, AssetStocktake $check)
    {
        abort_unless($check->canCheck($request->user()), 403);
        $left = $check->items()->whereNull('checked_at')->count();
        if ($left) {
            return back()->with('error', "{$left} asset(s) are not checked yet. Mark each one as found or missing.");
        }
        $check->update(['status' => 'completed', 'submitted_at' => now()]);
        $approvers = User::where('user_type', 'staff')->where('status', 'active')->get()->filter(fn ($u) => $u->hasPermission('assets.manage') && $check->canApprove($u));
        $this->tell($approvers->modelKeys(), $check, 'Asset verification to approve', 'Every asset has been checked. The register changes when you approve.');

        return back()->with('success', 'Sent for approval.'.($approvers->isEmpty() ? ' Nobody else can approve it yet: give another person the "Assets Manage" permission.' : ''));
    }

    public function decide(Request $request, AssetStocktake $check)
    {
        $user = $request->user();
        abort_unless($check->canApprove($user), 403, 'Somebody who did not take part in the check has to approve it.');
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'return'])], 'reason' => ['required_if:decision,return', 'nullable', 'string', 'max:1000']], ['reason.required_if' => 'Say what has to be checked again.']);

        if ($data['decision'] === 'return') {
            $check->update(['status' => 'in_progress', 'submitted_at' => null, 'notes' => trim($check->notes."\n".now()->format('d M Y').", {$user->name}: ".$data['reason'])]);
            $this->tell([$check->conducted_by], $check, 'Check these assets again', $data['reason']);

            return back()->with('success', 'Sent back to the checker.');
        }

        $changed = DB::transaction(function () use ($check, $user) {
            $check = AssetStocktake::lockForUpdate()->findOrFail($check->id);
            abort_if($check->approved_at, 409, 'This has already been approved.');
            $changed = 0;
            foreach ($check->items()->with('asset')->get() as $item) {
                $asset = $item->asset;
                // Disposed or retired while the check was running: leave it alone.
                if (! $asset || in_array($asset->status, ['disposed', 'retired'], true)) {
                    continue;
                }
                if (! $item->found) {
                    $asset->status = 'lost';
                } else {
                    $asset->condition = $item->observed_condition ?: $asset->condition;
                    $asset->location = $item->observed_location ?: $asset->location;
                    if ($asset->status === 'lost') {
                        $asset->status = $asset->assignments()->where('status', 'active')->exists() ? 'assigned' : 'available';
                    }
                }
                if ($asset->isDirty()) {
                    $asset->save();
                    $changed++;
                }
            }
            $check->update(['approved_by' => $user->id, 'approved_at' => now()]);

            return $changed;
        });
        $this->tell([$check->conducted_by], $check, 'Asset verification approved', "{$user->name} approved it.");

        return back()->with('success', "Approved. {$changed} asset record(s) updated.");
    }

    private function views(User $user): bool
    {
        return $user->hasAnyPermission(['assets.view', 'assets.manage']);
    }

    private function authorizeView(User $user, AssetStocktake $check): void
    {
        abort_unless($this->views($user) || (int) $check->conducted_by === (int) $user->id, 403);
    }

    private function tell(array $ids, AssetStocktake $check, string $title, string $message): void
    {
        $this->notifications->notifyMany(User::whereIn('id', array_filter($ids))->where('status', 'active')->get(), 'asset_verification', "{$title}: {$check->name}", $message, route('admin.assets.verification.show', $check, false));
    }
}
