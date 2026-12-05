const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');

const menu = document.querySelector('[data-menu]');
if (menu) {
    const nav = document.getElementById(menu.getAttribute('aria-controls'));
    const setOpen = (open) => {
        menu.setAttribute('aria-expanded', String(open));
        nav.classList.toggle('is-open', open);
    };
    document.documentElement.classList.add('has-menu');
    menu.hidden = false;
    menu.addEventListener('click', () => setOpen(menu.getAttribute('aria-expanded') === 'false'));
    nav.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => setOpen(false)));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.getAttribute('aria-expanded') === 'true') {
            setOpen(false);
            menu.focus();
        }
    });
}

document.querySelectorAll('.languages a').forEach((link) => {
    link.addEventListener('click', () => {
        if (location.hash) link.hash = location.hash;
    });
});

const gallery = document.querySelector('[data-gallery]');
if (gallery) {
    const count = document.querySelector('[data-gallery-count]');
    const cards = [...gallery.children];
    const updateControls = () => {
        const bounds = gallery.getBoundingClientRect();
        const visible = cards.filter(card => {
            const rect = card.getBoundingClientRect();
            const center = rect.left + rect.width / 2;
            return center >= bounds.left && center <= bounds.right;
        });
        if (!visible.length) return;
        const first = cards.indexOf(visible[0]) + 1;
        const last = cards.indexOf(visible[visible.length - 1]) + 1;
        const label = count.dataset.format.replace('__range__', first === last ? first : `${first}–${last}`);
        if (label !== count.textContent) count.textContent = label;
    };
    gallery.addEventListener('scroll', updateControls, { passive: true });
    if ('ResizeObserver' in window) new ResizeObserver(updateControls).observe(gallery);
    else window.addEventListener('resize', updateControls);
    updateControls();
    const move = (direction) => {
        const step = cards[1].offsetLeft - cards[0].offsetLeft;
        const perPage = Math.max(1, Math.floor(gallery.clientWidth / step));
        gallery.scrollBy({
            left: direction * step * perPage,
            behavior: reducedMotion.matches ? 'instant' : 'smooth',
        });
    };
    gallery.addEventListener('keydown', event => {
        if (event.target !== gallery || !['ArrowLeft', 'ArrowRight'].includes(event.key) || cards.length < 2) return;
        event.preventDefault();
        move(event.key === 'ArrowLeft' ? -1 : 1);
    });

    if (!reducedMotion.matches && 'IntersectionObserver' in window && cards.length > 1) {
        const stage = gallery.closest('.gallery-stage');
        const touchScreen = matchMedia('(hover: none), (pointer: coarse)');
        let inView = false;
        let pointerInside = false;
        let inspectingCard = false;
        let touched = false;
        let slideTimer;

        const pause = () => {
            clearTimeout(slideTimer);
            slideTimer = undefined;
        };
        const schedule = () => {
            pause();
            if (!inView || document.hidden || document.querySelector('[data-dialog]')?.open
                || inspectingCard || touched || (!touchScreen.matches && !pointerInside)) return;
            slideTimer = setTimeout(() => {
                const step = cards[1].offsetLeft - cards[0].offsetLeft;
                const next = gallery.scrollLeft + step;
                const end = gallery.scrollWidth - gallery.clientWidth;
                gallery.scrollTo({
                    left: next <= end ? next : gallery.scrollLeft < end - 2 ? end : 0,
                    behavior: 'smooth',
                });
                schedule();
            }, 5000);
        };

        new IntersectionObserver(([entry]) => {
            inView = entry.isIntersecting;
            if (!inView) touched = false;
            schedule();
        }, { threshold: .5 }).observe(stage);

        stage.addEventListener('pointerenter', () => {
            pointerInside = true;
            schedule();
        });
        stage.addEventListener('pointerleave', () => {
            pointerInside = false;
            inspectingCard = false;
            schedule();
        });
        gallery.addEventListener('pointerdown', () => {
            inspectingCard = true;
            schedule();
        });
        gallery.addEventListener('pointerup', () => {
            inspectingCard = false;
            schedule();
        });
        gallery.addEventListener('focusin', () => {
            inspectingCard = true;
            schedule();
        });
        gallery.addEventListener('focusout', event => {
            if (gallery.contains(event.relatedTarget)) return;
            inspectingCard = false;
            schedule();
        });
        gallery.addEventListener('touchstart', () => {
            touched = true;
            schedule();
        }, { passive: true });
        document.addEventListener('visibilitychange', schedule);
        document.querySelector('[data-dialog]')?.addEventListener('close', schedule);
    }
}

