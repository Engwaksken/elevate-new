{{-- The look of one org chart page, on paper and on screen. --}}
.sheet { position: relative; width: {{ \App\Services\HR\OrgChartSheet::WIDTH }}px; height: {{ \App\Services\HR\OrgChartSheet::HEIGHT - 2 }}px; overflow: hidden; background: #fff; color: #172033; font-family: "DejaVu Sans", Arial, sans-serif; text-align: left; }
.sheet div { position: absolute; box-sizing: border-box; }
.sheet .sh-heading { left: 32px; top: 24px; font-size: 18px; line-height: 24px; font-weight: bold; color: #800000; }
.sheet .sh-meta { right: 32px; top: 28px; width: 400px; text-align: right; font-size: 10px; line-height: 16px; color: #475467; }
.sheet .sh-line { background: #98a2b3; }
.sheet .sh-card { border: 1px solid #98a2b3; border-top: 2px solid #800000; background: #fff; }
.sheet .sh-card.executive { background: #fdf5f5; border-color: #800000; }
.sheet .sh-text { text-align: center; white-space: nowrap; }
.sheet .sh-name { font-weight: bold; }
.sheet .sh-title { color: #344054; }
.sheet .sh-department { color: #667085; }
