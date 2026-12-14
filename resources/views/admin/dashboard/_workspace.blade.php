{{-- One role workspace: headline figures, needs-attention list, upcoming items and shortcuts. --}}
<div class="ws">
    @if(! empty($workspace['intro']) || ! empty($workspace['hub']))
        <div class="ws-head">
            <p>{{ empty($hideIntro) ? ($workspace['intro'] ?? '') : '' }}</p>
            @if(! empty($workspace['hub']))
                <a class="btn btn-primary btn-sm" href="{{ $workspace['hub']['url'] }}">{{ $workspace['hub']['label'] }} <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
            @endif
        </div>
    @endif

    <div class="admin-stats-grid compact">
        @foreach($workspace['stats'] ?? [] as $stat)
            <a class="admin-stat ws-stat" @if($stat['url']) href="{{ $stat['url'] }}" @endif>
                <span class="admin-stat-icon"><i class="fas {{ $stat['icon'] }}" aria-hidden="true"></i></span>
                <div><small>{{ $stat['label'] }}</small><strong>{{ number_format($stat['value']) }}</strong></div>
            </a>
        @endforeach
    </div>

    <div class="ws-grid">
        <section class="ws-card">
            <h3><i class="fas fa-bell" aria-hidden="true"></i> Needs attention</h3>
            @forelse($workspace['attention'] ?? [] as $item)
                <a class="ws-row ws-tone-{{ $item['tone'] }}" @if($item['url']) href="{{ $item['url'] }}" @endif>
                    <i class="fas {{ $item['icon'] }}" aria-hidden="true"></i>
                    <span>{{ $item['label'] }}</span>
                    <strong>{{ number_format($item['value']) }}</strong>
                </a>
            @empty
                <div class="ws-empty"><i class="fas fa-circle-check" aria-hidden="true"></i> All caught up. Nothing needs your attention.</div>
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
