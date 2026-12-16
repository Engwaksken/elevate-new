{{-- Refusals such as abort(422, 'This exit is already complete.'): show the reason. --}}
@include('errors.friendly', ['title' => 'This cannot be done right now', 'message' => (isset($exception) ? trim($exception->getMessage()) : '') ?: 'Something about this record does not allow it at the moment. Go back, refresh the page and check it.', 'icon' => 'fa-circle-info'])
