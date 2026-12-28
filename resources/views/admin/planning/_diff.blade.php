{{-- Old and new values of a change. Expects $change. --}}
@if($rows = $change->rows())
<ul class="pl-diff">
    @foreach($rows as $row)<li><strong>{{ $row['label'] }}:</strong> @if($change->action !== 'add')<del>{{ $row['old'] }}</del> <span class="sr-only">changes to</span> <i class="fas fa-arrow-right" aria-hidden="true"></i> @endif<ins>{{ $row['new'] }}</ins></li>@endforeach
</ul>
@endif
