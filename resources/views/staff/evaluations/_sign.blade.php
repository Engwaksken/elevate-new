{{-- Sign with the saved signature or a new one. Expects $savedSignature (data URL or null). --}}
@php $useSaved = $savedSignature && old('signature_source', 'saved') === 'saved'; @endphp
<div class="form-group full" data-sig-form data-sig-for="submit">
    <label>Your signature *</label>
    @if($savedSignature)
        <div class="eh-sig-current"><img src="{{ $savedSignature }}" alt="Your saved signature">
            <div>
                <label class="modal-check"><input type="radio" name="signature_source" value="saved" data-sig-source @checked($useSaved)> <span>Sign with my saved signature</span></label>
                <label class="modal-check"><input type="radio" name="signature_source" value="new" data-sig-source @checked(! $useSaved)> <span>Use a different signature</span></label>
            </div></div>
    @endif
    <div data-sig-new @if($useSaved) hidden @endif>
        @include('partials.signature-pad')
        <label class="modal-check" style="margin-top:10px"><input type="checkbox" name="remember_signature" value="1" @checked(! $savedSignature)> <span>Save this signature to my profile for next time</span></label>
    </div>
    <label class="modal-check" style="margin-top:10px"><input type="checkbox" name="signature_consent" value="1" @checked(old('signature_consent'))> <span>This is my own signature. I agree that it is placed on the evaluation report.</span></label>
</div>
