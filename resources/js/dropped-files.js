// Files from a drag-and-drop or a folder picker, including everything inside
// dropped folders. Each item is { file, dir }, where dir is the folder path
// ("Reports/2026") or '' for a loose file.

const JUNK = /^(\.|~\$|thumbs\.db$|desktop\.ini$)/i;

export const hasFiles = (event) => [...(event.dataTransfer?.types || [])].includes('Files');

export const canPickFolder = () => 'webkitdirectory' in document.createElement('input');

const readAll = async (directory) => {
    const reader = directory.createReader();
    const entries = [];
    for (;;) {
        // readEntries returns at most 100 entries at a time.
        const batch = await new Promise((resolve, reject) => reader.readEntries(resolve, reject));
        if (!batch.length) return entries;
        entries.push(...batch);
    }
};

const walk = async (entry, dir, found) => {
    if (JUNK.test(entry.name)) return;
    if (entry.isFile) {
        found.push({ file: await new Promise((resolve, reject) => entry.file(resolve, reject)), dir });
        return;
    }
    const inside = dir ? `${dir}/${entry.name}` : entry.name;
    for (const child of await readAll(entry)) await walk(child, inside, found);
};

/** Call straight from the drop event: the browser empties dataTransfer right after it. */
export const droppedFiles = async (dataTransfer) => {
    const loose = [...dataTransfer.files].map((file) => ({ file, dir: '' }));
    const entries = [...(dataTransfer.items || [])].filter((i) => i.kind === 'file').map((i) => i.webkitGetAsEntry?.()).filter(Boolean);
    if (!entries.some((e) => e.isDirectory)) return loose;

    const found = [];
    for (const entry of entries) await walk(entry, '', found);
    return found;
};

/** Open the browser's folder picker; onPick gets the files inside the chosen folder. */
export const pickFolder = (onPick) => {
    const input = document.createElement('input');
    input.type = 'file';
    input.webkitdirectory = true;
    input.addEventListener('change', () => onPick([...input.files].map((file) => {
        const parts = (file.webkitRelativePath || file.name).split('/');
        return { file, dir: parts.slice(0, -1).join('/'), parts };
    }).filter(({ parts }) => !parts.some((p) => JUNK.test(p))).map(({ file, dir }) => ({ file, dir }))));
    input.click();
};

/** Make an element accept dropped files and folders. */
export const onFileDrop = (zone, handler) => {
    let depth = 0;
    const leave = () => { depth = 0; zone.classList.remove('is-dragover'); };
    zone.addEventListener('dragenter', (e) => { if (!hasFiles(e)) return; e.preventDefault(); depth++; zone.classList.add('is-dragover'); });
    zone.addEventListener('dragover', (e) => { if (hasFiles(e)) e.preventDefault(); });
    zone.addEventListener('dragleave', () => { if (--depth <= 0) leave(); });
    zone.addEventListener('drop', (e) => {
        if (!hasFiles(e)) return;
        e.preventDefault();
        leave();
        droppedFiles(e.dataTransfer).then(handler).catch((error) => {
            console.error(error);
            window.alert('Those files could not be read. Please choose them with the button instead.');
        });
    });
};

// A file dropped beside an upload box would otherwise open in the tab and lose the form.
['dragover', 'drop'].forEach((type) => document.addEventListener(type, (e) => {
    if (!hasFiles(e) || e.defaultPrevented) return;
    e.preventDefault();
    e.dataTransfer.dropEffect = 'none';
}));
