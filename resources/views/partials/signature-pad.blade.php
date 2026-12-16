{{-- Upload or draw a signature. Goes inside an element with data-sig-form (resources/js/signature-pad.js). --}}
<input type="hidden" name="signature" value="{{ old('signature') }}" data-sig-value>

<div class="eh-sig-modes" role="tablist" aria-label="How to add your signature">
    <button type="button" class="eh-sig-mode active" data-sig-mode="upload" role="tab" aria-selected="true"><i class="fas fa-upload"></i> Upload a photo or scan</button>
    <button type="button" class="eh-sig-mode" data-sig-mode="draw" role="tab" aria-selected="false"><i class="fas fa-pen"></i> Draw it</button>
</div>

<div data-sig-panel="upload">
    <div class="eh-sig-box">
        <label class="eh-sig-drop" data-sig-drop>
            <i class="fas fa-image" aria-hidden="true"></i>
            <strong>Choose an image of your signature</strong>
            <span>Sign on plain white paper with a dark pen, then take a clear photo or scan. PNG or JPG, up to 5 MB. The paper background is removed for you.</span>
            <input type="file" accept="image/png,image/jpeg,image/webp" data-sig-file style="position:absolute;width:1px;height:1px;opacity:0">
        </label>
    </div>
    <div class="eh-sig-tools" data-sig-clean-tools hidden>
        <label>Remove background <input type="range" min="120" max="245" value="200" data-sig-threshold></label>
        <span style="color:#667085">Move right if paper still shows, left if the ink looks faint.</span>
    </div>
</div>

<div data-sig-panel="draw" hidden>
    <div class="eh-sig-box"><canvas class="eh-sig-draw" width="600" height="200" data-sig-draw aria-label="Draw your signature here"></canvas></div>
    <div class="eh-sig-tools"><button type="button" class="btn-link" data-sig-clear><i class="fas fa-eraser"></i> Clear</button></div>
</div>

<div class="eh-sig-preview" data-sig-preview hidden>
    <strong>How it will look on documents</strong>
    <img alt="Preview of your signature" data-sig-preview-img>
</div>
<p class="eh-sig-error" data-sig-error role="alert" hidden></p>
