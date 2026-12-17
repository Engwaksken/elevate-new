@php $colours = ['high' => 'background:#fee4e2;color:#b42318', 'medium' => 'background:#fef0c7;color:#93370d', 'low' => 'background:#dcfae6;color:#05603a']; @endphp
<span class="status-chip" style="{{ $colours[$level] }}">{{ ucfirst($level) }}@isset($score) {{ $score }}@endisset</span>
