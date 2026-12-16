// E-signatures (My Work → E-Signatures).
// - Request form: ordered lists of reviewers, approvers and authorisers, then
//   marking where each of them signs (esign-fields.js).
// - Request page: shows the PDF; the person whose turn it is creates a
//   signature (draw, type or saved). It goes in the boxes the sender marked, or
//   where the person places it if there are none. The browser stamps it into the PDF with pdf-lib before uploading the signed file.
// Legacy pdf.js build: supports the older phone browsers many staff use.
import * as pdfjsLib from 'pdfjs-dist/legacy/build/pdf.mjs';
import workerUrl from 'pdfjs-dist/legacy/build/pdf.worker.min.mjs?url';
import { PDFDocument, StandardFonts, degrees, rgb } from 'pdf-lib';
import { initFieldPlacement } from './esign-fields';

pdfjsLib.GlobalWorkerOptions.workerSrc = workerUrl;

/* ------------------------------------------------------------------ */
/* Request form: people lists and signature boxes                       */
/* ------------------------------------------------------------------ */

document.querySelectorAll('[data-esign-people]').forEach((fieldset) => {
    const list = fieldset.querySelector('[data-esign-list]');
    const template = fieldset.querySelector('[data-esign-template]');

    fieldset.querySelector('[data-esign-add]')?.addEventListener('click', () => {
        const row = template.content.firstElementChild.cloneNode(true);
        list.appendChild(row);
        row.querySelector('select')?.focus();
    });

    list.addEventListener('click', (event) => {
        const row = event.target.closest('[data-esign-row]');
        if (!row) return;
        if (event.target.closest('[data-esign-remove]')) {
            row.remove();
        } else if (event.target.closest('[data-esign-up]') && row.previousElementSibling) {
            row.parentNode.insertBefore(row, row.previousElementSibling);
            row.querySelector('[data-esign-up]')?.focus();
        }
    });
});

const createForm = document.querySelector('[data-esign-create]');
if (createForm) initFieldPlacement(createForm, pdfjsLib);

/* ------------------------------------------------------------------ */
/* Document viewer and signing                                          */
/* ------------------------------------------------------------------ */

const viewer = document.querySelector('[data-esign-viewer]');

