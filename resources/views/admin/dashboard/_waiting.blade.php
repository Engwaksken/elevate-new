{{-- "Waiting for your response" on the staff dashboard (data from StaffWorkspaceService::myWork). Collapsed until opened. --}}
@php
    // Items marked as a warning need this person to act; the rest wait on someone else.
    [$toAnswer, $withOthers] = collect($myWork)->partition(fn ($item) => in_array($item['tone'], ['warning', 'danger'], true));
    $answerCount = $toAnswer->sum('value');
@endphp
<details class="admin-panel dash-fold" id="waiting-for-you">
    <summary>
        <span>
            <strong class="dash-fold__title"><i class="fas fa-reply" aria-hidden="true"></i> Waiting for your response</strong>
            <span class="tt-counts">
                <span class="tt-chip {{ $answerCount ? 'tt-chip--warning' : 'tt-chip--success' }}">{{ $answerCount ? number_format($answerCount).' to respond to' : 'All clear' }}</span>
            </span>
        </span>
        <i class="fas fa-chevron-down dash-fold__arrow" aria-hidden="true"></i>
    </summary>
    <div class="dash-fold__body">
        @forelse($toAnswer as $item)
            <a class="ws-row ws-tone-{{ $item['tone'] }}" @if($item['url']) href="{{ $item['url'] }}" @endif>
                <i class="fas {{ $item['icon'] }}" aria-hidden="true"></i>
                <span>{{ $item['label'] }}</span>
                <strong>{{ number_format($item['value']) }}</strong>
            </a>
        @empty
            <div class="ws-empty"><i class="fas fa-circle-check" aria-hidden="true"></i> Nothing is waiting for your response.</div>
        @endforelse
        @if($withOthers->isNotEmpty())
            <h3 class="tt-group">With others</h3>
            @foreach($withOthers as $item)
                <a class="ws-row" @if($item['url']) href="{{ $item['url'] }}" @endif>
                    <i class="fas {{ $item['icon'] }}" aria-hidden="true"></i>
                    <span>{{ $item['label'] }}</span>
                    <strong>{{ number_format($item['value']) }}</strong>
                </a>
            @endforeach
        @endif
    </div>
</details>
