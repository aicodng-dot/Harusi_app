// "Guests added" confirmation: create the new guests' invitation cards in place (same
// authorized endpoint and batch size as the Guests page), then show "Share invitations".
const configEl = document.getElementById('ga-config');
const cfg = configEl ? JSON.parse(configEl.textContent) : null;
const button = document.querySelector('[data-ga-create]');

const fill = (text, map) => Object.entries(map).reduce((s, [k, v]) => s.split(k).join(String(v)), String(text));

document.getElementById('ga-heading')?.focus({ preventScroll: true });

if (cfg && button) {
    const progress = document.querySelector('[data-ga-progress]');
    const bar = document.querySelector('[data-ga-bar]');
    const text = document.querySelector('[data-ga-progress-text]');
    const error = document.querySelector('[data-ga-error]');
    let running = false;

    button.addEventListener('click', async () => {
        if (running) return;
        running = true;
        button.disabled = true;
        error.hidden = true;
        progress.hidden = false;
        const total = cfg.ids.length;
        let done = 0;
        let failed = 0;
        text.textContent = fill(cfg.i18n.creating, { __DONE__: 0, __TOTAL__: total });
        try {
            for (let i = 0; i < total; i += cfg.batch) {
                const response = await fetch(cfg.generate, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ guests: cfg.ids.slice(i, i + cfg.batch) }),
                });
                if (!response.ok) throw new Error(String(response.status));
                const data = await response.json();
                (data.results || []).forEach((r) => { if (!['generated', 'current'].includes(r.status)) failed += 1; });
                done = Math.min(total, i + cfg.batch);
                bar.value = done;
                text.textContent = fill(cfg.i18n.creating, { __DONE__: done, __TOTAL__: total });
            }
        } catch {
            error.textContent = cfg.i18n.network;
            error.hidden = false;
            button.disabled = false;
            running = false;
            return;
        }
        document.querySelector('[data-ga-cards]').hidden = true;
        const share = document.querySelector('[data-ga-share]');
        share.hidden = false;
        document.querySelector('[data-ga-ready]').hidden = false;
        if (failed > 0) {
            const note = document.createElement('p');
            note.className = 'ga-error';
            note.setAttribute('role', 'alert');
            note.textContent = fill(cfg.i18n.failed, { __COUNT__: failed });
            share.querySelector('h2').after(note);
        }
        share.querySelector('h2').focus();
    });
}