if (viewer) {
    const statusEl = viewer.querySelector('[data-esign-status]');
    const zoomLabel = document.querySelector('[data-esign-zoom-label]');
    const zoomSteps = [0.5, 0.75, 1, 1.25, 1.5, 2, 2.5];
    const signing = Boolean(viewer.dataset.signUrl);
    const myFields = JSON.parse(viewer.dataset.myFields || '[]');
    const otherFields = JSON.parse(viewer.dataset.otherFields || '[]');

    let pdfBytes = null; // untouched copy for pdf-lib
    let pdf = null;
    let zoomIndex = 2;
    /** @type {{el: HTMLElement, canvas: HTMLCanvasElement, base: any, task: any}[]} */
    let pages = [];
    /** Placed signatures, in page fractions so they survive zooming. */
    const stamps = [];
    let placing = false;
    let signatureUrl = null; // PNG data URL of the signature in use

    const showStatus = (text, isError = false) => {
        statusEl.textContent = text;
        statusEl.classList.toggle('es-error', isError);
        statusEl.hidden = false;
    };

    const fitScale = (base) => {
        // Leave room for the padding and the vertical scrollbar, so pages never scroll sideways at 100%.
        const available = Math.max(260, viewer.clientWidth - 56);
        return Math.min(available, 900) / base.width;
    };

    const renderPages = async () => {
        const zoom = zoomSteps[zoomIndex];
        if (zoomLabel) zoomLabel.textContent = Math.round(zoom * 100) + '%';
        const ratio = window.devicePixelRatio || 1;

        for (const page of pages) {
            page.task?.cancel();
            const pdfPage = await pdf.getPage(page.number);
            const viewport = pdfPage.getViewport({ scale: fitScale(page.base) * zoom });
            page.el.style.width = Math.floor(viewport.width) + 'px';
            page.el.style.height = Math.floor(viewport.height) + 'px';
            page.canvas.width = Math.floor(viewport.width * ratio);
            page.canvas.height = Math.floor(viewport.height * ratio);
            page.canvas.style.width = Math.floor(viewport.width) + 'px';
            page.canvas.style.height = Math.floor(viewport.height) + 'px';
            page.task = pdfPage.render({
                canvasContext: page.canvas.getContext('2d'),
                viewport,
                transform: ratio !== 1 ? [ratio, 0, 0, ratio, 0, 0] : null,
            });
            page.task.promise.catch((error) => {
                if (error?.name !== 'RenderingCancelledException') console.error(error);
            });
        }
        stamps.forEach(positionStamp);
    };

    const open = async () => {
        try {
            const response = await fetch(viewer.dataset.documentUrl, { headers: { Accept: 'text/plain' }, credentials: 'same-origin' });
            if (!response.ok) throw new Error('HTTP ' + response.status);
            const text = (await response.text()).trim();
            const binary = atob(text);
            pdfBytes = new Uint8Array(binary.length);
            for (let i = 0; i < binary.length; i++) pdfBytes[i] = binary.charCodeAt(i);

            pdf = await pdfjsLib.getDocument({ data: pdfBytes.slice() }).promise;
            statusEl.hidden = true;

            for (let n = 1; n <= pdf.numPages; n++) {
                const pdfPage = await pdf.getPage(n);
                const el = document.createElement('div');
                el.className = 'es-page';
                el.dataset.page = String(n);
                el.setAttribute('role', 'img');
                el.setAttribute('aria-label', `Page ${n} of ${pdf.numPages}`);
                const label = document.createElement('span');
                label.className = 'es-page-label';
                label.textContent = `Page ${n} of ${pdf.numPages}`;
                const canvas = document.createElement('canvas');
                el.append(label, canvas);
                viewer.appendChild(el);
                pages.push({ number: n, el, canvas, base: pdfPage.getViewport({ scale: 1 }), task: null });
            }
            otherFields.forEach(outlineField);
            await renderPages();
        } catch (error) {
            console.error(error);
            showStatus('This document could not be opened. Reload the page, or download it with the button above.', true);
        }
    };

    document.querySelectorAll('[data-esign-zoom]').forEach((button) => {
        button.addEventListener('click', () => {
            if (!pdf) return;
            zoomIndex = Math.min(zoomSteps.length - 1, Math.max(0, zoomIndex + Number(button.dataset.esignZoom)));
            renderPages();
        });
    });

    let resizeTimer = null;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => pdf && renderPages(), 200);
    });

    /** Shows where someone else still has to sign. */
    function outlineField(field) {
        const page = pages[field.page - 1];
        if (!page) return;
        const el = document.createElement('div');
        el.className = 'es-field';
        Object.assign(el.style, { left: field.x * 100 + '%', top: field.y * 100 + '%', width: field.w * 100 + '%', height: field.h * 100 + '%' });
        const label = document.createElement('span');
        label.className = 'es-field-label';
        const name = document.createElement('strong');
        name.textContent = field.name || '';
        const role = document.createElement('span');
        role.textContent = field.role;
        label.append(name, role);
        el.appendChild(label);
        page.el.appendChild(el);
    }

    function positionStamp(stamp) {
        const page = pages[stamp.page - 1];
        if (!page) return;
        const w = page.el.clientWidth;
        const h = page.el.clientHeight;
        stamp.el.style.left = stamp.fx * w + 'px';
        stamp.el.style.top = stamp.fy * h + 'px';
        stamp.el.style.width = stamp.fw * w + 'px';
        stamp.el.style.height = stamp.fh * h + 'px';
    }

    const ready = open();

    /* ---------------- Signature pad ---------------- */

    const pad = document.querySelector('[data-esign-pad]');

    if (signing && pad) {
        const drawCanvas = pad.querySelector('[data-esign-draw]');
        const typedInput = pad.querySelector('[data-esign-typed]');
        const typedCanvas = pad.querySelector('[data-esign-typed-preview]');
        const savedImg = pad.querySelector('[data-esign-saved]');
        const placeButton = pad.querySelector('[data-esign-place]');
        const finishButton = pad.querySelector('[data-esign-finish]');
        const placedList = pad.querySelector('[data-esign-placed]');
        const errorEl = pad.querySelector('[data-esign-error]');
        let mode = pad.querySelector('.es-pad-tab.active')?.dataset.esignMode || 'draw';
        let drawn = false;

        const showError = (text) => {
            errorEl.textContent = text;
            errorEl.hidden = !text;
        };

        // Crops a canvas to its ink and returns a PNG data URL (transparent background).
        const trimmed = (canvas) => {
            const ctx = canvas.getContext('2d');
            const { width, height } = canvas;
            const data = ctx.getImageData(0, 0, width, height).data;
            let minX = width, minY = height, maxX = -1, maxY = -1;
            for (let y = 0; y < height; y++) {
                for (let x = 0; x < width; x++) {
                    if (data[(y * width + x) * 4 + 3] > 10) {
                        if (x < minX) minX = x;
                        if (x > maxX) maxX = x;
                        if (y < minY) minY = y;
                        if (y > maxY) maxY = y;
                    }
                }
            }
            if (maxX < 0) return null;
            const pad = 6;
            minX = Math.max(0, minX - pad); minY = Math.max(0, minY - pad);
            maxX = Math.min(width - 1, maxX + pad); maxY = Math.min(height - 1, maxY + pad);
            const out = document.createElement('canvas');
            out.width = Math.max(40, maxX - minX + 1);
            out.height = Math.max(20, maxY - minY + 1);
            out.getContext('2d').drawImage(canvas, minX, minY, maxX - minX + 1, maxY - minY + 1, 0, 0, maxX - minX + 1, maxY - minY + 1);
            return out.toDataURL('image/png');
        };

        const refreshSignature = () => {
            if (mode === 'draw') signatureUrl = drawn ? trimmed(drawCanvas) : null;
            else if (mode === 'type') signatureUrl = trimmed(typedCanvas);
            else signatureUrl = savedImg?.src || null;

            stamps.forEach((stamp) => {
                stamp.img.src = signatureUrl || '';
                stamp.el.classList.toggle('es-stamp-empty', Boolean(stamp.fixed) && !signatureUrl);
            });
            updateFinish();
        };

        // Drawing
        const dctx = drawCanvas.getContext('2d');
        dctx.lineWidth = 3.2;
        dctx.lineCap = 'round';
        dctx.lineJoin = 'round';
        dctx.strokeStyle = '#0b1f4d';
        let last = null;
        const point = (event) => {
            const rect = drawCanvas.getBoundingClientRect();
            return {
                x: (event.clientX - rect.left) * (drawCanvas.width / rect.width),
                y: (event.clientY - rect.top) * (drawCanvas.height / rect.height),
            };
        };
        drawCanvas.addEventListener('pointerdown', (event) => {
            drawCanvas.setPointerCapture(event.pointerId);
            last = point(event);
            dctx.beginPath();
            dctx.arc(last.x, last.y, 1.4, 0, Math.PI * 2);
            dctx.fillStyle = dctx.strokeStyle;
            dctx.fill();
            drawn = true;
        });
        drawCanvas.addEventListener('pointermove', (event) => {
            if (!last) return;
            const p = point(event);
            dctx.beginPath();
            dctx.moveTo(last.x, last.y);
            dctx.quadraticCurveTo(last.x, last.y, (last.x + p.x) / 2, (last.y + p.y) / 2);
            dctx.lineTo(p.x, p.y);
            dctx.stroke();
            last = p;
        });
        const endStroke = () => {
            if (!last) return;
            last = null;
            refreshSignature();
        };
        drawCanvas.addEventListener('pointerup', endStroke);
        drawCanvas.addEventListener('pointercancel', endStroke);
        pad.querySelector('[data-esign-clear]')?.addEventListener('click', () => {
            dctx.clearRect(0, 0, drawCanvas.width, drawCanvas.height);
            drawn = false;
            refreshSignature();
        });

        // Typing
        const renderTyped = () => {
            const ctx = typedCanvas.getContext('2d');
            ctx.clearRect(0, 0, typedCanvas.width, typedCanvas.height);
            const text = typedInput.value.trim();
            if (!text) return;
            let size = 84;
            ctx.fillStyle = '#0b1f4d';
            ctx.textBaseline = 'middle';
            do {
                ctx.font = `italic ${size}px "Segoe Script", "Brush Script MT", "Lucida Handwriting", "Apple Chancery", cursive`;
                size -= 4;
            } while (ctx.measureText(text).width > typedCanvas.width - 30 && size > 24);
            ctx.fillText(text, 15, typedCanvas.height / 2);
        };
        typedInput?.addEventListener('input', () => { renderTyped(); refreshSignature(); });

        // Tabs
        pad.querySelectorAll('[data-esign-mode]').forEach((tab) => {
            tab.addEventListener('click', () => {
                mode = tab.dataset.esignMode;
                pad.querySelectorAll('[data-esign-mode]').forEach((t) => {
                    t.classList.toggle('active', t === tab);
                    t.setAttribute('aria-selected', t === tab ? 'true' : 'false');
                });
                pad.querySelectorAll('[data-esign-panel]').forEach((panel) => { panel.hidden = panel.dataset.esignPanel !== mode; });
                if (mode === 'type') renderTyped();
                refreshSignature();
            });
        });

        /* ---------------- Placing signatures ---------------- */

        const STAMP_ASPECT = 2.6; // width : height on screen

        const updateFinish = () => {
            finishButton.disabled = !signatureUrl || stamps.length === 0;
            placedList.innerHTML = '';
            stamps.forEach((stamp, i) => {
                const li = document.createElement('li');
                li.innerHTML = `<i class="fas fa-signature" aria-hidden="true"></i> Signature ${i + 1} on page ${stamp.page}`;
                placedList.appendChild(li);
            });
        };

        const setPlacing = (on) => {
            placing = on;
            viewer.classList.toggle('es-placing', on);
            if (!placeButton) return;
            placeButton.classList.toggle('btn-outline', on);
            placeButton.innerHTML = on
                ? '<i class="fas fa-hand-pointer" aria-hidden="true"></i> Tap a page to place it…'
                : '<i class="fas fa-signature" aria-hidden="true"></i> Place signature';
        };

        placeButton?.addEventListener('click', () => {
            refreshSignature();
            if (!signatureUrl) {
                showError('Draw, type or choose your signature first.');
                return;
            }
            showError('');
            setPlacing(!placing);
        });

        const captionLines = () => [`${viewer.dataset.signerName} · ${viewer.dataset.roleAction}`, formatNow()];

        // `auto` places it at the bottom right of the page instead of where it was tapped.
        const addStamp = (pageEl, clientX, clientY, auto = false) => {
            const pageNumber = Number(pageEl.dataset.page);
            const rect = pageEl.getBoundingClientRect();
            const fw = Math.min(0.4, Math.max(0.18, 200 / rect.width));
            const fh = (fw * rect.width / STAMP_ASPECT) / rect.height;
            const fx = auto ? Math.max(0, 1 - fw - 0.07) : Math.min(1 - fw, Math.max(0, (clientX - rect.left) / rect.width - fw / 2));
            const fy = auto ? Math.max(0, 1 - fh - 0.08) : Math.min(1 - fh, Math.max(0, (clientY - rect.top) / rect.height - fh / 2));

            const el = document.createElement('div');
            el.className = 'es-stamp';
            el.tabIndex = 0;
            el.setAttribute('aria-label', 'Your signature. Drag to move.');
            const img = document.createElement('img');
            img.alt = '';
            img.src = signatureUrl;
            const caption = document.createElement('span');
            caption.className = 'es-stamp-caption';
            caption.innerHTML = '';
            captionLines().forEach((line) => { const span = document.createElement('span'); span.textContent = line; caption.appendChild(span); });
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'es-stamp-remove';
            remove.setAttribute('aria-label', 'Remove this signature');
            remove.innerHTML = '<i class="fas fa-xmark" aria-hidden="true"></i>';
            const handle = document.createElement('span');
            handle.className = 'es-stamp-resize';
            handle.setAttribute('aria-hidden', 'true');
            el.append(img, caption, remove, handle);
            pageEl.appendChild(el);

            const stamp = { page: pageNumber, fx, fy, fw, fh, el, img };
            stamps.push(stamp);
            positionStamp(stamp);

            remove.addEventListener('click', (event) => {
                event.stopPropagation();
                el.remove();
                stamps.splice(stamps.indexOf(stamp), 1);
                updateFinish();
            });

            // Move
            el.addEventListener('pointerdown', (event) => {
                if (event.target === handle || event.target.closest('.es-stamp-remove')) return;
                event.preventDefault();
                el.setPointerCapture(event.pointerId);
                const start = { x: event.clientX, y: event.clientY, fx: stamp.fx, fy: stamp.fy };
                const move = (e) => {
                    const r = pageEl.getBoundingClientRect();
                    stamp.fx = Math.min(1 - stamp.fw, Math.max(0, start.fx + (e.clientX - start.x) / r.width));
                    stamp.fy = Math.min(1 - stamp.fh, Math.max(0, start.fy + (e.clientY - start.y) / r.height));
                    positionStamp(stamp);
                };
                const up = () => {
                    el.removeEventListener('pointermove', move);
                    el.removeEventListener('pointerup', up);
                    el.removeEventListener('pointercancel', up);
                };
                el.addEventListener('pointermove', move);
                el.addEventListener('pointerup', up);
                el.addEventListener('pointercancel', up);
            });

            // Keyboard nudging for people who can't drag.
            el.addEventListener('keydown', (event) => {
                const step = event.shiftKey ? 0.05 : 0.01;
                const moves = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
                if (moves[event.key]) {
                    event.preventDefault();
                    stamp.fx = Math.min(1 - stamp.fw, Math.max(0, stamp.fx + moves[event.key][0]));
                    stamp.fy = Math.min(1 - stamp.fh, Math.max(0, stamp.fy + moves[event.key][1]));
                    positionStamp(stamp);
                } else if (event.key === 'Delete' || event.key === 'Backspace') {
                    remove.click();
                }
            });

            // Resize (keeps the shape)
            handle.addEventListener('pointerdown', (event) => {
                event.preventDefault();
                event.stopPropagation();
                handle.setPointerCapture(event.pointerId);
                const start = { x: event.clientX, fw: stamp.fw };
                const move = (e) => {
                    const r = pageEl.getBoundingClientRect();
                    const fw = Math.min(1 - stamp.fx, Math.max(0.08, start.fw + (e.clientX - start.x) / r.width));
                    const fh = (fw * r.width / STAMP_ASPECT) / r.height;
                    if (stamp.fy + fh > 1) return;
                    stamp.fw = fw;
                    stamp.fh = fh;
                    positionStamp(stamp);
                };
                const up = () => {
                    handle.removeEventListener('pointermove', move);
                    handle.removeEventListener('pointerup', up);
                    handle.removeEventListener('pointercancel', up);
                };
                handle.addEventListener('pointermove', move);
                handle.addEventListener('pointerup', up);
                handle.addEventListener('pointercancel', up);
            });

            setPlacing(false);
            updateFinish();
            if (!auto) el.focus();
        };

        // The sender marked where this person signs: their signature fills those
        // boxes, which cannot be moved.
        const addFixedStamp = (field) => {
            const pageEl = pages[field.page - 1]?.el;
            if (!pageEl) return;
            const el = document.createElement('div');
            el.className = 'es-stamp es-stamp-fixed';
            el.tabIndex = 0;
            el.setAttribute('role', 'group');
            el.setAttribute('aria-label', `Your signature goes here, page ${field.page}`);
            const img = document.createElement('img');
            img.alt = '';
            const caption = document.createElement('span');
            caption.className = 'es-stamp-caption';
            captionLines().forEach((line) => { const span = document.createElement('span'); span.textContent = line; caption.appendChild(span); });
            el.append(img, caption);
            el.addEventListener('click', () => {
                if (!signatureUrl) pad.scrollIntoView({ behavior: 'smooth', block: 'center' });
            });
            pageEl.appendChild(el);
            const stamp = { page: field.page, fx: field.x, fy: field.y, fw: field.w, fh: field.h, el, img, fixed: true };
            stamps.push(stamp);
            positionStamp(stamp);
        };

        if (myFields.length) {
            ready.then(() => {
                myFields.forEach(addFixedStamp);
                refreshSignature();
            });
            let shown = -1;
            pad.querySelector('[data-esign-show-field]')?.addEventListener('click', () => {
                if (!stamps.length) return;
                shown = (shown + 1) % stamps.length;
                stamps[shown].el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                stamps[shown].el.focus({ preventScroll: true });
            });
        }

        // A saved signature (from My Profile or an earlier document) goes straight onto the
        // last page, so signing can be one click. It can still be moved, removed or added to.
        if (!myFields.length && savedImg && mode === 'saved') {
            ready.then(() => {
                const last = pages[pages.length - 1];
                if (!last || stamps.length > 0) return;
                refreshSignature();
                if (!signatureUrl) return;
                addStamp(last.el, 0, 0, true);
                const note = pad.querySelector('[data-esign-auto-note]');
                if (note) {
                    note.innerHTML = '';
                    const text = document.createElement('span');
                    text.textContent = `Your saved signature has been placed at the bottom of page ${last.number}. Drag it where it belongs, or select “Finish and sign”. `;
                    const show = document.createElement('button');
                    show.type = 'button';
                    show.className = 'btn-link';
                    show.textContent = 'Show me';
                    show.addEventListener('click', () => {
                        const stamp = stamps[0];
                        stamp?.el.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        stamp?.el.focus({ preventScroll: true });
                    });
                    note.append(text, show);
                    note.hidden = false;
                }
            });
        }

        viewer.addEventListener('click', (event) => {
            if (!placing) return;
            const pageEl = event.target.closest('.es-page');
            if (!pageEl || event.target.closest('.es-stamp')) return;
            addStamp(pageEl, event.clientX, event.clientY);
        });

        /* ---------------- Stamping and upload ---------------- */

        finishButton.addEventListener('click', async () => {
            refreshSignature();
            if (!signatureUrl || stamps.length === 0) {
                showError('Place your signature on the document first.');
                return;
            }
            showError('');
            finishButton.disabled = true;
            const original = finishButton.innerHTML;
            finishButton.innerHTML = '<i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Signing…';

            try {
                const signed = await stampPdf();
                const form = new FormData();
                form.append('signed_pdf', new Blob([signed], { type: 'application/pdf' }), 'signed.pdf');
                form.append('signature', signatureUrl);
                form.append('base_hash', viewer.dataset.baseHash);
                form.append('remember', pad.querySelector('[data-esign-remember]')?.checked ? '1' : '0');
                form.append('comment', pad.querySelector('[data-esign-comment]')?.value || '');

                const response = await fetch(viewer.dataset.signUrl, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': viewer.dataset.csrf, Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    body: form,
                });
                const body = await response.json().catch(() => ({}));
                if (!response.ok) {
                    const first = body.errors ? Object.values(body.errors)[0]?.[0] : null;
                    throw new Error(first || body.message || 'Your signature could not be saved. Please try again.');
                }
                window.location.assign(body.redirect || window.location.href);
            } catch (error) {
                console.error(error);
                showError(error.message || 'Your signature could not be saved. Please try again.');
                finishButton.disabled = false;
                finishButton.innerHTML = original;
            }
        });

        const stampPdf = async () => {
            let doc;
            try {
                doc = await PDFDocument.load(pdfBytes);
            } catch (error) {
                throw new Error('This PDF is password-protected or damaged, so it cannot be signed here. Ask the sender for an unprotected copy.');
            }
            const font = await doc.embedFont(StandardFonts.Helvetica);
            const image = await doc.embedPng(signatureUrl);
            const lines = captionLines().map(latin1);

            for (const stamp of stamps) {
                const page = doc.getPage(stamp.page - 1);
                const pdfPage = await pdf.getPage(stamp.page);
                const vp = pdfPage.getViewport({ scale: 1 }); // 1 viewer px = 1 PDF point

                const x0 = stamp.fx * vp.width;
                const y0 = stamp.fy * vp.height;
                const w = stamp.fw * vp.width;
                const h = stamp.fh * vp.height;
                const imageH = h * 0.68;

                // Convert viewer points to PDF space; this also handles rotated pages.
                const [ax, ay] = vp.convertToPdfPoint(x0, y0 + imageH);
                const [bx, by] = vp.convertToPdfPoint(x0 + w, y0 + imageH);
                const angle = Math.atan2(by - ay, bx - ax) * 180 / Math.PI;

                // Keep the signature's own shape inside the placed box.
                const ratio = image.width / image.height;
                let drawW = w, drawH = w / ratio;
                if (drawH > imageH) { drawH = imageH; drawW = imageH * ratio; }
                const offset = (w - drawW) / 2;
                const [ix, iy] = vp.convertToPdfPoint(x0 + offset, y0 + imageH);
                page.drawImage(image, { x: ix, y: iy, width: drawW, height: drawH, rotate: degrees(angle) });

                // Two lines under the signature: who and what, then when.
                const size = Math.max(4.5, Math.min(8, h * 0.12));
                lines.forEach((line, i) => {
                    const text = fitText(line, font, size, w);
                    const [tx, ty] = vp.convertToPdfPoint(x0, y0 + imageH + size * 1.25 * (i + 1));
                    page.drawText(text, { x: tx, y: ty, size, font, color: rgb(0.11, 0.16, 0.22), rotate: degrees(angle) });
                });
            }

            return doc.save();
        };

        refreshSignature();
    }
}

function formatNow() {
    try {
        return new Intl.DateTimeFormat('en-GB', {
            day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Africa/Kampala',
        }).format(new Date()) + ' EAT';
    } catch {
        return new Date().toISOString().slice(0, 16).replace('T', ' ') + ' UTC';
    }
}

/** Shortens text with "..." until it fits the given width. */
function fitText(text, font, size, width) {
    if (font.widthOfTextAtSize(text, size) <= width) return text;
    let cut = text;
    while (cut.length > 4 && font.widthOfTextAtSize(cut + '...', size) > width) cut = cut.slice(0, -1);
    return cut.trimEnd() + '...';
}

/** Helvetica in pdf-lib only covers Latin-1; swap anything else for "?". */
function latin1(text) {
    return text.replace(/[^\x20-\x7E\u00A0-\u00FF]/g, '?');
}
