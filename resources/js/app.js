// Theme-Umschalter und Menü-Button (ohne Framework). Das Inline-Skript im <head>
// setzt data-theme aus localStorage['stvc-theme'] und die Klasse "js" schon vorher.

const STORAGE_KEY = 'stvc-theme';
const root = document.documentElement;

function currentTheme() {
    const explicit = root.getAttribute('data-theme');
    if (explicit === 'light' || explicit === 'dark') {
        return explicit;
    }

    return window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
}

function initThemeToggle(button) {
    const render = () => {
        const dark = currentTheme() === 'dark';
        button.querySelector('[data-theme-text]').textContent = dark ? 'Hell' : 'Dunkel';
        button.setAttribute('aria-label', dark ? 'Zum hellen Modus wechseln' : 'Zum dunklen Modus wechseln');
        button.querySelector('[data-icon="sun"]')?.toggleAttribute('hidden', !dark);
        button.querySelector('[data-icon="moon"]')?.toggleAttribute('hidden', dark);
    };

    button.addEventListener('click', () => {
        const next = currentTheme() === 'dark' ? 'light' : 'dark';
        root.setAttribute('data-theme', next);
        try {
            localStorage.setItem(STORAGE_KEY, next);
        } catch {
            // Ohne Speicher gilt die Wahl nur für diese Seite.
        }
        render();
    });

    window.matchMedia('(prefers-color-scheme: light)').addEventListener('change', render);
    render();
    button.hidden = false;
}

function initMenuButton(button) {
    const menu = document.getElementById(button.getAttribute('aria-controls'));
    if (!menu) {
        return;
    }

    const setOpen = (open) => {
        button.setAttribute('aria-expanded', open ? 'true' : 'false');
        menu.classList.toggle('is-open', open);
    };

    button.addEventListener('click', () => setOpen(button.getAttribute('aria-expanded') !== 'true'));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && button.getAttribute('aria-expanded') === 'true') {
            setOpen(false);
            button.focus();
        }
    });
    setOpen(false);
}

document.querySelectorAll('[data-theme-toggle]').forEach(initThemeToggle);
document.querySelectorAll('[data-menu-button]').forEach(initMenuButton);


import './keep-typed-input.js';
