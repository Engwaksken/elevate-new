// Signature upload (paper background removed) or drawing, kept as a transparent PNG in
// the hidden [data-sig-value]. Used on My Profile and on evaluation score sheets; the
// markup is partials/signature-pad.blade.php inside an element with data-sig-form.
//
// data-sig-for="submit": a signature is only needed when the form is sent with that button value.
// [data-sig-source] radios ("saved" / "new") choose between the saved signature and a new one.

const setUp = (root) => {
    const $ = (name) => root.querySelector(`[data-sig-${name}]`);
    const form = root.closest('form');
    const [value, save, preview, previewImg, errorEl, fileInput, drop, threshold, cleanTools, drawCanvas] =
        ['value', 'save', 'preview', 'preview-img', 'error', 'file', 'drop', 'threshold', 'clean-tools', 'draw'].map($);
    let mode = 'upload', sourceImage = null, drawn = false;

    const showError = (text) => { errorEl.textContent = text || ''; errorEl.hidden = !text; };
    const setResult = (url) => {
        value.value = url || '';
        if (save) save.disabled = !url;
        preview.hidden = !url;
        if (url) { previewImg.src = url; showError(''); }
    };

    // Crop a canvas to its ink (non-transparent pixels), scaled down to at most 1200px wide.
    const cropToInk = (canvas) => {
        const { width, height } = canvas;
        const data = canvas.getContext('2d').getImageData(0, 0, width, height).data;
        let minX = width, minY = height, maxX = -1, maxY = -1;
        for (let y = 0; y < height; y++) for (let x = 0; x < width; x++) {
            if (data[(y * width + x) * 4 + 3] > 20) { if (x < minX) minX = x; if (x > maxX) maxX = x; if (y < minY) minY = y; if (y > maxY) maxY = y; }
        }
        if (maxX < 0) return null;
        const pad = 8;
        minX = Math.max(0, minX - pad); minY = Math.max(0, minY - pad); maxX = Math.min(width - 1, maxX + pad); maxY = Math.min(height - 1, maxY + pad);
        const w = maxX - minX + 1, h = maxY - minY + 1, scale = Math.min(1, 1200 / w, 600 / h);
        const out = document.createElement('canvas');
        out.width = Math.max(40, Math.round(w * scale)); out.height = Math.max(20, Math.round(h * scale));
        out.getContext('2d').drawImage(canvas, minX, minY, w, h, 0, 0, out.width, out.height);
        return out.toDataURL('image/png');
    };

    // Turn light paper transparent and keep the ink, with soft edges.
    const cleanUpload = () => {
        if (!sourceImage) return;
        const scale = Math.min(1, 1600 / sourceImage.naturalWidth, 1000 / sourceImage.naturalHeight);
        const canvas = document.createElement('canvas');
        canvas.width = Math.max(1, Math.round(sourceImage.naturalWidth * scale));
        canvas.height = Math.max(1, Math.round(sourceImage.naturalHeight * scale));
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(sourceImage, 0, 0, canvas.width, canvas.height);
        const img = ctx.getImageData(0, 0, canvas.width, canvas.height);
        const d = img.data, cut = Number(threshold.value), soft = 25;
        for (let i = 0; i < d.length; i += 4) {
            const lum = 0.299 * d[i] + 0.587 * d[i + 1] + 0.114 * d[i + 2];
            const alpha = lum >= cut ? 0 : (lum <= cut - soft ? 255 : Math.round(255 * (cut - lum) / soft));
            d[i + 3] = Math.min(d[i + 3], alpha);
        }
        ctx.putImageData(img, 0, 0);
        const url = cropToInk(canvas);
        setResult(url);
        if (!url) showError('No signature was found in that image. Try a clearer photo, or move the slider right.');
    };

    const loadFile = (file) => {
        if (!file) return;
        if (!/^image\/(png|jpeg|webp)$/.test(file.type)) { showError('Choose a PNG or JPG image.'); return; }
        if (file.size > 5 * 1024 * 1024) { showError('That image is larger than 5 MB.'); return; }
        const reader = new FileReader();
        reader.onload = () => {
            const img = new Image();
            img.onload = () => { sourceImage = img; cleanTools.hidden = false; cleanUpload(); };
            img.onerror = () => showError('That image could not be opened.');
            img.src = reader.result;
        };
        reader.readAsDataURL(file);
    };
    fileInput.addEventListener('change', () => loadFile(fileInput.files[0]));
    threshold.addEventListener('input', cleanUpload);
    ['dragenter', 'dragover'].forEach((t) => drop.addEventListener(t, (e) => { e.preventDefault(); drop.classList.add('dragging'); }));
    ['dragleave', 'drop'].forEach((t) => drop.addEventListener(t, (e) => { e.preventDefault(); drop.classList.remove('dragging'); }));
    drop.addEventListener('drop', (e) => loadFile(e.dataTransfer?.files?.[0]));

    // Drawing
    const ctx = drawCanvas.getContext('2d');
    Object.assign(ctx, { lineWidth: 3.2, lineCap: 'round', lineJoin: 'round', strokeStyle: '#0b1f4d', fillStyle: '#0b1f4d' });
    let last = null;
    const point = (e) => { const r = drawCanvas.getBoundingClientRect(); return { x: (e.clientX - r.left) * (drawCanvas.width / r.width), y: (e.clientY - r.top) * (drawCanvas.height / r.height) }; };
    drawCanvas.addEventListener('pointerdown', (e) => { drawCanvas.setPointerCapture(e.pointerId); last = point(e); ctx.beginPath(); ctx.arc(last.x, last.y, 1.4, 0, Math.PI * 2); ctx.fill(); drawn = true; });
    drawCanvas.addEventListener('pointermove', (e) => { if (!last) return; const p = point(e); ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke(); last = p; });
    const endStroke = () => { if (!last) return; last = null; setResult(drawn ? cropToInk(drawCanvas) : null); };
    drawCanvas.addEventListener('pointerup', endStroke);
    drawCanvas.addEventListener('pointercancel', endStroke);
    $('clear').addEventListener('click', () => { ctx.clearRect(0, 0, drawCanvas.width, drawCanvas.height); drawn = false; setResult(null); });

    const modes = [...root.querySelectorAll('[data-sig-mode]')];
    modes.forEach((btn) => btn.addEventListener('click', () => {
        mode = btn.dataset.sigMode;
        modes.forEach((b) => { b.classList.toggle('active', b === btn); b.setAttribute('aria-selected', b === btn ? 'true' : 'false'); });
        root.querySelectorAll('[data-sig-panel]').forEach((p) => { p.hidden = p.dataset.sigPanel !== mode; });
        showError('');
        if (mode === 'draw') setResult(drawn ? cropToInk(drawCanvas) : null); else if (sourceImage) cleanUpload(); else setResult(null);
    }));

    // Saved or new signature
    const sources = [...root.querySelectorAll('[data-sig-source]')];
    const usesSaved = () => sources.some((s) => s.checked && s.value === 'saved');
    sources.forEach((s) => s.addEventListener('change', () => { $('new').hidden = usesSaved(); }));

    if (value.value) setResult(value.value); // kept after a failed submission

    // Capture: checked before any "Are you sure?" the page asks on submit.
    form.addEventListener('submit', (e) => {
        if (root.dataset.sigFor && e.submitter?.value !== root.dataset.sigFor) return;
        if (value.value || usesSaved()) return;
        e.preventDefault();
        showError('Upload or draw your signature first.');
        root.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }, true);
};

document.addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-sig-form]').forEach(setUp));
