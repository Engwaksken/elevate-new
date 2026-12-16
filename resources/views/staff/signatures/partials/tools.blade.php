{{-- What the signer drags onto the page (resources/js/esign.js). Expects $tools. --}}
<div class="es-tools" role="group" aria-label="Add to the page">
    @foreach(['signature' => ['Signature', 'fa-signature'], 'name' => ['Name', 'fa-user'], 'date' => ['Date', 'fa-calendar-day']] as $tool => [$toolLabel, $toolIcon])
        @if(in_array($tool, $tools, true))<button type="button" class="es-tool" data-esign-tool="{{ $tool }}" aria-pressed="false"><i class="fas {{ $toolIcon }}" aria-hidden="true"></i> {{ $toolLabel }}</button>@endif
    @endforeach
    <p class="es-tool-hint" data-esign-tool-hint role="status"></p>
</div>
