// Request form, step 2: the sender marks where each person signs, like the
// "prepare form" step in Acrobat. The chosen PDF is opened in the browser, so
// nothing is uploaded until the request is sent. Boxes are kept as fractions
// of the page (from the top left as displayed) and posted as JSON.

// Smallest box that still fits a signature with its two caption lines, in PDF points.
const MIN_W = 90;
const MIN_H = 36;
const DEFAULT_W = 160;
const DEFAULT_H = 62;
const COLOURS = ['#800000', '#175cd3', '#067647', '#b54708', '#6941c6', '#0e7090', '#c11574', '#3f621a'];

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

export function initFieldPlacement(form, pdfjsLib) {
    const dialog = form.closest('.eh-modal-dialog');
    const details = form.querySelector('[data-esign-step="details"]');
    const step = form.querySelector('[data-esign-step="place"]');
    const pagesEl = form.querySelector('[data-esign-place-pages]');
    const peopleEl = form.querySelector('[data-esign-place-people]');
    const hint = form.querySelector('[data-esign-place-status]');
    const output = form.querySelector('[data-esign-placements]');
    const errorEl = form.querySelector('[data-esign-create-error]');
    const fileInput = form.querySelector('input[name="document"]');
    const nextButton = form.querySelector('[data-esign-next]');

    let boxes = []; // { userId, page, x, y, w, h, el }
    let people = []; // { id, name, role, colour }
    let pages = []; // { number, el, canvas, base }
    let armed = null; // id of the person whose box the next tap adds
    let openedKey = null;
    let observer = null;

    const showError = (text) => {
        errorEl.textContent = text;
        errorEl.hidden = !text;
        if (text) errorEl.scrollIntoView({ block: 'nearest' });
    };

    const setStep = (name) => {
        details.hidden = name !== 'details';
        step.hidden = name !== 'place';
        form.querySelectorAll('[data-esign-footer]').forEach((el) => { el.hidden = el.dataset.esignFooter !== name; });
        dialog?.classList.toggle('es-placing-step', name === 'place');
    };

    const collectPeople = () => {
        const found = [];
        if (form.querySelector('[name="sign_myself"]')?.checked) {
            found.push({ id: form.dataset.selfId, name: 'You', role: 'Signer' });
        }
        form.querySelectorAll('[data-esign-people]').forEach((group) => {
            group.querySelectorAll('[data-esign-list] select').forEach((select) => {
                if (!select.value) return;
                found.push({ id: select.value, name: select.selectedOptions[0].dataset.name, role: group.dataset.roleLabel });
            });
        });
        return found.map((person, i) => ({ ...person, colour: COLOURS[i % COLOURS.length] }));
    };

    const personOf = (id) => people.find((person) => person.id === id);
    const hasBox = (person) => boxes.some((box) => box.userId === person.id);
    const nextWithoutBox = () => people.find((person) => !hasBox(person))?.id ?? null;

    const sync = () => {
        output.value = boxes.length
            ? JSON.stringify(boxes.map(({ userId, page, x, y, w, h }) => ({ user_id: Number(userId), page, x, y, w, h })))
            : '';
    };

    const renderPeople = () => {
        peopleEl.innerHTML = '';
        people.forEach((person) => {
            const mine = boxes.filter((box) => box.userId === person.id);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'es-place-person';
            button.style.setProperty('--es-colour', person.colour);
            button.setAttribute('aria-pressed', armed === person.id ? 'true' : 'false');
            const name = document.createElement('strong');
            name.textContent = person.name;
            const role = document.createElement('small');
            const on = [...new Set(mine.map((box) => box.page))].sort((a, b) => a - b);
            role.textContent = `${person.role} · ${mine.length
                ? `${mine.length} ${mine.length === 1 ? 'box' : 'boxes'}, page ${on.join(', ')}`
                : 'no box yet'}`;
            button.append(name, role);
            button.addEventListener('click', () => {
                armed = armed === person.id ? null : person.id;
                renderPeople();
            });
            peopleEl.appendChild(button);
        });

        const person = personOf(armed);
        pagesEl.classList.toggle('es-placing', Boolean(person));
        if (person) {
            hint.textContent = `Tap the page where ${person.name === 'You' ? 'you' : person.name} should sign.`;
            return;
        }
        const missing = people.filter((p) => !hasBox(p)).map((p) => (p.name === 'You' ? 'you' : p.name));
        hint.textContent = missing.length
            ? `No box for ${missing.join(', ')}. Anyone without a box chooses where to sign.`
            : 'Everyone has a signature box. To add another, select a person again.';
    };

    const pageOf = (box) => pages[box.page - 1];

    const position = (box) => {
        box.el.style.left = box.x * 100 + '%';
        box.el.style.top = box.y * 100 + '%';
        box.el.style.width = box.w * 100 + '%';
        box.el.style.height = box.h * 100 + '%';
    };

    const moveTo = (box, x, y) => {
        box.x = clamp(x, 0, 1 - box.w);
        box.y = clamp(y, 0, 1 - box.h);
        position(box);
        sync();
    };

    const resizeTo = (box, w, h) => {
        const { base } = pageOf(box);
        box.w = clamp(w, Math.min(MIN_W / base.width, 1 - box.x), 1 - box.x);
        box.h = clamp(h, Math.min(MIN_H / base.height, 1 - box.y), 1 - box.y);
        position(box);
        sync();
    };

    const removeBox = (box) => {
        box.el?.remove();
        boxes = boxes.filter((other) => other !== box);
        sync();
        renderPeople();
    };

    // Follows the pointer until it is released; `onMove` gets the distance in page fractions.
    const drag = (target, event, box, onMove) => {
        event.preventDefault();
        event.stopPropagation();
        target.setPointerCapture(event.pointerId);
        const rect = pageOf(box).el.getBoundingClientRect();
        const { clientX, clientY } = event;
        const move = (e) => onMove((e.clientX - clientX) / rect.width, (e.clientY - clientY) / rect.height);
        const up = () => {
            target.removeEventListener('pointermove', move);
            target.removeEventListener('pointerup', up);
            target.removeEventListener('pointercancel', up);
        };
        target.addEventListener('pointermove', move);
        target.addEventListener('pointerup', up);
        target.addEventListener('pointercancel', up);
    };

    const mountBox = (box) => {
        const person = personOf(box.userId);
        const el = document.createElement('div');
        el.className = 'es-field es-field-edit';
        el.style.setProperty('--es-colour', person.colour);
        el.tabIndex = 0;
        el.setAttribute('role', 'group');
        el.setAttribute('aria-label', `Signature box for ${person.name}, page ${box.page}. Arrow keys move it, Delete removes it.`);
        const label = document.createElement('span');
        label.className = 'es-field-label';
        const name = document.createElement('strong');
        name.textContent = person.name;
        const role = document.createElement('span');
        role.textContent = person.role;
        label.append(name, role);
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'es-stamp-remove';
        remove.setAttribute('aria-label', `Remove the signature box for ${person.name}`);
        remove.innerHTML = '<i class="fas fa-xmark" aria-hidden="true"></i>';
        const handle = document.createElement('span');
        handle.className = 'es-stamp-resize';
        handle.setAttribute('aria-hidden', 'true');
        el.append(label, remove, handle);
        box.el = el;
        pageOf(box).el.appendChild(el);
        position(box);

        remove.addEventListener('click', () => removeBox(box));
        el.addEventListener('pointerdown', (event) => {
            if (event.target.closest('.es-stamp-remove')) return;
            const { x, y } = box;
            drag(el, event, box, (dx, dy) => moveTo(box, x + dx, y + dy));
            el.focus({ preventScroll: true });
        });
        handle.addEventListener('pointerdown', (event) => {
            const { w, h } = box;
            drag(handle, event, box, (dx, dy) => resizeTo(box, w + dx, h + dy));
        });
        el.addEventListener('keydown', (event) => {
            if (event.target !== el) return;
            const by = event.shiftKey ? 0.05 : 0.01;
            const moves = { ArrowLeft: [-by, 0], ArrowRight: [by, 0], ArrowUp: [0, -by], ArrowDown: [0, by] };
            if (moves[event.key]) {
                event.preventDefault();
                moveTo(box, box.x + moves[event.key][0], box.y + moves[event.key][1]);
            } else if (event.key === 'Delete' || event.key === 'Backspace') {
                event.preventDefault();
                removeBox(box);
            }
        });
    };

    pagesEl.addEventListener('click', (event) => {
        const pageEl = event.target.closest('.es-page');
        if (!armed || !pageEl || event.target.closest('.es-field')) return;
        const page = pages[Number(pageEl.dataset.page) - 1];
        const rect = pageEl.getBoundingClientRect();
        const w = Math.min(0.9, DEFAULT_W / page.base.width);
        const h = Math.min(0.9, DEFAULT_H / page.base.height);
        const box = {
            userId: armed,
            page: page.number,
            x: clamp((event.clientX - rect.left) / rect.width - w / 2, 0, 1 - w),
            y: clamp((event.clientY - rect.top) / rect.height - h / 2, 0, 1 - h),
            w,
            h,
        };
        boxes.push(box);
        mountBox(box);
        armed = nextWithoutBox();
        sync();
        renderPeople();
    });

    const drawPage = async (pdf, page) => {
        const pdfPage = await pdf.getPage(page.number);
        const ratio = Math.min(2, window.devicePixelRatio || 1);
        const viewport = pdfPage.getViewport({ scale: (page.el.clientWidth / page.base.width) * ratio });
        page.canvas.width = Math.floor(viewport.width);
        page.canvas.height = Math.floor(viewport.height);
        await pdfPage.render({ canvasContext: page.canvas.getContext('2d'), viewport }).promise;
    };

    const openFile = async (file) => {
        observer?.disconnect();
        pages = [];
        pagesEl.innerHTML = '<p class="es-loading"><i class="fas fa-spinner fa-spin" aria-hidden="true"></i> Opening document…</p>';
        const pdf = await pdfjsLib.getDocument({ data: new Uint8Array(await file.arrayBuffer()) }).promise;
        const opened = [];
        for (let n = 1; n <= pdf.numPages; n++) {
            const base = (await pdf.getPage(n)).getViewport({ scale: 1 });
            const el = document.createElement('div');
            el.className = 'es-page es-page-fluid';
            el.dataset.page = String(n);
            el.style.aspectRatio = `${base.width} / ${base.height}`;
            const label = document.createElement('span');
            label.className = 'es-page-label';
            label.textContent = `Page ${n} of ${pdf.numPages}`;
            const canvas = document.createElement('canvas');
            el.append(label, canvas);
            opened.push({ number: n, el, canvas, base });
        }
        pages = opened;
        pagesEl.replaceChildren(...pages.map((page) => page.el));

        // Long documents: draw each page only when it is about to be seen.
        observer = new IntersectionObserver((entries, self) => {
            entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
                self.unobserve(entry.target);
                drawPage(pdf, opened[Number(entry.target.dataset.page) - 1]).catch(console.error);
            });
        }, { root: pagesEl, rootMargin: '600px 0px' });
        pages.forEach((page) => observer.observe(page.el));
    };

    const peopleProblem = () => {
        if (!people.some((person) => person.role !== 'Signer')) return 'Add at least one reviewer, approver or authoriser.';
        return new Set(people.map((person) => person.id)).size === people.length ? '' : 'Each person can only be added once.';
    };

    nextButton.addEventListener('click', async () => {
        showError('');
        if (!form.reportValidity()) return;
        const file = fileInput.files[0];
        people = collectPeople();
        const problem = file ? peopleProblem() : 'Choose the PDF to sign first.';
        if (problem) {
            showError(problem);
            return;
        }

        const key = [file.name, file.size, file.lastModified].join('|');
        const isNewFile = key !== openedKey;
        // Boxes belong to one file, and to people still on the list.
        boxes = isNewFile ? [] : boxes.filter((box) => personOf(box.userId));
        armed = null;
        sync();
        setStep('place');

        if (isNewFile) {
            openedKey = null;
            hint.textContent = '';
            peopleEl.innerHTML = '';
            nextButton.disabled = true;
            try {
                await openFile(file);
                openedKey = key;
            } catch (error) {
                console.error(error);
                setStep('details');
                showError(error?.name === 'PasswordException'
                    ? 'This PDF is password-protected. Choose an unprotected copy.'
                    : 'This PDF could not be opened. Check the file and try again.');
                return;
            } finally {
                nextButton.disabled = false;
            }
        }

        pagesEl.querySelectorAll('.es-field').forEach((el) => el.remove());
        boxes.forEach(mountBox);
        armed = nextWithoutBox();
        renderPeople();
    });

    form.querySelector('[data-esign-back]').addEventListener('click', () => setStep('details'));
    form.querySelector('[data-esign-skip]').addEventListener('click', () => { output.value = ''; });

    // Enter in a text box goes to the next step instead of sending straight away.
    details.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' || !event.target.matches('input:not([type="file"]):not([type="checkbox"])')) return;
        event.preventDefault();
        nextButton.click();
    });

    setStep('details');
}
