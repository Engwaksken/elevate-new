{{-- Page numbers for admin lists: $paginator->links('partials.admin-pager') --}}
@if($paginator->hasPages())
<nav class="admin-pager" role="navigation" aria-label="Pages">
    <span class="admin-pager-info">Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ number_format($paginator->total()) }}</span>
    <span class="admin-pager-links">
        @if($paginator->onFirstPage())<span class="admin-pager-link" aria-disabled="true">Previous</span>@else<a class="admin-pager-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>@endif
        @foreach($elements as $element)
            @if(is_string($element))<span class="admin-pager-gap">{{ $element }}</span>@endif
            @if(is_array($element))
                @foreach($element as $page => $url)
                    @if($page === $paginator->currentPage())<span class="admin-pager-link" aria-current="page">{{ $page }}</span>@else<a class="admin-pager-link" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>@endif
                @endforeach
            @endif
        @endforeach
        @if($paginator->hasMorePages())<a class="admin-pager-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>@else<span class="admin-pager-link" aria-disabled="true">Next</span>@endif
    </span>
</nav>
@endif
