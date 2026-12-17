{{-- The administration sections on the Administration tab. Needs $menu. --}}
@foreach($menu as $section)
<section class="admin-panel executive-section">
    <div class="admin-panel-head"><div><h2><i class="fas {{ $section['icon'] }}" aria-hidden="true"></i> {{ $section['label'] }}</h2></div></div>
    <div class="adm-links">
        @foreach($section['items'] as $item)
        <a href="{{ $item['url'] }}"><i class="fas {{ $item['icon'] }}" aria-hidden="true"></i><span>{{ $item['label'] }}</span>
            @if($item['late'])<strong class="late">{{ $item['late'] }} overdue</strong>@elseif($item['count'])<strong title="Open or active">{{ number_format($item['count']) }}</strong>@endif</a>
        @endforeach
    </div>
</section>
@endforeach
<style>
.adm-links{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,250px),1fr));gap:10px}
.adm-links a{display:flex;align-items:center;gap:10px;min-height:46px;padding:9px 12px;border:1px solid var(--ad-border,#e4e7ec);border-radius:10px;color:inherit;text-decoration:none}
.adm-links a:hover,.adm-links a:focus-visible{border-color:#800000;color:#800000}
.adm-links i{width:20px;text-align:center;color:#800000}
.adm-links span{flex:1}
.adm-links strong{font-size:.78rem;white-space:nowrap;color:#475467}
.adm-links strong.late{color:#b42318}
</style>
