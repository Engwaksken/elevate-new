{{-- Guide links for a sign-in page. Expects $audience: participant, mentor, employer or staff. --}}
@php($loginGuides = \App\Support\LoginGuides::for($audience))
@if($loginGuides !== [])
<style>
.eh-login-guides{margin-top:20px;padding:14px 16px;border:1px solid #eaecf0;border-radius:10px;background:#fafafa}
.eh-login-guides h3{margin:0 0 8px;color:#344054;font-size:.85rem;font-weight:700;line-height:1.3}
.eh-login-guides ul{display:grid;gap:2px;margin:0;padding:0;list-style:none}
.eh-login-guides a{display:flex;align-items:flex-start;gap:9px;padding:6px 0;color:#800000;font-size:.85rem;font-weight:600;line-height:1.4;text-decoration:none;overflow-wrap:anywhere}
.eh-login-guides a:hover,.eh-login-guides a:focus-visible{text-decoration:underline}
.eh-login-guides a i{flex:0 0 16px;margin-top:3px;text-align:center}
</style>
<nav class="eh-login-guides" aria-labelledby="loginGuidesTitle">
    <h3 id="loginGuidesTitle">Need help? Read the guides</h3>
    <ul>
        @foreach($loginGuides as $guide)
            <li><a href="{{ $guide['url'] }}" target="_blank" rel="noopener noreferrer"><i class="fas fa-book-open" aria-hidden="true"></i><span>{{ $guide['title'] }}</span></a></li>
        @endforeach
    </ul>
</nav>
@endif
