// "Attach from" picker for every file input: this device, the staff document
// libraries, OneDrive and Google Drive (when configured), with a list of the
// chosen files and a Remove button for each.
//
// The native <input type="file"> stays in the form and is what gets submitted:
// files picked from a library or a cloud drive are downloaded in the browser and
// placed into the input with a DataTransfer, so no server code has to change.
//
// Files can also be dropped on the box. Inputs that take several files accept
// whole folders too; data-max-files limits how many.
//
// Inputs with their own upload UI are left alone: hidden inputs, invisible
// inputs, and [data-multi-file-input], [data-dl-upload-input], [data-no-attach-picker].

import { canPickFolder, onFileDrop, pickFolder } from './dropped-files';

const CONFIG = () => window.EH_ATTACH || {};
const SKIP = '[data-multi-file-input],[data-dl-upload-input],[data-no-attach-picker]';
const GOOGLE_EXPORTS = {
    'application/vnd.google-apps.document': ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', '.docx'],
    'application/vnd.google-apps.spreadsheet': ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', '.xlsx'],
    'application/vnd.google-apps.presentation': ['application/vnd.openxmlformats-officedocument.presentationml.presentation', '.pptx'],
    'application/vnd.google-apps.drawing': ['application/pdf', '.pdf'],
};
const MIME_BY_EXT = {
    pdf: 'application/pdf', doc: 'application/msword', docx: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    xls: 'application/vnd.ms-excel', xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', csv: 'text/csv',
    ppt: 'application/vnd.ms-powerpoint', pptx: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    png: 'image/png', jpg: 'image/jpeg', jpeg: 'image/jpeg', gif: 'image/gif', webp: 'image/webp', txt: 'text/plain', zip: 'application/zip',
    mp4: 'video/mp4', webm: 'video/webm', mp3: 'audio/mpeg',
};

