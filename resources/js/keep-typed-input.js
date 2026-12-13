// Livewire schreibt beim Start den Serverstand in alle wire:model-Felder. Wer schneller tippt oder klickt,
// als die Skripte laden, verlöre seine Eingabe. Ein kleines Inline-Skript im <head> (layouts/site.blade.php)
// sammelt in window.stvcTouched die Felder, an denen der Nutzer tatsächlich etwas geändert hat; wir tragen deren Wert nach
// dem Start samt input/change-Ereignis wieder ein. Unberührte Felder (auch Selects ohne selected-Attribut)
// bleiben beim Serverstand.
// Ausgenommen: Dateifelder, versteckte Felder, Honeypots (aria-hidden/tabindex -1) und der Editor.

const SELECTOR = 'input[wire\\:model], textarea[wire\\:model], select[wire\\:model]';
const touched = window.stvcTouched ?? new Set();

function isRestorable(field) {
    return field instanceof Element
        && field.matches(SELECTOR)
        && !field.matches('input[type="file"], input[type="hidden"]')
        && field.tabIndex !== -1
        && !field.closest('[aria-hidden="true"], .fi-fo-rich-editor');
}

document.addEventListener('livewire:init', () => {
    const typed = [...touched].filter((field) => isRestorable(field) && field.isConnected).map((field) => ({
        field,
        value: field.value,
        checked: field.checked,
    }));
    touched.clear();

    if (typed.length === 0) {
        return;
    }

    document.addEventListener('livewire:initialized', () => typed.forEach(({ field, value, checked }) => {
        if (field.matches('input[type="checkbox"], input[type="radio"]')) {
            field.checked = checked;
            field.dispatchEvent(new Event('change', { bubbles: true }));

            return;
        }

        field.value = value;
        field.dispatchEvent(new Event(field instanceof HTMLSelectElement ? 'change' : 'input', { bubbles: true }));
    }), { once: true });
}, { once: true });
