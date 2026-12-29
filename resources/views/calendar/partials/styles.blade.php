{{-- Month grid and view tabs, shared by the general calendar and the leave calendar. --}}
<style>
    .schedule-grid{display:grid;grid-template-columns:repeat(7,minmax(120px,1fr));min-width:850px;border:1px solid #ddd}
    .schedule-day{padding:10px;min-height:140px;border:1px solid #eee;background:#fff}
    .schedule-day.outside{background:#f6f6f6}
    .schedule-item{display:block;padding:6px;margin:6px 0;border-left:3px solid #800000;background:#fff4e3;font-size:.85rem;overflow-wrap:anywhere}
    .schedule-item.cancelled{opacity:.65;border-left-color:#777}
    .schedule-scroll{overflow:auto}
    .schedule-weekday{padding:10px;text-align:center;font-weight:700}
    .schedule-toolbar{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
    .calendar-view-tabs{display:flex;gap:8px;margin:18px 0 12px;border-bottom:1px solid #ddd}
    .calendar-view-tab{padding:10px 14px;border:0;border-bottom:3px solid transparent;background:transparent;color:#555;font:inherit;font-weight:700;cursor:pointer}
    .calendar-view-tab[aria-selected="true"]{border-bottom-color:#800000;color:#800000}
    .calendar-view-tab:focus-visible{outline:2px solid #800000;outline-offset:2px}
    [data-calendar-panel][hidden]{display:none!important}
</style>
