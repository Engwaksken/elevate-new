{{-- One role workspace: priorities (most important first), key figures, needs-attention list, upcoming items and shortcuts. --}}
<div class="ws">
    @if(! empty($workspace['intro']) || ! empty($workspace['hub']))
        <div class="ws-head">
            <p>{{ empty($hideIntro) ? ($workspace['intro'] ?? '') : '' }}</p>
            @if(! empty($workspace['hub']))
                <a class="btn btn-primary btn-sm" href="{{ $workspace['hub']['url'] }}">{{ $workspace['hub']['label'] }} <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            @endif
        </div>
    @endif

    @if(! empty($workspace['priorities']))
        <h3 class="ws-label"><i class="fas fa-bolt" aria-hidden="true"></i> Your priorities</h3>
        <div class="admin-stats-grid ws-priorities">
            @foreach($workspace['priorities'] as $item)
                <x-stat-card :label="$item['label']" :value="$item['value']" :icon="$item['icon']" :href="$item['url']"
                    :tone="['danger' => 'danger', 'warning' => 'warning', 'success' => 'success'][$item['tone']] ?? null"
                    :hint="$item['value'] > 0 ? ($item['tone'] === 'danger' ? 'Act on this first' : ($item['tone'] === 'warning' ? 'Waiting on you' : null)) : 'All clear'" />
            @endforeach
        </div>
    @endif

    @if(! empty($workspace['stats']))
        <h3 class="ws-label"><i class="fas fa-chart-simple" aria-hidden="true"></i> Key figures</h3>
        <div class="admin-stats-grid compact">
            @foreach($workspace['stats'] as $stat)
                <x-stat-card :label="$stat['label']" :value="$stat['value']" :icon="$stat['icon']" :href="$stat['url']" />
            @endforeach
        </div>
    @endif

    <div class="ws-grid">
        <section class="ws-card">
            <h3><i class="fas fa-bell" aria-hidden="true"></i> Also needs attention</h3>
            @forelse($workspace['attention'] ?? [] as $item)
                <a class="ws-row ws-tone-{{ $item['tone'] }}" @if($item['url']) href="{{ $item['url'] }}" @endif>
                    <i class="fas {{ $item['icon'] }}" aria-hidden="true"></i>
                    <span>{{ $item['label'] }}</span>
                    <strong>{{ number_format($item['value']) }}</strong>
                </a>
            @empty
                <div class="ws-empty"><i class="fas fa-circle-check" aria-hidden="true"></i> Nothing else is waiting on you.</div>
            @endforelse
        </section>

        @if(! empty($workspace['upcoming']))
            <section class="ws-card">
                <h3><i class="fas fa-calendar-days" aria-hidden="true"></i> {{ $workspace['upcoming']['title'] }}</h3>
                @forelse($workspace['upcoming']['rows'] as [$primary, $secondary, $when])
                    <div class="ws-row ws-row--plain">
                        <span><strong>{{ $primary }}</strong><small>{{ $secondary }}</small></span>
                        <em>{{ $when }}</em>
                    </div>
                @empty
                    <div class="ws-empty">Nothing scheduled.</div>
                @endforelse
                @if(! empty($workspace['upcoming']['url']))
                    <a class="ws-more" href="{{ $workspace['upcoming']['url'] }}">View all</a>
                @endif
            </section>
        @endif

        @if(! empty($workspace['links']))
            <section class="ws-card">
                <h3><i class="fas fa-bolt" aria-hidden="true"></i> Shortcuts</h3>
                <div class="executive-links">
                    @foreach($workspace['links'] as $link)
                        <a href="{{ $link['url'] }}"><i class="fas {{ $link['icon'] }}" aria-hidden="true"></i><span>{{ $link['label'] }}</span><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
</div>