const el = (tag, attrs = {}, html = '') => {
    const node = document.createElement(tag);
    Object.entries(attrs).forEach(([k, v]) => (v === false || v == null ? null : node.setAttribute(k, v === true ? '' : v)));
    if (html) node.innerHTML = html;
    return node;
};
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const sizeLabel = (b) => (b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB');
const extOf = (name) => (String(name).split('.').pop() || '').toLowerCase();

/** Does the file match the input's accept="" list? */
const accepts = (input, file) => {
    const accept = (input.getAttribute('accept') || '').split(',').map((s) => s.trim().toLowerCase()).filter(Boolean);
    if (!accept.length) return true;
    const name = file.name.toLowerCase();
    const type = (file.type || '').toLowerCase();
    return accept.some((rule) => (rule.startsWith('.') ? name.endsWith(rule)
        : rule.endsWith('/*') ? type.startsWith(rule.slice(0, -1)) : type === rule));
};

const rejectedText = (names) => `Not an accepted file type: ${names.slice(0, 5).join(', ')}${names.length > 5 ? ` and ${names.length - 5} more` : ''}.`;

const loadScript = (src) => new Promise((resolve, reject) => {
    if (document.querySelector(`script[src="${src}"]`)) { resolve(); return; }
    const s = el('script', { src, async: true });
    s.onload = resolve;
    s.onerror = () => reject(new Error('Could not load ' + src));
    document.head.appendChild(s);
});

/* ------------------------------------------------------------------ the widget */

class AttachField {
    constructor(input) {
        this.input = input;
        this.files = [...(input.files || [])];
        this.multiple = input.multiple;
        input.dataset.attachReady = '1';
        input.classList.add('fa-native');
        input.tabIndex = -1;
        input.setAttribute('aria-hidden', 'true');

        this.root = el('div', { class: 'fa-field' });
        input.parentNode.insertBefore(this.root, input);
        this.root.appendChild(input);

        const cfg = CONFIG();
        const sources = [['device', 'fa-laptop', 'This device']];
        if (this.multiple && canPickFolder()) sources.push(['folder', 'fa-folder-open', 'A folder']);
        if (cfg.library) sources.push(['library', 'fa-folder-tree', 'Document libraries']);
        if (cfg.onedrive) sources.push(['onedrive', 'fa-cloud', 'OneDrive']);
        if (cfg.google) sources.push(['google', 'fa-brands fa-google-drive', 'Google Drive']);

        this.bar = el('div', { class: 'fa-bar' });
        this.bar.appendChild(el('span', { class: 'fa-bar-label' }, this.multiple ? 'Attach files from:' : 'Attach a file from:'));
        sources.forEach(([key, icon, label]) => {
            const btn = el('button', { type: 'button', class: 'fa-source', 'data-source': key },
                `<i class="${icon.includes('fa-brands') ? icon : 'fas ' + icon}" aria-hidden="true"></i> ${label}`);
            btn.addEventListener('click', () => this.pick(key));
            this.bar.appendChild(btn);
        });
        this.bar.appendChild(el('span', { class: 'fa-drop-hint' }, this.multiple ? 'or drop files or a folder here' : 'or drop a file here'));
        onFileDrop(this.root, (items) => this.add(items.map((i) => i.file)));
        this.list = el('ul', { class: 'fa-list', 'aria-live': 'polite' });
        this.status = el('div', { class: 'fa-status', role: 'status' });
        this.root.append(this.bar, this.list, this.status);

        input.addEventListener('change', () => {
            if (this.syncing) return;
            // A native pick: add to (multiple) or replace (single) what is already chosen.
            const picked = [...input.files];
            const extra = this.choose(picked);
            this.apply(false);
            this.say(extra, extra ? 'error' : '');
        });
        input.form?.addEventListener('reset', () => setTimeout(() => { this.files = []; this.apply(false); }));
        this.render();
    }

    dedupe(files) {
        const seen = new Set();
        return files.filter((f) => { const k = f.name + '|' + f.size; if (seen.has(k)) return false; seen.add(k); return true; });
    }

    /** Add to (multiple) or replace (single) the chosen files; returns a message when some did not fit. */
    choose(files) {
        if (!this.multiple) {
            this.files = files.slice(0, 1);
            return files.length > 1 ? `Only one file can be attached here: ${files[0].name} was used.` : '';
        }
        const max = Number(this.input.dataset.maxFiles) || Infinity;
        const all = this.dedupe([...this.files, ...files]);
        this.files = all.slice(0, max);
        return all.length > max ? `Up to ${max} files can be attached: ${all.length - max} left out.` : '';
    }

    /** Push this.files into the real input and tell other scripts (previews etc.). */
    apply(notify = true) {
        const dt = new DataTransfer();
        this.files.forEach((f) => dt.items.add(f));
        this.syncing = true;
        this.input.files = dt.files;
        if (notify) this.input.dispatchEvent(new Event('change', { bubbles: true }));
        this.syncing = false;
        this.render();
    }

    add(files) {
        const ok = [];
        const rejected = [];
        files.forEach((f) => (accepts(this.input, f) ? ok.push(f) : rejected.push(f.name)));
        const notes = [];
        if (ok.length) {
            notes.push(this.choose(ok));
            this.apply(true);
        }
        if (rejected.length) notes.push(rejectedText(rejected));
        const text = notes.filter(Boolean).join(' ') || (files.length ? '' : 'No files were found there.');
        this.say(text, text ? 'error' : '');
    }

    remove(index) {
        this.files.splice(index, 1);
        this.apply(true);
    }

    render() {
        this.list.innerHTML = '';
        this.files.forEach((file, i) => {
            const li = el('li', {}, `<i class="fas fa-paperclip" aria-hidden="true"></i><span class="fa-name" title="${esc(file.name)}">${esc(file.name)}</span><small>${sizeLabel(file.size)}</small>`);
            const remove = el('button', { type: 'button', class: 'fa-remove', 'aria-label': `Remove ${file.name}` }, '<i class="fas fa-xmark" aria-hidden="true"></i> Remove');
            remove.addEventListener('click', () => this.remove(i));
            li.appendChild(remove);
            this.list.appendChild(li);
        });
        this.root.classList.toggle('has-files', this.files.length > 0);
    }

    say(text, tone = '') {
        this.status.textContent = text;
        this.status.className = 'fa-status' + (tone ? ' is-' + tone : '');
    }

    async pick(source) {
        try {
            if (source === 'device') { this.input.click(); return; }
            if (source === 'folder') { pickFolder((items) => this.add(items.map((i) => i.file))); return; }
            if (source === 'library') { new LibraryDialog(this).open(); return; }
            if (source === 'onedrive') { await this.pickOneDrive(); return; }
            if (source === 'google') { await this.pickGoogle(); }
        } catch (error) {
            console.error(error);
            this.say(error.message || 'Could not attach the file.', 'error');
        }
    }

    async download(url, name, options = {}) {
        this.say(`Downloading ${name}…`);
        const res = await fetch(url, { credentials: options.credentials || 'omit', headers: options.headers || {} });
        if (!res.ok) throw new Error(`Could not download ${name} (${res.status}).`);
        const blob = await res.blob();
        const type = blob.type && blob.type !== 'application/octet-stream' ? blob.type : (MIME_BY_EXT[extOf(name)] || 'application/octet-stream');
        this.say('');
        return new File([blob], name, { type, lastModified: Date.now() });
    }

    async pickOneDrive() {
        const cfg = CONFIG().onedrive;
        await loadScript('https://js.live.net/v7.2/OneDrive.js');
        await new Promise((resolve, reject) => {
            window.OneDrive.open({
                clientId: cfg.clientId,
                action: 'download',
                multiSelect: this.multiple,
                advanced: cfg.loginHint ? { redirectUri: cfg.redirectUri, loginHint: cfg.loginHint } : { redirectUri: cfg.redirectUri },
                success: async (result) => {
                    try {
                        const files = [];
                        for (const item of result.value || []) {
                            files.push(await this.download(item['@microsoft.graph.downloadUrl'], item.name));
                        }
                        this.add(files);
                        resolve();
                    } catch (e) { reject(e); }
                },
                cancel: () => resolve(),
                error: (e) => reject(new Error('OneDrive: ' + (e?.message || e?.errorCode || 'the picker failed'))),
            });
        });
    }

    async pickGoogle() {
        const cfg = CONFIG().google;
        await Promise.all([loadScript('https://apis.google.com/js/api.js'), loadScript('https://accounts.google.com/gsi/client')]);
        await new Promise((resolve) => window.gapi.load('picker', resolve));
        const token = await googleToken(cfg.clientId, cfg.loginHint);

        await new Promise((resolve, reject) => {
            const view = new window.google.picker.DocsView(window.google.picker.ViewId.DOCS).setIncludeFolders(true).setSelectFolderEnabled(false);
            const builder = new window.google.picker.PickerBuilder()
                .addView(view)
                .setOAuthToken(token)
                .setDeveloperKey(cfg.apiKey)
                .setOrigin(window.location.protocol + '//' + window.location.host)
                .setCallback(async (data) => {
                    const action = data[window.google.picker.Response.ACTION];
                    if (action === window.google.picker.Action.CANCEL) { resolve(); return; }
                    if (action !== window.google.picker.Action.PICKED) return;
                    try {
                        const files = [];
                        for (const doc of data[window.google.picker.Response.DOCUMENTS]) {
                            const id = doc[window.google.picker.Document.ID];
                            const mime = doc[window.google.picker.Document.MIME_TYPE];
                            let name = doc[window.google.picker.Document.NAME];
                            let url = `https://www.googleapis.com/drive/v3/files/${encodeURIComponent(id)}?alt=media&supportsAllDrives=true`;
                            if (GOOGLE_EXPORTS[mime]) {
                                const [exportMime, ext] = GOOGLE_EXPORTS[mime];
                                url = `https://www.googleapis.com/drive/v3/files/${encodeURIComponent(id)}/export?mimeType=${encodeURIComponent(exportMime)}`;
                                if (!name.toLowerCase().endsWith(ext)) name += ext;
                            }
                            files.push(await this.download(url, name, { headers: { Authorization: 'Bearer ' + token } }));
                        }
                        this.add(files);
                        resolve();
                    } catch (e) { reject(e); }
                });
            if (cfg.appId) builder.setAppId(cfg.appId);
            if (this.multiple) builder.enableFeature(window.google.picker.Feature.MULTISELECT_ENABLED);
            builder.build().setVisible(true);
        });
    }
}

let googleAccessToken = null;
const googleToken = (clientId, hint) => new Promise((resolve, reject) => {
    if (googleAccessToken && googleAccessToken.expires > Date.now()) { resolve(googleAccessToken.value); return; }
    const client = window.google.accounts.oauth2.initTokenClient({
        client_id: clientId,
        scope: 'https://www.googleapis.com/auth/drive.file',
        // Pre-select the Google account that uses the same email as this platform.
        ...(hint ? { hint } : {}),
        callback: (response) => {
            if (response.error) { reject(new Error('Google Drive: ' + response.error)); return; }
            googleAccessToken = { value: response.access_token, expires: Date.now() + (Number(response.expires_in || 3000) - 60) * 1000 };
            resolve(response.access_token);
        },
        error_callback: (e) => reject(new Error('Google Drive: ' + (e?.message || e?.type || 'sign-in was cancelled'))),
    });
    client.requestAccessToken({ prompt: googleAccessToken ? '' : 'consent' });
});

/* ------------------------------------------------------- document library dialog */

class LibraryDialog {
    constructor(field) {
        this.field = field;
        this.selected = new Map();
    }

    open() {
        this.backdrop = el('div', { class: 'fa-dialog-backdrop' });
        this.dialog = el('div', { class: 'fa-dialog', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Attach from document libraries' }, `
            <div class="fa-dialog-head">
                <strong><i class="fas fa-folder-tree" aria-hidden="true"></i> Document libraries</strong>
                <button type="button" class="fa-dialog-close" aria-label="Close"><i class="fas fa-xmark" aria-hidden="true"></i></button>
            </div>
            <form class="fa-dialog-search"><input type="search" placeholder="Search all libraries by file name" aria-label="Search files"><button class="btn btn-outline btn-sm">Search</button></form>
            <nav class="fa-crumbs" aria-label="Location"></nav>
            <div class="fa-dialog-body"><p class="fa-muted">Loading…</p></div>
            <div class="fa-dialog-foot">
                <span class="fa-picked"></span>
                <button type="button" class="btn btn-outline" data-cancel>Cancel</button>
                <button type="button" class="btn btn-primary" data-attach disabled><i class="fas fa-paperclip" aria-hidden="true"></i> Attach</button>
            </div>`);
        this.backdrop.appendChild(this.dialog);
        document.body.appendChild(this.backdrop);
        this.body = this.dialog.querySelector('.fa-dialog-body');
        this.crumbs = this.dialog.querySelector('.fa-crumbs');
        this.attachBtn = this.dialog.querySelector('[data-attach]');

        const close = () => this.close();
        this.dialog.querySelector('.fa-dialog-close').addEventListener('click', close);
        this.dialog.querySelector('[data-cancel]').addEventListener('click', close);
        this.backdrop.addEventListener('click', (e) => { if (e.target === this.backdrop) close(); });
        this.onKey = (e) => { if (e.key === 'Escape') close(); };
        document.addEventListener('keydown', this.onKey);
        this.dialog.querySelector('.fa-dialog-search').addEventListener('submit', (e) => {
            e.preventDefault();
            this.load({ q: this.dialog.querySelector('input[type=search]').value.trim() });
        });
        this.attachBtn.addEventListener('click', () => this.attach());
        this.load({});
        this.dialog.querySelector('input[type=search]').focus();
    }

    close() {
        document.removeEventListener('keydown', this.onKey);
        this.backdrop.remove();
    }

    async load(params) {
        this.body.innerHTML = '<p class="fa-muted">Loading…</p>';
        const url = new URL(CONFIG().library, window.location.origin);
        Object.entries(params).forEach(([k, v]) => (v ? url.searchParams.set(k, v) : null));
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!res.ok) throw new Error('Could not open this location (' + res.status + ').');
            this.show(await res.json(), params);
        } catch (e) {
            this.body.innerHTML = `<p class="fa-error">${esc(e.message)}</p>`;
        }
    }

    show(data, params) {
        this.crumbs.innerHTML = '';
        const home = el('button', { type: 'button' }, '<i class="fas fa-house" aria-hidden="true"></i> All libraries');
        home.addEventListener('click', () => this.load({}));
        this.crumbs.appendChild(home);
        (data.crumbs || []).forEach((c) => {
            const b = el('button', { type: 'button' }, esc(c.label));
            b.addEventListener('click', () => this.load({ site: c.site, folder: c.folder }));
            this.crumbs.append(el('span', { 'aria-hidden': 'true' }, '›'), b);
        });

        const rows = [];
        (data.sites || []).forEach((s) => rows.push(['site', s]));
        (data.folders || []).forEach((f) => rows.push(['folder', f]));
        this.body.innerHTML = '';
        if (data.sites?.length) this.body.appendChild(el('h4', {}, 'Libraries'));
        const list = el('ul', { class: 'fa-browse' });
        rows.forEach(([type, item]) => {
            const li = el('li');
            const b = el('button', { type: 'button', class: 'fa-browse-item' }, `<i class="fas ${type === 'site' ? 'fa-building' : 'fa-folder'}" aria-hidden="true"></i> ${esc(item.name)}`);
            b.addEventListener('click', () => this.load(type === 'site' ? { site: item.id } : { site: data.site.id, folder: item.id }));
            li.appendChild(b);
            list.appendChild(li);
        });
        if (rows.length) this.body.appendChild(list);

        if (data.heading) this.body.appendChild(el('h4', {}, esc(data.heading)));
        const files = el('ul', { class: 'fa-browse' });
        (data.files || []).forEach((f) => {
            const fake = { name: f.name, type: MIME_BY_EXT[f.extension] || '' };
            const allowed = accepts(this.field.input, fake);
            const id = 'fa-lib-' + f.id;
            const li = el('li', { class: allowed ? '' : 'is-disabled' }, `
                <label for="${id}" class="fa-browse-item">
                    <input id="${id}" type="${this.field.multiple ? 'checkbox' : 'radio'}" name="fa-lib-pick" ${allowed ? '' : 'disabled'} ${this.selected.has(f.id) ? 'checked' : ''}>
                    <i class="fas fa-file" aria-hidden="true"></i>
                    <span>${esc(f.name)}<small>${esc(f.location || '')} · ${esc(f.size_label)}${allowed ? '' : ' · not an accepted type here'}</small></span>
                </label>`);
            li.querySelector('input').addEventListener('change', (e) => {
                if (!this.field.multiple) this.selected.clear();
                if (e.target.checked) this.selected.set(f.id, f); else this.selected.delete(f.id);
                this.updateFoot();
            });
            files.appendChild(li);
        });
        if (data.files?.length) this.body.appendChild(files);
        if (!rows.length && !data.files?.length) {
            this.body.appendChild(el('p', { class: 'fa-muted' }, params.q ? 'No files match that name.' : 'This location is empty.'));
        }
        this.updateFoot();
    }

    updateFoot() {
        const n = this.selected.size;
        this.dialog.querySelector('.fa-picked').textContent = n ? `${n} file${n === 1 ? '' : 's'} selected` : '';
        this.attachBtn.disabled = n === 0;
    }

    async attach() {
        this.attachBtn.disabled = true;
        this.attachBtn.textContent = 'Attaching…';
        try {
            const files = [];
            for (const f of this.selected.values()) {
                files.push(await this.field.download(f.url, f.name, { credentials: 'same-origin' }));
            }
            this.field.add(files);
            this.close();
        } catch (e) {
            this.body.prepend(el('p', { class: 'fa-error' }, esc(e.message)));
            this.attachBtn.disabled = false;
            this.attachBtn.innerHTML = '<i class="fas fa-paperclip" aria-hidden="true"></i> Attach';
        }
    }
}

/* ------------------------- course file inputs: they keep their own list and checks */

const enhanceMulti = (input) => {
    if (input.dataset.dropReady || typeof DataTransfer === 'undefined') return;
    input.dataset.dropReady = '1';
    const note = el('div', { class: 'fa-status is-error', role: 'status' });
    const add = (items) => {
        if (input.disabled) return;
        const files = items.map((i) => i.file);
        const ok = files.filter((f) => accepts(input, f));
        const rejected = files.filter((f) => !accepts(input, f)).map((f) => f.name);
        note.textContent = rejected.length ? rejectedText(rejected) : '';
        if (!ok.length) return;
        const dt = new DataTransfer();
        (input.multiple ? ok : ok.slice(0, 1)).forEach((f) => dt.items.add(f));
        // The component adds a new pick to its earlier one; a single file is replaced.
        if (!input.multiple) input._mfiPrevious = null;
        input.files = dt.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const bar = el('div', { class: 'fa-bar' });
    if (input.multiple && canPickFolder()) {
        const button = el('button', { type: 'button', class: 'fa-source' }, '<i class="fas fa-folder-open" aria-hidden="true"></i> Add a folder');
        button.addEventListener('click', () => pickFolder(add));
        bar.appendChild(button);
    }
    bar.appendChild(el('span', { class: 'fa-drop-hint' }, input.multiple ? 'or drop files or a folder here' : 'or drop a file here'));
    input.after(bar, note);
    const zone = input.closest('.mfi') || input.parentNode;
    zone.classList.add('fa-dropzone');
    onFileDrop(zone, add);
};

/* --------------------------------------------------------------------- start up */

const eligible = (input) => {
    if (input.dataset.attachReady || input.matches(SKIP) || input.hidden || input.disabled) return false;
    const style = window.getComputedStyle(input);
    if (style.display === 'none' || style.visibility === 'hidden' || style.opacity === '0') return false;
    return typeof DataTransfer !== 'undefined';
};

const scan = (root = document) => root.querySelectorAll('input[type="file"]').forEach((input) => {
    if (input.matches('[data-multi-file-input]')) enhanceMulti(input);
    else if (eligible(input)) new AttachField(input);
});

document.addEventListener('DOMContentLoaded', () => {
    scan();
    new MutationObserver((mutations) => mutations.forEach((m) => m.addedNodes.forEach((node) => {
        if (node.nodeType !== 1) return;
        if (node.matches?.('input[type="file"]')) { if (eligible(node)) new AttachField(node); } else if (node.querySelector) scan(node);
    }))).observe(document.body, { childList: true, subtree: true });
});
