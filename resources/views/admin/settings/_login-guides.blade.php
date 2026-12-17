@php
    $guideAudiences = \App\Support\LoginGuides::AUDIENCES;
    $guideErrors = $errors->has('guides') || $errors->has('guides.*');
    $guideLoginUrls = [
        'participant' => route('login'),
        'mentor' => route('partners.mentor.login'),
        'employer' => route('partners.employer.login'),
        'staff' => route('admin.login'),
    ];
@endphp
<style>
.login-guide-group{margin:18px 0;padding:16px;border:1px solid #e6e6e8;border-radius:12px}
.login-guide-group__head{display:flex;align-items:baseline;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:10px}
.login-guide-group__head h3{margin:0;font-size:1rem}
.login-guide-group__head small,.login-guide-empty{color:#667085}
.login-guide-empty{margin:0 0 12px}
.login-guide-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.6fr) auto;gap:12px;align-items:start;margin-bottom:12px}
.login-guide-row label{display:block;margin-bottom:4px}
.login-guide-row input{width:100%}
.login-guide-row .btn{margin-top:26px}
.login-guide-row .login-guide-error{display:block;margin-top:4px;color:#b42318}
@media(max-width:720px){.login-guide-row{grid-template-columns:1fr}.login-guide-row .btn{margin-top:0;justify-self:start}}
</style>
<section data-config-panel="guides" hidden>
<div class="admin-panel">
<h2>Login page guides</h2>
<p>Add links to user guides, such as a PDF, video or web page. Each group's links appear on its own sign-in page, in the order listed here, and open in a new tab. Anyone who visits the sign-in page can see them.</p>
@if($guideErrors)<div class="alert alert-danger" role="alert">The guides were not saved. {{ $errors->first('guides') ?: $errors->first('guides.*') }}</div>@endif
<form method="POST" action="{{ route('admin.platform-settings.login-guides') }}">
@csrf
@method('PUT')
@foreach($guideAudiences as $audience => $label)
    @php($guideRows = $guideErrors ? (array) old('guides.'.$audience, []) : \App\Support\LoginGuides::for($audience))
    <div class="login-guide-group" data-guide-group="{{ $audience }}" data-guide-max="{{ \App\Support\LoginGuides::MAX_PER_AUDIENCE }}">
        <div class="login-guide-group__head">
            <h3>{{ $label }}</h3>
            <small>Shown on <a href="{{ $guideLoginUrls[$audience] }}" target="_blank" rel="noopener">{{ $guideLoginUrls[$audience] }}</a></small>
        </div>
        <p class="login-guide-empty" data-guide-empty @if($guideRows !== []) hidden @endif>No guides yet. Nothing extra shows on this sign-in page.</p>
        <div data-guide-rows>
            @foreach($guideRows as $index => $row)
                @include('admin.settings._login-guide-row', ['audience' => $audience, 'index' => $index, 'row' => $row])
            @endforeach
        </div>
        <template data-guide-template>@include('admin.settings._login-guide-row', ['audience' => $audience, 'index' => '__INDEX__', 'row' => []])</template>
        <button type="button" class="btn btn-outline" data-guide-add><i class="fas fa-plus"></i> Add {{ strtolower($label) }} guide</button>
    </div>
@endforeach
<button class="btn btn-primary"><i class="fas fa-floppy-disk"></i> Save guides</button>
</form>
</div>
</section>
<script>
document.addEventListener('DOMContentLoaded',()=>{
    document.querySelectorAll('[data-guide-group]').forEach((group)=>{
        const rows=group.querySelector('[data-guide-rows]');
        const add=group.querySelector('[data-guide-add]');
        const template=group.querySelector('[data-guide-template]');
        let next=rows.children.length;
        const sync=()=>{
            group.querySelector('[data-guide-empty]').hidden=rows.children.length>0;
            add.disabled=rows.children.length>=Number(group.dataset.guideMax);
        };
        add.addEventListener('click',()=>{
            rows.insertAdjacentHTML('beforeend',template.innerHTML.replaceAll('__INDEX__',String(next++)));
            rows.lastElementChild.querySelector('input').focus();
            sync();
        });
        rows.addEventListener('click',(event)=>{
            const remove=event.target.closest('[data-guide-remove]');
            if(!remove)return;
            remove.closest('[data-guide-row]').remove();
            sync();
            add.focus();
        });
        sync();
    });
});
</script>
