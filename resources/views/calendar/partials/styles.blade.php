{{-- Month grid and view tabs, shared by the general calendar and the leave calendar. --}}
<style>
    .schedule-grid{display:grid;grid-template-columns:repeat(7,minmax(120px,1fr));min-width:850px;border:1px solid #ddd}
    .schedule-day{padding:10px;min-height:140px;border:1px solid #eee;background:#fff}
    .schedule-day.outside{background:#f6f6f6}
    .schedule-item{display:block;padding:6px;margin:6px 0;border-left:3px solid #800000;background:#fff4e3;font-size:.85rem;overflow-wrap:anywhere}
    .schedule-item.cancelled{opacity:.65;border-left-color:#777}
    .schedule-scroll{overflow:auto}
    .schedule-weekday{padding:10px;text-align:center;font-weight:700}
    /* One row on every screen: previous, month, filters, next. */
    .schedule-toolbar{display:flex;flex-wrap:nowrap;gap:8px;align-items:center;margin:0}
    .schedule-toolbar>*{flex:0 0 auto;margin:0}
    .schedule-toolbar .cal-step{display:inline-grid;place-items:center;width:38px;height:38px;border:1px solid #d0d5dd;border-radius:8px;background:#fff;color:#800000;text-decoration:none}
    .schedule-toolbar .cal-step:is(:hover,:focus-visible){background:#f9f1f1}
    .schedule-toolbar :is(input[type=month],select){flex:0 1 220px;width:auto!important;min-width:0!important;max-width:100%;height:38px;min-height:38px!important;margin:0}
    @media(max-width:640px){.schedule-toolbar{gap:6px}.schedule-toolbar :is(input[type=month],select){flex:1 1 0;padding-inline:8px;font-size:.85rem}.schedule-toolbar .cal-step{width:34px}
        /* The whole field opens the month picker, so its small icon can give the text its room. */
        .schedule-toolbar input[type=month]{position:relative}
        .schedule-toolbar input[type=month]::-webkit-calendar-picker-indicator{position:absolute;inset:0;width:100%;height:100%;margin:0;opacity:0}}
    .admin-panel:has(>.schedule-toolbar){margin-bottom:12px}
    .calendar-view-tabs{display:flex;gap:8px;margin:18px 0 12px;border-bottom:1px solid #ddd}
    .calendar-view-tab{padding:10px 14px;border:0;border-bottom:3px solid transparent;background:transparent;color:#555;font:inherit;font-weight:700;cursor:pointer}
    .calendar-view-tab[aria-selected="true"]{border-bottom-color:#800000;color:#800000}
    .calendar-view-tab:focus-visible{outline:2px solid #800000;outline-offset:2px}
    [data-calendar-panel][hidden]{display:none!important}
</style>
