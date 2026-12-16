{{--
    Read a PDF and, when $signUrl is set, drag a signature, name and date onto it (resources/js/esign.js).
    Expects: $documentUrl, $fileName, $signUrl, $baseHash, $savedSignature, $require (e.g. "signature,name,date"),
    optional $statement (a box to tick) and $alternative (a view shown under the signature, with $alternativeData).
--}}
<div class="{{ $signUrl ? 'es-layout' : '' }}" id="sign">
<section class="admin-panel es-doc" aria-label="Document" data-no-collapse>
    <div class="es-doc-bar">
        <span><i class="fas fa-file-pdf" aria-hidden="true"></i> {{ $fileName }}</span>
        <span class="es-zoom" role="group" aria-label="Zoom">
            <button type="button" class="btn btn-outline btn-sm" data-esign-zoom="-1" aria-label="Zoom out"><i class="fas fa-magnifying-glass-minus" aria-hidden="true"></i></button>
            <span data-esign-zoom-label>100%</span>
            <button type="button" class="btn btn-outline btn-sm" data-esign-zoom="1" aria-label="Zoom in"><i class="fas fa-magnifying-glass-plus" aria-hidden="true"></i></button>
        </span>
    </div>
    @if($signUrl)@include('staff.signatures.partials.tools', ['tools' => ['signature', 'name', 'date']])@endif
    <div class="es-pages es-signing" data-esign-viewer data-document-url="{{ $documentUrl }}"
        @if($signUrl) data-sign-url="{{ $signUrl }}" data-base-hash="{{ $baseHash }}" data-csrf="{{ csrf_token() }}" data-signer-name="{{ auth()->user()->name }}" data-require="{{ $require }}" data-caption="off" @endif>
        <p class="es-loading" data-esign-status><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Opening document…</p>
    </div>
</section>

@if($signUrl)
<aside class="es-side">
    <section class="admin-panel es-signpad" aria-labelledby="es-sign-title" data-esign-pad data-no-collapse>
        <h2 id="es-sign-title">Your signature</h2>
        @include('staff.signatures.partials.pad')
        <p class="es-hint">Have a photo of your signature? Add it under <a href="{{ route('admin.profile.edit') }}#signature">My Profile</a>.</p>
        <ul class="es-placed" data-esign-placed aria-live="polite"></ul>
        @isset($statement)<label class="es-check"><input type="checkbox" data-esign-confirm> <span>{{ $statement }}</span></label>@endisset
        <p class="es-legal">By selecting “Sign and send to HR”, you agree that this electronic signature is your signature.</p>
        <p class="es-error" role="alert" data-esign-error hidden></p>
        <button type="button" class="btn btn-primary es-wide" data-esign-finish disabled><i class="fas fa-check" aria-hidden="true"></i> Sign and send to HR</button>
    </section>
    @isset($alternative)@include($alternative, $alternativeData ?? [])@endisset
</aside>
@endif
</div>
@include('staff.signatures.partials.styles')
@vite('resources/js/esign.js')
