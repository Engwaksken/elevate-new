<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>@yield('title', 'ElevateHer360 Administration')</title>
    <meta name="robots" content="noindex, nofollow">

    <script>window.EH_ATTACH = @json(\App\Support\FilePickers::browserConfig(auth()->user()));</script>
    @include('partials.notification-feed-meta')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('head')
@include('partials.dynamic-branding')
<meta name="theme-color" content="#800000">
<link rel="manifest" href="{{ route('manifest') }}">
</head>
<body class="admin-app-body eh-admin-canonical-layout">

    @include('partials.admin-sidebar')

    <div class="eh-admin-shell" data-eh-admin-shell>
        <div class="admin-overlay" data-admin-overlay></div>

        @include('partials.admin-topbar')

        <header class="admin-mobile-header">
            <button type="button"
                    data-admin-sidebar-toggle
                    aria-label="Open navigation">
                <i class="fas fa-bars"></i>
            </button>

            <a href="{{ route('admin.dashboard') }}">
                <span>E360</span>
                <strong>Administration</strong>
            </a>

            <i class="fas fa-user-shield"></i>
        </header>

        <main class="eh-admin-content" data-eh-admin-content>
            @include('partials.page-back')
            @if(session('success'))
                <div class="flash-message form-alert form-alert-success" data-auto-dismiss>
                    {{ session('success') }}
                </div>
            @endif

            @if(session('warning'))
                <div class="flash-message form-alert form-alert-warning" role="status">
                    {{ session('warning') }}
                </div>
            @endif

            @if(session('error'))
                <div class="flash-message form-alert form-alert-error" data-auto-dismiss>
                    {{ session('error') }}
                </div>
            @endif

            @if($errors->any())
                <div class="flash-message form-alert form-alert-error" data-auto-dismiss>
                    {{ $errors->first() }}
                </div>
            @endif

            @yield('content')
        </main>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const body = document.body;

            document.querySelectorAll('[data-admin-sidebar-group-toggle]').forEach((button) => {
                button.addEventListener('click', () => {
                    const expanded = button.getAttribute('aria-expanded') === 'true';
                    const panel = document.getElementById(button.getAttribute('aria-controls'));
                    button.setAttribute('aria-expanded', String(!expanded));
                    if (panel) panel.hidden = expanded;
                });
            });

            document.querySelectorAll('[data-admin-sidebar-toggle]').forEach((button) => {
                button.addEventListener('click', () => {
                    body.classList.toggle('admin-sidebar-open');
                });
            });

            const collapseButton = document.querySelector('[data-admin-sidebar-collapse]');
            const applySidebarMode = () => {
                let compact = false;
                try { compact = localStorage.getItem('eh-admin-sidebar-collapsed') === 'true'; } catch (error) { /* Storage can be disabled by the browser. */ }
                body.classList.toggle('admin-sidebar-collapsed', compact);
                if (collapseButton) {
                    collapseButton.setAttribute('aria-pressed', String(compact));
                    collapseButton.setAttribute('aria-label', compact ? 'Expand sidebar' : 'Collapse sidebar');
                    collapseButton.title = compact ? 'Expand sidebar' : 'Collapse sidebar';
                    collapseButton.innerHTML = compact
                        ? '<i class="fas fa-angles-right" aria-hidden="true"></i>'
                        : '<i class="fas fa-angles-left" aria-hidden="true"></i>';
                }
            };
            applySidebarMode();
            collapseButton?.addEventListener('click', () => {
                const compact = body.classList.toggle('admin-sidebar-collapsed');
                if (compact) body.classList.remove('admin-sidebar-open');
                try { localStorage.setItem('eh-admin-sidebar-collapsed', String(compact)); } catch (error) { /* Keep this page's state if storage is unavailable. */ }
                applySidebarMode();
            });
            window.addEventListener('resize', applySidebarMode);

            document.querySelector('[data-admin-overlay]')?.addEventListener('click', () => {
                body.classList.remove('admin-sidebar-open');
            });

            document.querySelectorAll('[data-auto-dismiss]').forEach((message) => {
                setTimeout(() => {
                    message.classList.add('is-fading');
                    setTimeout(() => message.remove(), 450);
                }, 5000);
            });
        });
    </script>

    @include('partials.global-assistive-tools')
    @include('partials.file-preview-modal')
    @include('partials.form-tabs-assets')
    @stack('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const seen = new Set();

    document.querySelectorAll(
        '.flash-message, .form-alert, .alert-success, .alert-error, .alert-danger, .alert-warning, .alert-info, .success-box, .error-box, .warning-box, .info-box, [data-flash-type]'
    ).forEach((message) => {
        const text = (message.textContent || '')
            .replace(/\s+/g, ' ')
            .trim()
            .toLowerCase();

        if (!text) return;

        if (seen.has(text)) {
            message.classList.add('eh-duplicate-flash');
            message.remove();
            return;
        }

        seen.add(text);
    });
});
</script>
@include('partials.pwa-install')
<script src="{{ asset('pwa.js') }}" defer></script>
</body>
</html>

