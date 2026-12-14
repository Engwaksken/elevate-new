{{-- Tells resources/js/notification-popups.js where to check for new notifications. --}}
@auth
@if(\Illuminate\Support\Facades\Route::has('notifications.feed') && auth()->user()->hasVerifiedEmail())
<meta name="eh-notification-feed" content="{{ route('notifications.feed') }}" data-csrf="{{ csrf_token() }}" data-all="{{ route('notifications.index') }}">
@endif
@endauth
