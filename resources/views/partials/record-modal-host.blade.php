{{--
    Opens one record over its list, without leaving the page.

    Put this once on the list page, and data-record-modal-link on each link that opens a record.
    The link's own address answers with the list and the record already open over it, so links in
    emails, a refresh and the Back button all work. Asked with ?modal=1 by this script, it answers
    with the dialog alone.

    Optional $view and $data: the dialog to show straight away. Optional $listUrl: the address to go
    back to when it closes. Optional $leave: the page behind is not a list, so closing goes to $listUrl.
--}}
<style>
[data-record-modal] .admin-panel{border:0;box-shadow:none;padding:0;margin:0 0 18px!important;background:transparent}
[data-record-modal] .admin-panel-head{padding-left:0;padding-right:0}
[data-record-modal] .admin-panel-head h2{font-size:1rem}
[data-record-modal] .auth-actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;margin-top:12px}
[data-record-modal] .eh-modal-dialog{outline:0}
/* Leaves the floating help and chat buttons free at both edges. */
@media(min-width:900px){[data-record-modal].is-wide .eh-modal-dialog.eh-modal-lg{width:min(1120px,calc(100vw - 168px))!important;max-width:1120px!important}}
[data-record-modal] .admin-table{min-width:0!important}
[data-record-modal] fieldset .modal-check{display:flex!important;margin:0 0 8px!important}
[data-record-modal] legend{margin-bottom:6px;font-size:.8rem;font-weight:700}
@media(max-width:640px){body:has([data-record-modal].is-open) .eh-assistive-trigger{visibility:hidden}}
.status-chip.approved{background:#ecfdf3;color:#067647}.status-chip.pending{background:#fffaeb;color:#b54708}.status-chip.rejected{background:#fef3f2;color:#b42318}
[data-record-modal][aria-busy=true] .eh-modal-dialog{opacity:.55;pointer-events:none}
</style>
<div data-record-modal-host data-list-url="{{ $listUrl ?? '' }}" @if($leave ?? false) data-leave @endif>@if($view ?? null)@include($view, $data)@endif</div>
<script>
(function () {
    var host = document.querySelector('[data-record-modal-host]');
    var listUrl = host.dataset.listUrl || location.href;
    var opener = null;
    var current = null;   // address of the dialog in the host
    var wasOpen = false;

    function dialog() { return host.querySelector('[data-record-modal]'); }
    function isOpen() { var d = dialog(); return !!d && d.classList.contains('is-open'); }
    function address(url) { if (window.history && history.replaceState) history.replaceState(history.state, '', url); }

    function show() {
        var modal = dialog();
        if (!modal) return;
        modal.classList.add('is-open');
        modal.setAttribute('aria-hidden', 'false');
        document.body.classList.add('modal-open');
        wasOpen = true;
        if (window.EhFormTabs) window.EhFormTabs.init();
        document.dispatchEvent(new CustomEvent('record-modal:open', { detail: modal }));
        // A link such as ...#discussion opens the tab that holds it.
        var target = location.hash.length > 1 && document.getElementById(decodeURIComponent(location.hash.slice(1)));
        if (target && modal.contains(target) && !target.matches('[role=tabpanel]')) {
            var panel = target.closest('[role=tabpanel]');
            var tab = panel && document.getElementById(panel.getAttribute('aria-labelledby'));
            if (tab) tab.click();
            modal.querySelector('.eh-modal-body').scrollTop = 0;
        }
        modal.querySelector('.eh-modal-dialog').focus({ preventScroll: true });
    }

    function load(href) {
        // A form that was closed by mistake comes back as it was left.
        if (href === current && dialog() && dialog().hasAttribute('data-record-modal-keep')) { address(href); show(); return; }
        if (dialog()) dialog().setAttribute('aria-busy', 'true');
        var url = new URL(href, location.href);
        url.hash = '';
        url.searchParams.set('modal', '1');
        fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' } })
            .then(function (response) {
                if (!response.ok || response.redirected) throw new Error('open the page itself');
                return response.text();
            })
            .then(function (html) {
                var fresh = new DOMParser().parseFromString(html, 'text/html').querySelector('[data-record-modal]');
                if (!fresh) throw new Error('open the page itself');
                host.replaceChildren(document.importNode(fresh, true));
                current = href;
                address(href);
                show();
            })
            .catch(function () { location.href = href; });
    }

    document.addEventListener('click', function (event) {
        var link = event.target.closest('a[data-record-modal-link]');
        if (link && event.button === 0 && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
            event.preventDefault();
            if (!host.contains(link)) opener = link;
            load(link.href);
            return;
        }
        var modal = dialog();
        if (modal && (event.target === modal || (modal.contains(event.target) && event.target.closest('[data-modal-close]')))) {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
            document.body.classList.remove('modal-open');
        }
    });

    // Closing (button, Escape or a click outside) puts the list's own address back.
    new MutationObserver(function () {
        if (!wasOpen || isOpen()) return;
        wasOpen = false;
        if (host.hasAttribute('data-leave')) { location.href = listUrl; return; }
        address(listUrl);
        var row = opener && opener.closest('.table-actions');
        var back = (row && row.querySelector('.row-menu-toggle')) || opener;
        if (back && back.isConnected) back.focus();
    }).observe(host, { subtree: true, childList: true, attributes: true, attributeFilter: ['class'] });

    document.addEventListener('DOMContentLoaded', function () {
        if (!dialog()) return;
        current = location.href.split('#')[0];
        show();
    });
})();
</script>
