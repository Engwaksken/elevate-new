{{-- Page numbers under every list: the default for $paginator->links(), set in AppServiceProvider. --}}
@if($paginator->hasPages())
<nav class="admin-pager" role="navigation" aria-label="Pages">
    <p class="admin-pager-info">Showing {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} of {{ number_format($paginator->total()) }}</p>
    <div class="admin-pager-links">
        @if($paginator->onFirstPage())<span class="admin-pager-link" aria-disabled="true">Previous</span>@else<a class="admin-pager-link" href="{{ $paginator->previousPageUrl() }}" rel="prev">Previous</a>@endif
        @foreach($elements as $element)
            @if(is_string($element))<span class="admin-pager-gap">{{ $element }}</span>@endif
            @if(is_array($element))
                @foreach($element as $page => $url)
                    @if($page === $paginator->currentPage())<span class="admin-pager-link" aria-current="page">{{ $page }}</span>@else<a class="admin-pager-link {{ abs($page - $paginator->currentPage()) > 1 && ! in_array($page, [1, $paginator->lastPage()], true) ? 'is-far' : '' }}" href="{{ $url }}" aria-label="Page {{ $page }}">{{ $page }}</a>@endif
                @endforeach
            @endif
        @endforeach
        @if($paginator->hasMorePages())<a class="admin-pager-link" href="{{ $paginator->nextPageUrl() }}" rel="next">Next</a>@else<span class="admin-pager-link" aria-disabled="true">Next</span>@endif
    </div>
</nav>
@endif
