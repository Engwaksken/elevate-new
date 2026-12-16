<?php

namespace App\Http\Controllers\Admin\Procurement;

use App\Http\Controllers\Controller;
use App\Models\ConceptNote;
use App\Models\PurchaseOrder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/** Procurement at a glance: approved concept notes, and purchase orders with their value, delivery and payment. */
class ProcurementDashboardController extends Controller
{
    private const PER_PAGE = 20;

    public function __invoke(Request $request)
    {
        $year = (int) $request->query('year', now()->year);
        $delivery = (string) $request->query('delivery');
        $payment = (string) $request->query('payment');

        // Delivery and payment states are worked out per order, so the year's orders are read together.
        $orders = PurchaseOrder::with('supplier:id,name', 'purchaseRequest:id,request_number', 'vouchers')
            ->where('status', '!=', 'draft')->whereYear('order_date', $year)->latest('order_date')->latest('id')->get();
        $active = $orders->where('status', '!=', 'cancelled');
        $notes = ConceptNote::where('status', 'approved')->whereYear('reviewed_at', $year);

        $shown = $orders
            ->when($delivery, fn ($c) => $c->filter(fn ($o) => $o->deliveryStatus() === $delivery))
            ->when($payment, fn ($c) => $c->filter(fn ($o) => $o->status !== 'cancelled' && $o->paymentStatus() === $payment))
            ->values();
        $page = LengthAwarePaginator::resolveCurrentPage();

        $oldest = collect([PurchaseOrder::min('order_date'), ConceptNote::where('status', 'approved')->min('reviewed_at')])
            ->filter()->map(fn ($date) => (int) substr((string) $date, 0, 4))->push(now()->year)->min();

        return view('admin.procurement.dashboard', [
            'year' => $year,
            'years' => range(now()->year, $oldest),
            'notes' => (clone $notes)->with('author:id,name', 'activity:id,title')->latest('reviewed_at')->take(10)->get(),
            'noteCount' => (clone $notes)->count(),
            'noteValue' => $this->money((clone $notes)->get(['currency', 'total_amount']), fn ($n) => (float) $n->total_amount),
            'orderCount' => $active->count(),
            'orderValue' => $this->money($active, fn ($o) => (float) $o->total_amount),
            'paidValue' => $this->money($active, fn ($o) => $o->paidAmount()),
            'unpaidValue' => $this->money($active, fn ($o) => max(0.0, (float) $o->total_amount - $o->paidAmount())),
            'deliveryCounts' => $active->countBy(fn ($o) => $o->deliveryStatus()),
            'paymentCounts' => $active->countBy(fn ($o) => $o->paymentStatus()),
            'orders' => new LengthAwarePaginator($shown->forPage($page, self::PER_PAGE), $shown->count(), self::PER_PAGE, $page, ['path' => $request->url(), 'query' => $request->query()]),
            'filters' => compact('delivery', 'payment'),
        ]);
    }

    /** Totals per currency, which are never added together: ['UGX' => 1200000.0, 'USD' => 300.0]. */
    private function money(Collection $rows, callable $amount): array
    {
        return $rows->groupBy('currency')->map(fn ($group) => (float) $group->sum($amount))->sortKeys()->all() ?: ['UGX' => 0.0];
    }
}
