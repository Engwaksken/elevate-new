{{--
    The three-dots menu for a page's export and import actions.
    Import buttons and other exports go inside: <x-export-buttons><button ...>Bulk upload</button></x-export-buttons>
    A page with only its own links passes :formats="[]".
--}}
@props([
    // Optional base URL to export from; defaults to the current page so filters/search carry over.
    'url' => null,
    // Extra query parameters to merge (e.g. ['tab' => 'participants']).
    'params' => [],
    // Which formats to offer.
    'formats' => ['csv', 'pdf'],
    // Offer the "Columns" list. PDF-only buttons print a finished document, so they have none.
    'columns' => null,
])
@php
    $exportBase = $url ?? request()->url();
    $exportQuery = array_merge(
        $url ? [] : \Illuminate\Support\Arr::except(request()->query(), ['page', 'export', 'export_columns']),
        $params,
    );
    $exportHref = function (string $format) use ($exportBase, $exportQuery) {
        $query = http_build_query(array_merge($exportQuery, ['export' => $format]));
        return $exportBase.(str_contains($exportBase, '?') ? '&' : '?').$query;
    };
    $menuId = 'tools-menu-'.\Illuminate\Support\Str::random(8);
    $menuTitle = match (true) {
        $formats === [] => 'More actions',
        trim((string) $slot) !== '' => 'Export and more',
        default => 'Export',
    };
@endphp
<div {{ $attributes->merge(['class' => 'eh-export-buttons']) }} data-export-group>
    <button type="button" class="row-menu-toggle tools-menu-toggle" popovertarget="{{ $menuId }}" aria-haspopup="true" aria-expanded="false" aria-controls="{{ $menuId }}" title="{{ $menuTitle }}" aria-label="{{ $menuTitle }}"><i class="fas fa-ellipsis-vertical" aria-hidden="true"></i></button>
    <div class="row-menu tools-menu" id="{{ $menuId }}" popover="auto" data-tools-menu>
        @if(in_array('csv', $formats, true))
            <a href="{{ $exportHref('csv') }}" data-export-link rel="nofollow" title="Download the current view as CSV"><i class="fas fa-file-csv" aria-hidden="true"></i> Export CSV</a>
        @endif
        @if(in_array('pdf', $formats, true))
            <a href="{{ $exportHref('pdf') }}" data-export-link rel="nofollow" title="Download the current view as PDF"><i class="fas fa-file-pdf" aria-hidden="true"></i> Export PDF</a>
        @endif
        @if($columns ?? in_array('csv', $formats, true))
            <x-export-columns :url="$exportHref('csv')" button="" />
        @endif
        {{ $slot }}
    </div>
</div>
