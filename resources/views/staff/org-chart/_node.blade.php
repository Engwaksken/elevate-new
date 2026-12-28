{{-- A person and everyone under them. Teams with no further levels are stacked to keep the chart narrow. --}}
@php($stacked = $person['children'] && collect($person['children'])->every(fn ($child) => ! $child['children']))
<li>
    @include('staff.org-chart._card')
    @if($person['children'])
        <ul class="{{ $stacked ? 'oc-stack' : '' }}">
            @foreach($person['children'] as $child)
                @include('staff.org-chart._node', ['person' => $child])
            @endforeach
        </ul>
    @endif
</li>
