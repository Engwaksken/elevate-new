{{-- The pages shown on screen, one at a time. Fetched again when a team is opened or closed. --}}
@foreach($pages as $page)
<div class="oc-page" data-oc-page="{{ $page['leader'] ?? '' }}" data-oc-scale="{{ round($page['scale'], 4) }}" style="--oc-high:{{ $page['height'] }}px" data-oc-label="{{ $page['team'] ?? 'Overview' }}" @if(! $loop->first) hidden @endif>
@include('staff.org-chart._sheet', ['number' => $loop->iteration, 'count' => count($pages), 'screen' => true])
</div>
@endforeach
