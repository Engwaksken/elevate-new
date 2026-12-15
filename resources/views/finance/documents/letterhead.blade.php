{{-- WITU letterhead for printed finance documents (DomPDF-safe: logo inlined as base64). Optional $compact. --}}
@php
    $org = config('organisation');
    $logoFile = public_path($org['logo'] ?? '');
    $logo = is_file($logoFile) ? 'data:image/'.pathinfo($logoFile, PATHINFO_EXTENSION).';base64,'.base64_encode(file_get_contents($logoFile)) : null;
@endphp
<table class="lh" style="width:100%;border-collapse:collapse;border:0;margin-bottom:{{ ($compact ?? false) ? '6px' : '18px' }}">
    <tr>
        <td style="border:0;vertical-align:middle;width:50%;padding:0">
            @if($logo)<img src="{{ $logo }}" alt="{{ $org['name'] }}" style="height:{{ ($compact ?? false) ? '100px' : '140px' }}">@else<strong style="font-size:16px">{{ $org['name'] }}</strong>@endif
        </td>
        <td style="border:0;vertical-align:middle;padding:0;font-size:{{ ($compact ?? false) ? '9px' : '11px' }};line-height:1.55">
            @foreach($org['address_lines'] as $line){{ $line }}<br>@endforeach
            Tel: {{ $org['phone'] }}<br>
            Email: <span style="color:#1155cc;text-decoration:underline">{{ $org['email'] }}</span><br>
            @if(! ($compact ?? false)){{ $org['po_box'] }}<br>@endif
            Website: <span style="color:#1155cc;text-decoration:underline">{{ $org['website'] }}</span>
        </td>
    </tr>
</table>
