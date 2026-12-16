<style>
.es-panel{margin-top:12px}
.es-tabs{display:flex;gap:4px;flex-wrap:wrap;border-bottom:1px solid #e4e7ec;margin-bottom:12px}
.es-tab{padding:8px 14px;border-bottom:2px solid transparent;color:#475467;font-weight:700;font-size:.88rem;text-decoration:none}
.es-tab.active{border-bottom-color:#800000;color:#800000}
.es-tab:focus-visible{outline:2px solid #800000;outline-offset:2px}
.es-count{display:inline-grid;place-items:center;min-width:20px;height:20px;padding:0 6px;margin-left:4px;border-radius:999px;background:#800000;color:#fff;font-size:.7rem}
.es-list{display:grid;gap:10px;margin-top:12px}
.es-item{display:flex;align-items:center;gap:12px;padding:12px 14px;border:1px solid #e4e7ec;border-left:3px solid #2e90fa;border-radius:10px;background:#fff;color:inherit;text-decoration:none;min-width:0}
.es-item:hover{background:#fcfcfd}
.es-item:focus-visible{outline:2px solid #800000;outline-offset:2px}
.es-item.es-completed{border-left-color:#12b76a}
.es-item.es-declined,.es-item.es-cancelled{border-left-color:#98a2b3}
.es-item.es-my-turn{border-left-color:#800000;background:#fff8f6}
.es-item-icon{width:38px;height:38px;flex-shrink:0;display:grid;place-items:center;border-radius:10px;background:rgba(128,0,0,.08);color:#800000}
.es-item-copy{flex:1;min-width:0;display:flex;flex-direction:column;gap:3px}
.es-item-copy strong{color:#172033;overflow-wrap:anywhere}
.es-item-copy small,.es-item-meta small{color:#667085;font-size:.75rem}
.es-progress{display:block;height:4px;max-width:220px;border-radius:999px;background:#eaecf0;overflow:hidden}
.es-progress span{display:block;height:100%;background:#12b76a}
.es-item-meta{display:flex;flex-direction:column;align-items:flex-end;gap:4px;text-align:right}
.status-chip{display:inline-flex;align-items:center;padding:3px 10px;border-radius:999px;background:#f2f4f7;color:#475467;font-size:.72rem;font-weight:800;white-space:nowrap}
.status-chip.in_progress{background:#eff8ff;color:#175cd3}
.status-chip.completed{background:#ecfdf3;color:#067647}
.status-chip.declined{background:#fef3f2;color:#b42318}
.status-chip.cancelled{background:#f2f4f7;color:#475467}
.status-chip.es-chip-action{background:#800000;color:#fff}
.status-chip.es-chip-overdue{background:#fffaeb;color:#b54708}
.es-hint{display:block;color:#667085;font-size:.78rem;margin:4px 0}
.es-check{display:flex;gap:10px;align-items:flex-start;cursor:pointer;font-weight:400}
.es-check input{margin-top:3px}
.es-check small{display:block;color:#667085}
.es-people{border:1px solid #e4e7ec;border-radius:10px;padding:10px 12px}
.es-people legend{font-weight:700;padding:0 4px}
.es-people-list{list-style:none;margin:8px 0;padding:0;display:grid;gap:6px;counter-reset:esstep}
.es-person{display:flex;gap:6px;align-items:center;counter-increment:esstep}
.es-person select{flex:1;min-width:0}
.es-step::before{content:counter(esstep);display:inline-grid;place-items:center;width:24px;height:24px;border-radius:999px;background:#f2f4f7;color:#344054;font-size:.75rem;font-weight:800}
.es-modal-dialog{max-width:680px}
.es-back{display:inline-flex;gap:6px;align-items:center;font-size:.82rem;color:#667085;text-decoration:none;margin-bottom:4px}
.es-turn{display:flex;gap:12px;align-items:flex-start;padding:12px 16px;margin:12px 0;border-radius:10px;background:#fff8f6;border:1px solid #f4c7c0;color:#5c1414}
.es-turn>i{font-size:1.2rem;margin-top:2px;color:#800000}
.es-turn div{display:flex;flex-direction:column;gap:3px}
.es-turn-message{font-style:italic;color:#344054}
.es-turn-done{background:#ecfdf3;border-color:#abefc6;color:#054f31}
.es-turn-done>i{color:#067647}
.es-layout{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:16px;align-items:start;margin-top:12px}
.es-layout>*{min-width:0}
.es-side{display:grid;gap:16px}
.es-side .admin-panel,.es-doc{margin:0}
.es-side h2{margin:0 0 10px;font-size:1rem;color:#172033}
.es-side h2 small{font-weight:600;color:#667085;font-size:.78rem;margin-left:6px}
.es-doc{padding:0;overflow:hidden}
.es-doc-bar{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;padding:10px 14px;border-bottom:1px solid #e4e7ec;font-size:.82rem;color:#475467}
.es-zoom{display:inline-flex;align-items:center;gap:6px}
.es-zoom span{min-width:46px;text-align:center;font-weight:700}
.es-pages{background:#e9ebef;padding:16px;max-height:80vh;overflow:auto;display:flex;flex-direction:column;align-items:center;gap:16px}
.es-pages.es-placing .es-page{cursor:crosshair}
.es-page{position:relative;background:#fff;box-shadow:0 1px 4px rgba(16,24,40,.15);flex-shrink:0}
.es-page canvas{display:block}
.es-page-label{position:absolute;top:-14px;right:0;font-size:.68rem;color:#667085}
.es-loading{color:#475467;padding:40px 0}
.es-stamp{position:absolute;border:2px dashed #800000;background:rgba(255,255,255,.35);cursor:move;touch-action:none}
.es-stamp img{width:100%;height:calc(100% - 22px);object-fit:contain;pointer-events:none;display:block}
.es-stamp-caption{position:absolute;left:0;right:0;bottom:0;display:flex;flex-direction:column;font-size:8px;line-height:11px;color:#1d2939;pointer-events:none}
.es-stamp-caption span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.es-stamp-remove{position:absolute;top:-12px;right:-12px;width:24px;height:24px;border-radius:999px;border:0;background:#b42318;color:#fff;font-size:.7rem;cursor:pointer}
.es-stamp-resize{position:absolute;right:-8px;bottom:-8px;width:16px;height:16px;border-radius:4px;background:#800000;cursor:nwse-resize;touch-action:none}
.es-stamp.es-stamp-fixed{cursor:default;touch-action:auto}
.es-stamp.es-stamp-empty{background:rgba(255,236,179,.75);cursor:pointer;display:grid;place-items:center}
.es-stamp.es-stamp-empty>*{display:none}
.es-stamp.es-stamp-empty::before{content:'Sign here';font-size:.8rem;font-weight:800;color:#800000}
.es-field{--es-colour:#667085;position:absolute;border:2px dashed var(--es-colour);background:rgba(255,255,255,.72);display:grid;place-items:center;pointer-events:none}
.es-field-label{display:flex;flex-direction:column;align-items:center;max-width:100%;max-height:100%;overflow:hidden;padding:0 4px;font-size:.68rem;line-height:1.25;color:var(--es-colour);text-align:center;box-sizing:border-box}
.es-field-label>*{max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.es-field-edit{pointer-events:auto;cursor:move;touch-action:none;border-style:solid}
.es-field-edit:focus-visible{outline:2px solid var(--es-colour);outline-offset:2px}
.es-field-edit .es-stamp-resize{background:var(--es-colour)}
.es-create-error{margin:0 0 12px;padding:10px 12px;border:1px solid #fda29b;border-radius:8px;background:#fef3f2;color:#b42318;font-size:.85rem}
.eh-modal-dialog.es-modal-dialog.es-placing-step{width:min(1180px,calc(100vw - 32px))!important;max-width:1180px!important}
.es-modal-dialog>form{display:flex;flex-direction:column;min-height:0;flex:1 1 auto}
.es-modal-dialog [data-esign-step][hidden],.es-modal-dialog [data-esign-footer][hidden]{display:none!important}
.es-place{display:grid;grid-template-columns:260px minmax(0,1fr);gap:16px}
.es-placing-step .eh-modal-header p{display:none}
.es-place-side h3{margin:0 0 4px;font-size:.95rem;color:#172033}
.es-place-people{display:grid;gap:6px;margin:10px 0}
.es-place-person{display:flex;flex-direction:column;gap:2px;padding:8px 10px;border:1px solid #d0d5dd;border-left:5px solid var(--es-colour);border-radius:8px;background:#fff;text-align:left;font:inherit;font-size:.82rem;cursor:pointer;min-width:0}
.es-place-person strong{overflow-wrap:anywhere;color:#172033}
.es-place-person small{color:#667085;font-size:.72rem}
.es-place-person[aria-pressed="true"]{border-color:var(--es-colour);box-shadow:0 0 0 1px var(--es-colour);background:#fcfcfd}
.es-place-person:focus-visible{outline:2px solid var(--es-colour);outline-offset:2px}
.es-place-status{margin:0;font-size:.8rem;font-weight:600;color:#344054}
.es-pages.es-place-pages{height:calc(100vh - 285px);min-height:300px;max-height:none;padding-top:22px;border-radius:8px;box-sizing:border-box}
.es-page.es-page-fluid{width:100%;max-width:820px}
.es-page-fluid canvas{width:100%;height:100%}
@media(max-width:800px){.es-place{grid-template-columns:minmax(0,1fr);gap:8px}.es-place-people{display:flex;overflow-x:auto;padding:2px 2px 6px;margin:6px 0}.es-place-person{flex:0 0 auto;max-width:210px}.es-pages.es-place-pages{height:46vh;padding:20px 8px 8px}}
.es-pad-tabs{display:flex;gap:4px;margin-bottom:8px}
.es-pad-tab{flex:1;padding:6px;border:1px solid #d0d5dd;border-radius:8px;background:#fff;font-weight:700;font-size:.8rem;cursor:pointer}
.es-pad-tab.active{background:#800000;border-color:#800000;color:#fff}
.es-pad-canvas{width:100%;height:auto;aspect-ratio:3/1;border:1px dashed #98a2b3;border-radius:8px;background:#fff;touch-action:none;display:block;margin-bottom:6px}
.es-pad-panel input{width:100%;margin-bottom:6px}
.es-saved{width:100%;aspect-ratio:3/1;object-fit:contain;border:1px solid #e4e7ec;border-radius:8px;background:#fff}
.es-wide{width:100%;justify-content:center;margin-top:8px}
.es-placed{list-style:none;margin:6px 0;padding:0;font-size:.8rem;color:#344054}
.es-placed li{display:flex;gap:6px;align-items:center}
.es-signpad label{font-weight:600;font-size:.82rem;margin-top:8px;display:block}
.es-signpad textarea,.es-decline textarea{width:100%}
.es-legal{font-size:.72rem;color:#667085;margin:10px 0 0}
.es-error{color:#b42318;font-size:.82rem;margin:8px 0 0}
.es-decline{margin-top:12px;border-top:1px solid #f2f4f7;padding-top:10px}
.es-decline summary{cursor:pointer;font-weight:700;font-size:.82rem;color:#b42318}
.es-danger{color:#b42318;border-color:#fda29b}
.es-steps{list-style:none;margin:0;padding:0;display:grid;gap:10px}
.es-step-item{display:flex;gap:10px;align-items:flex-start}
.es-step-dot{width:28px;height:28px;flex-shrink:0;display:grid;place-items:center;border-radius:999px;background:#f2f4f7;color:#667085;font-size:.75rem}
.es-step-signed .es-step-dot{background:#ecfdf3;color:#067647}
.es-step-pending .es-step-dot{background:#800000;color:#fff}
.es-step-declined .es-step-dot{background:#fef3f2;color:#b42318}
.es-step-copy{display:flex;flex-direction:column;min-width:0}
.es-step-copy strong{color:#172033;font-size:.88rem}
.es-step-copy small{color:#667085;font-size:.75rem}
.es-step-comment{font-size:.78rem;color:#344054;font-style:italic;overflow-wrap:anywhere}
.es-sender-actions{margin-top:12px;display:grid;gap:8px}
.es-message{margin:0;font-size:.85rem;color:#344054;overflow-wrap:anywhere}
.es-activity{list-style:none;margin:0;padding:0;display:grid;gap:8px;font-size:.8rem;color:#344054;max-height:320px;overflow:auto}
.es-activity small{display:block;color:#667085;font-size:.72rem}
.es-forget{display:flex;justify-content:center;align-items:center;gap:14px;flex-wrap:wrap;font-size:.85rem}.es-forget form{margin:0}
.es-auto-note{margin:8px 0;padding:10px 12px;border-radius:10px;background:#ecfdf3;border:1px solid #abefc6;color:#05603a;font-size:.85rem}.es-auto-note .btn-link{font-weight:700;color:#05603a;text-decoration:underline}
.btn-link{background:none;border:0;color:#667085;text-decoration:underline;cursor:pointer;font-size:.78rem}
@media(max-width:1100px){.es-layout{grid-template-columns:1fr}.es-pages{max-height:none}}
@media(max-width:1100px){.es-pages.es-signing{max-height:70vh}}
.es-tools{display:flex;flex-wrap:wrap;align-items:center;gap:8px;padding:10px 14px;border-bottom:1px solid #e4e7ec;background:#fcfcfd}
.es-tool{display:inline-flex;align-items:center;gap:8px;min-height:40px;padding:8px 14px;border:1px dashed #800000;border-radius:8px;background:#fff;color:#800000;font:inherit;font-size:.85rem;font-weight:700;cursor:grab;touch-action:none;user-select:none;-webkit-user-select:none}
.es-tool:hover,.es-tool[aria-pressed="true"]{background:#fff3f3}
.es-tool[aria-pressed="true"]{border-style:solid;box-shadow:0 0 0 1px #800000}
.es-tool:focus-visible{outline:2px solid #800000;outline-offset:2px}
.es-tool:disabled{opacity:.5;cursor:default}
.es-tool.is-placed{border-color:#067647;color:#067647}
.es-tool.is-placed::after{content:'\2713'}
.es-tool-hint{flex:1 1 220px;margin:0;font-size:.82rem;color:#475467}
.es-ghost{position:fixed;top:0;left:0;z-index:100000;padding:4px 10px;border:2px dashed #800000;border-radius:4px;background:rgba(255,255,255,.9);color:#0b1f4d;font:600 14px Helvetica,Arial,sans-serif;white-space:nowrap;pointer-events:none}
.es-ghost img{display:block;max-width:170px;max-height:62px}
.es-stamp.es-stamp-plain img{height:100%}
.es-stamp.es-stamp-text{border-width:1px;color:#0b1f4d;font-family:Helvetica,Arial,sans-serif;line-height:1.35;white-space:nowrap;box-sizing:border-box}
.es-stamp-text>span:first-child{position:absolute;inset:-1px auto auto -1px;pointer-events:none}
.es-stamp-text:focus-visible{outline-offset:3px}
.es-stamp-text::after{content:'';position:absolute;inset:-12px}
.es-stamp-text>.es-stamp-remove,.es-stamp-text>.es-stamp-resize{display:none;z-index:1}
.es-stamp-text:is(:hover,:focus,:focus-within)>.es-stamp-remove,.es-stamp-text:is(:hover,:focus,:focus-within)>.es-stamp-resize{display:block}
.es-stamp-text>.es-stamp-remove{top:auto;right:auto;bottom:calc(100% + 3px);left:calc(100% + 1px)}
.es-stamp-text>.es-stamp-resize{right:auto;bottom:auto;top:calc(100% + 1px);left:calc(100% + 1px)}
.es-signpad [data-esign-finish]:disabled{opacity:.5;cursor:not-allowed}
.es-stamp.es-stamp-empty:not(.es-stamp-fixed){cursor:move}
.es-stamp.es-stamp-empty:not(.es-stamp-fixed)>.es-stamp-remove,.es-stamp.es-stamp-empty:not(.es-stamp-fixed)>.es-stamp-resize{display:block}
@media(max-width:560px){.es-tool{flex:1;justify-content:center;padding:8px 6px}.es-item{flex-wrap:wrap}.es-item-meta{width:100%;align-items:flex-start;text-align:left;padding-left:50px}}
</style>
