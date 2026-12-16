{{-- Draw, type or saved signature, for resources/js/esign.js. Expects $savedSignature. --}}
        <div class="es-pad-tabs" role="tablist">
            <button type="button" role="tab" class="es-pad-tab {{ $savedSignature ? '' : 'active' }}" data-esign-mode="draw" aria-selected="{{ $savedSignature ? 'false' : 'true' }}">Draw</button>
            <button type="button" role="tab" class="es-pad-tab" data-esign-mode="type" aria-selected="false">Type</button>
            @if($savedSignature)<button type="button" role="tab" class="es-pad-tab active" data-esign-mode="saved" aria-selected="true">Saved</button>@endif
        </div>
        <div class="es-pad-panel" data-esign-panel="draw" @if($savedSignature) hidden @endif>
            <canvas class="es-pad-canvas" width="600" height="200" data-esign-draw aria-label="Draw your signature here with your finger or mouse"></canvas>
            <button type="button" class="btn btn-outline btn-sm" data-esign-clear><i class="fas fa-eraser" aria-hidden="true"></i> Clear</button>
        </div>
        <div class="es-pad-panel" data-esign-panel="type" hidden>
            <label for="es-typed" class="visually-hidden">Type your name</label>
            <input id="es-typed" value="{{ auth()->user()->name }}" maxlength="60" data-esign-typed>
            <canvas class="es-pad-canvas" width="600" height="200" data-esign-typed-preview aria-hidden="true"></canvas>
        </div>
        @if($savedSignature)
        <div class="es-pad-panel" data-esign-panel="saved">
            <img src="{{ $savedSignature }}" alt="Your saved signature" class="es-saved" data-esign-saved>
        </div>
        @endif
        <label class="es-check"><input type="checkbox" data-esign-remember @checked(! $savedSignature)> <span>Save this signature for next time</span></label>
