/*
 * "Thinking…" while AI prepares an answer.
 *
 * In a chat:  window.ehAiThinking(element, { label }) fills the element with moving dots,
 *             a message that changes as time passes, and the seconds so far. It stops by
 *             itself once the element is emptied or removed. Scripts that run before this
 *             file has loaded can add data-ai-thinking-box="label" to the element instead.
 * On a form:  <form data-ai-thinking="Reading your resume"> covers the page with the same
 *             message until the next page arrives. data-ai-thinking-when="action=screen"
 *             limits it to one choice in the form.
 */
const LATER = [
    [8, 'Still thinking…'],
    [20, 'Still working on it. Longer answers can take up to a minute…'],
    [60, 'This is taking longer than usual. Please keep this page open…'],
];

export function showThinking(host, { label = 'Thinking' } = {}) {
    const box = document.createElement('span');
    box.className = 'eh-thinking';
    box.innerHTML = '<span class="eh-thinking-dots" aria-hidden="true"><i></i><i></i><i></i></span><span role="status"></span><small aria-hidden="true"></small>';
    const [, text, clock] = box.children;
    host.replaceChildren(box);
    // Set after the box is on the page, so screen readers announce it.
    text.textContent = `${label}…`;

    const started = Date.now();
    const timer = setInterval(() => {
        if (!box.isConnected) {
            clearInterval(timer);
            return;
        }
        const seconds = Math.floor((Date.now() - started) / 1000);
        const step = LATER.filter(([after]) => seconds >= after).pop();
        if (step && text.textContent !== step[1]) text.textContent = step[1];
        clock.textContent = seconds >= 3 ? `${seconds}s` : '';
    }, 500);

    return () => {
        clearInterval(timer);
        box.remove();
    };
}

window.ehAiThinking = showThinking;

let cover = null;
const uncover = () => {
    cover?.remove();
    cover = null;
};

document.addEventListener('submit', (event) => {
    const form = event.target;
    // Forms on the page may cancel the submit first (a missing choice, a "no" to a question).
    if (event.defaultPrevented || !form.matches?.('form[data-ai-thinking]')) return;
    const [field, value] = (form.dataset.aiThinkingWhen || '').split('=');
    if (field && new FormData(form).get(field) !== value) return;
    if (cover) {
        event.preventDefault(); // already on its way: do not ask AI twice
        return;
    }
    cover = document.createElement('div');
    cover.className = 'eh-thinking-cover';
    const card = document.createElement('div');
    card.className = 'eh-thinking-card';
    const line = document.createElement('div');
    const note = document.createElement('p');
    note.textContent = 'The result opens here when it is ready.';
    card.append(line, note);
    cover.append(card);
    document.body.append(cover);
    showThinking(line, { label: form.dataset.aiThinking });
});

// Coming back with the browser's Back button must not show the old message.
window.addEventListener('pageshow', (event) => { if (event.persisted) uncover(); });

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-ai-thinking-box]').forEach((host) => showThinking(host, { label: host.dataset.aiThinkingBox || undefined }));
});
