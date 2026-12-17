@foreach($kinds as $k)
<button type="button" class="btn {{ $loop->first ? 'btn-primary' : 'btn-outline' }}" data-modal-open="new-{{ $k }}"><i class="fas fa-plus" aria-hidden="true"></i> {{ ['admin' => 'New request', 'obligation' => 'Obligation', 'action' => 'Action', 'it' => 'IT check'][$k] }}</button>
@endforeach
