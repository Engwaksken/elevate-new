{{-- Any other request error without its own page. --}}
@include('errors.friendly', ['title' => 'We could not complete that request', 'message' => 'Go back, refresh the page and try again. If it continues, contact support.', 'icon' => 'fa-circle-info'])
