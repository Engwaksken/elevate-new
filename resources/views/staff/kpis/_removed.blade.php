{{-- KPIs taken out after approval. Expects $removedKpis. --}}
@if($removedKpis->isNotEmpty())
<details class="admin-panel" style="margin-top:18px"><summary><strong>Removed KPIs ({{ $removedKpis->count() }})</strong></summary>
<ul class="pl-diff">@foreach($removedKpis as $kpi)<li>{{ $kpi->kra }}: {{ $kpi->title }} · {{ (float) $kpi->weight }}% · removed {{ $kpi->deleted_at->format('d M Y') }}</li>@endforeach</ul></details>
@endif
