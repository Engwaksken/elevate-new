{{--
    "Back" on every page: returns to the previous page in this site, or to the
    person's home page when they arrived from elsewhere (a link, bookmark or email).
    Hidden on home pages and sign-in pages. A page can opt out with @section('no_back', '1').
--}}
@php
    $pageBackHidden = View::hasSection('no_back') || request()->routeIs(
        'home', 'dashboard', 'admin.dashboard', 'participant.dashboard', 'instructor.dashboard', 'mentor.dashboard', 'employer.dashboard',
        'login', 'register', 'admin.login', 'partners.*', 'public.partners.*', 'password.*', 'verification.*'
    );
    $pageBackHome = $pageBackHome ?? (auth()->check()
        ? (auth()->user()->isStaff() && Route::has('admin.dashboard') ? route('admin.dashboard') : (Route::has('dashboard') ? route('dashboard') : url('/')))
        : url('/'));
@endphp
@unless($pageBackHidden)
<div class="eh-page-back">
    <a href="{{ $pageBackHome }}" data-page-back><span aria-hidden="true">&larr;</span> Back</a>
</div>
@once
<style>
.eh-page-back{margin:0 0 10px}
.eh-page-back a{display:inline-flex;align-items:center;gap:7px;padding:5px 12px;border:1px solid #e4e7ec;border-radius:999px;background:#fff;color:#344054;font-size:.85rem;font-weight:600;text-decoration:none;line-height:1.4}
.eh-page-back a:hover,.eh-page-back a:focus-visible{border-color:#800000;color:#800000}
@media print{.eh-page-back{display:none}}
</style>
<script>
document.addEventListener('click', (event) => {
    const link = event.target.closest('[data-page-back]');
    if (!link || event.metaKey || event.ctrlKey || event.shiftKey) return;
    // Go back only when the previous page was on this site; otherwise use the home link.
    let sameSite = false;
    try { sameSite = document.referrer && new URL(document.referrer).origin === window.location.origin && document.referrer !== window.location.href; } catch (e) {}
    if (sameSite && window.history.length > 1) { event.preventDefault(); window.history.back(); }
});
</script>
@endonce
@endunless