const dialog = document.querySelector('[data-dialog]');
if (dialog?.showModal) {
    const cards = [...document.querySelectorAll('[data-preview]')];
    const image = dialog.querySelector('[data-dialog-image]');
    const signup = dialog.querySelector('[data-dialog-signup]');
    const original = dialog.querySelector('[data-dialog-original]');
    const designInput = dialog.querySelector('[data-dialog-id]');
    const heading = dialog.querySelector('h2');
    let index = 0;
    let opener;

    const showCard = (position) => {
        index = (position + cards.length) % cards.length;
        const card = cards[index];
        heading.textContent = card.dataset.name;
        image.src = card.href;
        original.href = card.href;
        image.alt = card.dataset.category;
        if (signup) signup.href = card.dataset.signup;
        if (designInput) designInput.value = card.dataset.preview;
    };
    cards.forEach((card, position) => card.addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        opener = card;
        showCard(position);
        dialog.showModal();
    }));
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    dialog.querySelectorAll('[data-dialog-move]').forEach((button) => {
        button.addEventListener('click', () => showCard(index + Number(button.dataset.dialogMove)));
    });
    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
            event.preventDefault();
            showCard(index + (event.key === 'ArrowLeft' ? -1 : 1));
        }
    });
    dialog.addEventListener('click', (event) => {
        if (event.target !== dialog) return;
        const rect = dialog.getBoundingClientRect();
        if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
    });
    dialog.addEventListener('close', () => opener?.focus());
}

const toggle = document.querySelector('[data-demo-toggle]');
if (toggle) {
    const items = [...document.querySelectorAll('[data-feature]')];
    const label = toggle.querySelector('span');
    const art = document.querySelector('[data-demo-art]');
    const example = art.querySelector('[data-demo-example]');
    const screens = [...example.querySelectorAll('[data-demo-screen]')];
    const showCurrent = () => {
        items.forEach((item, index) => item.classList.toggle('is-current', index === selected));
        screens.forEach((screen, index) => { screen.hidden = index !== selected; });
        example.hidden = false;
        art.classList.toggle('is-editing', selected === 0);
    };
    let selected = 0;
    let timer;

    const stop = () => {
        clearInterval(timer);
        timer = undefined;
        toggle.setAttribute('aria-pressed', 'false');
        label.textContent = toggle.dataset.play;
    };
    const start = () => {
        if (timer) return;
        toggle.setAttribute('aria-pressed', 'true');
        label.textContent = toggle.dataset.pause;
        showCurrent();
        timer = setInterval(() => {
            selected = (selected + 1) % items.length;
            showCurrent();
            if (selected === items.length - 1) stop();
        }, 1450);
    };
    toggle.hidden = false;
    stop();
    toggle.addEventListener('click', () => {
        if (timer) {
            stop();
            return;
        }
        if (selected === items.length - 1) selected = 0;
        start();
    });
    document.querySelector('[data-watch]').addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (reducedMotion.matches) return;
        start();
    });
}

if ('IntersectionObserver' in window && !reducedMotion.matches) {
    const observer = new IntersectionObserver((entries) => {
        entries.filter((entry) => entry.isIntersecting).forEach(({ target }) => {
            target.classList.add('is-visible');
            observer.unobserve(target);
        });
    }, { threshold: .08 });
    document.querySelectorAll('[data-reveal]').forEach((section) => {
        section.classList.add('will-reveal');
        observer.observe(section);
    });
}

document.querySelectorAll('[data-panel-password]').forEach((togglePassword) => {
    togglePassword.hidden = false;
    togglePassword.addEventListener('click', () => {
        const field = document.getElementById(togglePassword.getAttribute('aria-controls'));
        const show = field.type === 'password';
        field.type = show ? 'text' : 'password';
        togglePassword.setAttribute('aria-pressed', String(show));
        togglePassword.setAttribute('aria-label', show ? togglePassword.dataset.hide : togglePassword.dataset.show);
    });
});
