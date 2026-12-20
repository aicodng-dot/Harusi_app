// Workflow 02 customer workspace: option menus, busy submit buttons, delete confirmation.

const menus = [...document.querySelectorAll('[data-cx-menu]')];
const closeAll = (except) => menus.forEach((button) => {
    if (button === except) return;
    button.setAttribute('aria-expanded', 'false');
    document.getElementById(button.getAttribute('aria-controls'))?.setAttribute('hidden', '');
});

menus.forEach((button) => {
    const list = document.getElementById(button.getAttribute('aria-controls'));
    if (!list) return;
    button.addEventListener('click', (event) => {
        event.preventDefault();
        event.stopPropagation();
        const open = button.getAttribute('aria-expanded') !== 'true';
        closeAll(button);
        button.setAttribute('aria-expanded', String(open));
        list.toggleAttribute('hidden', !open);
        if (open) list.querySelector('a, button')?.focus();
    });
    list.addEventListener('keydown', (event) => {
        const items = [...list.querySelectorAll('a, button')];
        const index = items.indexOf(document.activeElement);
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            items[(index + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length]?.focus();
        }
    });
});

document.addEventListener('click', (event) => {
    if (!event.target.closest('.cx-menu-list')) closeAll(null);
});
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    const open = menus.find((button) => button.getAttribute('aria-expanded') === 'true');
    closeAll(null);
    open?.focus();
});

// One submission at a time: the button shows progress and repeated taps are ignored.
document.querySelectorAll('[data-cx-form]').forEach((form) => {
    const button = form.querySelector('[data-cx-submit]');
    const label = form.querySelector('[data-cx-submit-label]');
    const idle = label?.textContent;
    form.addEventListener('submit', (event) => {
        if (form.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }
        form.dataset.submitting = 'true';
        if (button) {
            button.setAttribute('aria-busy', 'true');
            if (label && form.dataset.busyLabel) label.textContent = form.dataset.busyLabel;
        }
    });
    // Coming back through the browser history must not leave the button stuck.
    window.addEventListener('pageshow', () => {
        form.dataset.submitting = 'false';
        button?.removeAttribute('aria-busy');
        if (label && idle) label.textContent = idle;
    });
});

document.querySelectorAll('[data-cx-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.cxConfirm)) event.preventDefault();
    });
});

// Workflow 03 guests: pass type shows its allowance; only Special asks for a number of entries.
document.querySelectorAll('[data-gb-pass]').forEach((select) => {
    const form = select.closest('form');
    const entries = form?.querySelector('[data-gb-entries]');
    const input = entries?.querySelector('input');
    const sync = () => {
        form.querySelectorAll('[data-gb-pass-card]').forEach((card) => card.toggleAttribute('hidden', card.dataset.gbPassCard !== select.value));
        const special = select.value === 'special';
        entries?.toggleAttribute('hidden', !special);
        if (input) {
            input.disabled = !special;
            if (special && (Number(input.value) || 0) < Number(input.min)) input.value = input.min;
        }
    };
    select.addEventListener('change', sync);
    sync();
});

document.querySelectorAll('[data-gb-step]').forEach((button) => {
    button.addEventListener('click', () => {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        if (!input || input.disabled) return;
        const next = (Number(input.value) || Number(input.min)) + Number(button.dataset.gbStep);
        input.value = String(Math.min(Number(input.max), Math.max(Number(input.min), next)));
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
});

document.querySelectorAll('.gb-file-input').forEach((input) => {
    const label = document.querySelector('[data-gb-file-name]');
    input.addEventListener('change', () => {
        const name = input.files?.[0]?.name;
        if (label && name) label.textContent = label.dataset.template.replace('__NAME__', name);
    });
});

// Import confirmation: the button says how many guests will be imported.
document.querySelectorAll('[data-gb-confirm]').forEach((form) => {
    const box = form.querySelector('[data-gb-include]');
    const label = form.querySelector('[data-gb-confirm-label]');
    if (!box || !label) return;
    const ready = Number(form.dataset.ready);
    const possible = Number(form.dataset.possible);
    box.addEventListener('change', () => {
        const count = box.checked ? ready + possible : (ready || possible);
        label.textContent = count === 1 ? form.dataset.labelOne : form.dataset.labelMany.replace('__COUNT__', count.toLocaleString());
    });
});
