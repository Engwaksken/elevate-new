{{-- The concept note as it prints, on screen. Expects $note. --}}
<style>
.cn-doc{background:#fff;max-width:840px;margin:0 auto;padding:40px 56px;box-shadow:0 1px 4px rgba(16,24,40,.12);font-family:"Times New Roman",Georgia,serif;font-size:15px;line-height:1.5;color:#000}
.cn-doc .cn-title{text-align:center;color:#00b0f0;font-weight:bold;font-size:17px;margin:22px 0 10px}
.cn-doc .cn-sub{text-align:center;font-style:italic;font-weight:bold;font-size:16px;margin:0 0 6px}
.cn-doc .cn-sub2{text-align:center;font-style:italic;margin:0 0 18px}
.cn-doc h2{color:#4a6fa5;font-size:15.5px;margin:18px 0 3px}
.cn-doc p,.cn-doc li{text-align:justify}
.cn-doc table.grid{width:100%;border-collapse:collapse}
.cn-doc table.grid th,.cn-doc table.grid td{border:1px solid #000;padding:3px 6px;vertical-align:top;text-align:left}
.cn-doc .num{text-align:right}
.cn-doc .approval{margin-top:24px;font-size:12px;color:#333;border-top:1px solid #999;padding-top:6px}
@media(max-width:640px){.cn-doc{padding:20px 16px}.cn-doc table.grid{display:block;overflow-x:auto}}
</style>
<div class="cn-doc">@include('finance.documents.concept-note-body')</div>
