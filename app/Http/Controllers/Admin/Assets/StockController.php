<?php

namespace App\Http\Controllers\Admin\Assets;

use App\Http\Controllers\Concerns\ExportsTables;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Services\NotificationDispatcher;
use App\Support\AdministrationAccess;
use App\Support\OperationsAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Consumable stock: what each store holds, and every movement that got it there. */
class StockController extends Controller
{
    use ExportsTables;

    public function __construct(private NotificationDispatcher $notifications) {}

    public function index(Request $request)
    {
        abort_unless(AdministrationAccess::viewsStock($request->user()), 403);
        $level = (string) $request->query('level', '');
        $branch = (string) $request->query('branch', '');
        $query = StockItem::withBalance()->orderBy('name')
            ->when($branch !== '', fn ($q) => $q->withSum(['movements as store_balance' => fn ($m) => $m->where('branch_id', $branch === 'main' ? null : (int) $branch)], 'quantity'))
            ->when($level === 'low', fn ($q) => $q->low())
            ->when($level === 'retired', fn ($q) => $q->where('is_active', false), fn ($q) => $q->where('is_active', true))
            ->when($request->filled('category'), fn ($q) => $q->where('category', (string) $request->query('category')))
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%")));

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Stock Balances', $query, ['Code' => 'code', 'Item' => 'name', 'Category' => 'category', 'Unit' => 'unit', 'In stock' => fn ($i) => StockItem::quantity($i->balance)]
                + ($branch !== '' ? ['In this store' => fn ($i) => StockItem::quantity($i->store_balance)] : [])
                + ['Reorder at' => fn ($i) => StockItem::quantity($i->reorder_level), 'Low' => fn ($i) => $i->isLow((float) $i->balance) ? 'Yes' : 'No']);
        }

        return view('admin.assets.stock.index', [
            'items' => $query->paginate(25)->withQueryString(), 'level' => $level, 'branch' => $branch,
            'stats' => ['items' => StockItem::where('is_active', true)->count(), 'low' => StockItem::low()->count(),
                'issued' => StockMovement::where('type', 'issued')->whereDate('moved_on', '>=', now()->startOfMonth())->distinct()->count('stock_item_id')],
        ] + $this->formData($request));
    }

    public function show(Request $request, StockItem $item)
    {
        abort_unless(AdministrationAccess::viewsStock($request->user()), 403);
        $held = $item->movements()->selectRaw('branch_id, sum(quantity) as held')->groupBy('branch_id')->with('branch:id,name')->get();

        return view('admin.assets.stock.show', [
            'item' => $item, 'balance' => $item->total(), 'held' => $held,
            'movements' => $item->movements()->with(['branch:id,name', 'issuedTo:id,name', 'supplier:id,name', 'creator:id,name'])->orderByDesc('moved_on')->orderByDesc('id')->paginate(25),
            'reversed' => $item->movements()->whereNotNull('reverses_id')->pluck('reverses_id')->flip(),
        ] + $this->formData($request));
    }

    /** Every movement of every item, for the stores report. */
    public function movements(Request $request)
    {
        abort_unless(AdministrationAccess::viewsStock($request->user()), 403);
        $branch = (string) $request->query('branch', '');
        $query = StockMovement::with(['item:id,code,name,unit', 'branch:id,name', 'issuedTo:id,name', 'supplier:id,name', 'creator:id,name'])
            ->when(isset(StockMovement::TYPES[(string) $request->query('type')]), fn ($q) => $q->where('type', $request->query('type')))
            ->when($branch !== '', fn ($q) => $q->where('branch_id', $branch === 'main' ? null : (int) $branch))
            ->when($request->date('from'), fn ($q, $d) => $q->whereDate('moved_on', '>=', $d))
            ->when($request->date('to'), fn ($q, $d) => $q->whereDate('moved_on', '<=', $d))
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($w) => $w->where('reference', 'like', "%{$s}%")->orWhere('note', 'like', "%{$s}%")
                ->orWhereHas('item', fn ($i) => $i->where('name', 'like', "%{$s}%")->orWhere('code', 'like', "%{$s}%"))->orWhereHas('issuedTo', fn ($u) => $u->where('name', 'like', "%{$s}%"))))
            ->orderByDesc('moved_on')->orderByDesc('id');

        if ($format = $this->exportFormat($request)) {
            return $this->exportTable($format, 'Stock Movements', $query, ['Date' => fn ($m) => $m->moved_on->format('d M Y'), 'Code' => fn ($m) => $m->item?->code, 'Item' => fn ($m) => $m->item?->name, 'Type' => fn ($m) => StockMovement::TYPES[$m->type] ?? $m->type,
                'Quantity' => fn ($m) => (float) $m->quantity, 'Unit' => fn ($m) => $m->item?->unit, 'Store' => fn ($m) => $m->branch?->name ?? 'Main store', 'Issued to' => fn ($m) => $m->issuedTo?->name, 'Supplier' => fn ($m) => $m->supplier?->name,
                'Unit cost (UGX)' => fn ($m) => $m->unit_cost === null ? '' : number_format((float) $m->unit_cost, 2), 'Reference' => 'reference', 'Note' => 'note', 'Recorded by' => fn ($m) => $m->creator?->name]);
        }

        return view('admin.assets.stock.movements', ['movements' => $query->paginate(25)->withQueryString(), 'branch' => $branch] + $this->formData($request));
    }

    public function store(Request $request)
    {
        $this->manage($request);
        $data = $request->validate($this->itemRules() + ['opening' => ['nullable', 'numeric', 'min:0', 'max:99999999'], 'opening_branch' => ['nullable', 'integer', 'exists:branches,id']]);
        $item = DB::transaction(function () use ($data, $request) {
            $item = StockItem::create(['code' => StockItem::nextCode(), 'reorder_level' => $data['reorder_level'] ?? 0] + collect($data)->except(['opening', 'opening_branch'])->all());
            if ((float) ($data['opening'] ?? 0) > 0) {
                $item->movements()->create(['type' => 'counted', 'quantity' => $data['opening'], 'branch_id' => $data['opening_branch'] ?? null, 'moved_on' => today(), 'note' => 'Opening balance', 'created_by' => $request->user()->id]);
            }

            return $item;
        });

        return redirect()->route('admin.stock.show', $item)->with('success', "{$item->name} added as {$item->code}.");
    }

    public function update(Request $request, StockItem $item)
    {
        $this->manage($request);
        $data = $request->validate($this->itemRules($item) + ['is_active' => ['required', 'boolean']]);
        if (! $data['is_active'] && $item->total() > 0) {
            throw ValidationException::withMessages(['is_active' => 'There is still stock. Issue it, or count it down to zero, before retiring the item.']);
        }
        $item->update(['reorder_level' => $data['reorder_level'] ?? 0] + $data);

        return back()->with('success', 'Item saved.');
    }

    public function move(Request $request, StockItem $item)
    {
        $this->manage($request);
        $type = (string) $request->input('type');
        $data = $request->validate([
            'type' => ['required', Rule::in(['received', 'issued', 'returned', 'counted', 'transfer'])],
            'quantity' => ['required', 'numeric', 'max:99999999', $type === 'counted' ? 'min:0' : 'gt:0', 'decimal:0,2'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'to_branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'moved_on' => ['required', 'date', 'before_or_equal:today'],
            'issued_to_user_id' => [$type === 'issued' ? 'required' : 'nullable', 'integer', Rule::in(OperationsAccess::staff()->pluck('id')->all())],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')],
            'unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => [$type === 'counted' ? 'required' : 'nullable', 'string', 'max:1000'],
        ], ['note.required' => 'Say why the count differs, for example damaged, expired or missing.'], ['issued_to_user_id' => 'person it is issued to', 'moved_on' => 'date', 'branch_id' => 'store', 'to_branch_id' => 'receiving store']);

        $from = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        $to = isset($data['to_branch_id']) ? (int) $data['to_branch_id'] : null;
        if ($type === 'transfer' && $from === $to) {
            throw ValidationException::withMessages(['to_branch_id' => 'Choose a different store to send it to.']);
        }

        [$before, $after] = DB::transaction(function () use ($item, $type, $data, $from, $to, $request) {
            // One movement at a time per item, so two people cannot issue the same stock.
            $item = StockItem::lockForUpdate()->findOrFail($item->id);
            abort_unless($item->is_active, 422, 'This item is retired.');
            $before = $item->total();
            $held = $item->balanceAt($from);
            $quantity = round((float) $data['quantity'], 2);
            if (in_array($type, ['issued', 'transfer'], true) && $quantity > $held) {
                throw ValidationException::withMessages(['quantity' => 'That store holds only '.StockItem::quantity($held).' '.$item->unit.'.']);
            }
            $base = ['type' => $type, 'moved_on' => $data['moved_on'], 'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'created_by' => $request->user()->id];
            if ($type === 'transfer') {
                $item->movements()->create(['quantity' => -$quantity, 'branch_id' => $from] + $base);
                $item->movements()->create(['quantity' => $quantity, 'branch_id' => $to] + $base);
            } else {
                $change = match ($type) {
                    'issued' => -$quantity,
                    'counted' => round($quantity - $held, 2),
                    default => $quantity,
                };
                if ($type === 'counted' && $change == 0) {
                    throw ValidationException::withMessages(['quantity' => 'The count matches the balance, so there is nothing to correct.']);
                }
                $item->movements()->create(['quantity' => $change, 'branch_id' => $from,
                    'issued_to_user_id' => in_array($type, ['issued', 'returned'], true) ? ($data['issued_to_user_id'] ?? null) : null,
                    'supplier_id' => $type === 'received' ? ($data['supplier_id'] ?? null) : null, 'unit_cost' => $type === 'received' ? ($data['unit_cost'] ?? null) : null] + $base);
            }

            return [$before, $item->total()];
        });
        $this->warnIfLow($item, $before, $after);

        return redirect()->route('admin.stock.show', $item)->with('success', StockMovement::TYPES[$type].' saved. '.StockItem::quantity($after)." {$item->unit} in stock.");
    }

    public function reverse(Request $request, StockMovement $movement)
    {
        $this->manage($request);
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']], ['note.required' => 'Say what was wrong.']);
        [$item, $before, $after] = DB::transaction(function () use ($movement, $data, $request) {
            $item = StockItem::lockForUpdate()->findOrFail($movement->stock_item_id);
            abort_unless($movement->reversible() && ! StockMovement::where('reverses_id', $movement->id)->exists(), 422, 'This movement cannot be reversed.');
            $before = $item->total();
            if ((float) $movement->quantity > $item->balanceAt($movement->branch_id)) {
                throw ValidationException::withMessages(['note' => 'Some of that stock has already left the store, so it cannot be reversed. Use a count correction.']);
            }
            $item->movements()->create(['type' => 'reversal', 'quantity' => -(float) $movement->quantity, 'branch_id' => $movement->branch_id, 'moved_on' => today(), 'note' => $data['note'], 'reverses_id' => $movement->id, 'created_by' => $request->user()->id]);

            return [$item, $before, $item->total()];
        });
        $this->warnIfLow($item, $before, $after);

        return back()->with('success', 'Movement reversed.');
    }

    private function manage(Request $request): void
    {
        abort_unless(AdministrationAccess::managesStock($request->user()), 403);
    }

    private function itemRules(?StockItem $item = null): array
    {
        return ['name' => ['required', 'string', 'max:255', Rule::unique('stock_items', 'name')->ignore($item?->id)], 'category' => ['required', Rule::in(StockItem::CATEGORIES)], 'unit' => ['required', 'string', 'max:40'],
            'reorder_level' => ['nullable', 'numeric', 'min:0', 'max:99999999'], 'notes' => ['nullable', 'string', 'max:2000']];
    }

    /** Told once, when the balance drops to the reorder level, not on every issue after it. */
    private function warnIfLow(StockItem $item, float $before, float $after): void
    {
        if ($item->isLow($after) && ! $item->isLow($before)) {
            $this->notifications->notifyMany(OperationsAccess::withRoles(['asset-stores-officer', 'operations-lead', 'operations-officer']), 'stock_low', "Low stock: {$item->name}",
                StockItem::quantity($after)." {$item->unit} left. Reorder level: ".StockItem::quantity($item->reorder_level).'.', route('admin.stock.show', $item, false));
        }
    }

    private function formData(Request $request): array
    {
        return [
            'manages' => AdministrationAccess::managesStock($request->user()),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'staff' => OperationsAccess::staff()->get(['id', 'name']),
            'suppliers' => Supplier::where('status', 'approved')->orderBy('name')->get(['id', 'name']),
        ];
    }
}
