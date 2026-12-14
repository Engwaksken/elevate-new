{{-- Nested results (impact → outcome → output → activity) with their indicators. Expects $nodes. --}}
<ul class="meal-tree">
    @foreach($nodes as $node)
        <li>
            <div class="meal-node">
                <span class="meal-level {{ $node['level'] }}">{{ ucfirst((string) $node['level']) }}</span>
                <h4>{{ $node['title'] }}</h4>
                @if($node['description'])<p class="meal-muted" style="margin:0 0 4px">{{ $node['description'] }}</p>@endif
                @forelse($node['indicators'] as $i)
                    @include('admin.me.partials.indicator-row', ['i' => $i])
                @empty
                    <small class="meal-muted">No indicators linked to this result.</small>
                @endforelse
            </div>
            @if($node['children'])
                @include('admin.me.partials.result-tree', ['nodes' => $node['children']])
            @endif
        </li>
    @endforeach
</ul>
