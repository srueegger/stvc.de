// Livewire schreibt beim Start den Serverstand in alle wire:model-Felder. Wer schneller tippt, als die
// Skripte laden, verlöre seine Eingabe. Vor dem Start merken wir uns Felder, deren Wert vom ausgelieferten
// Wert (defaultValue) abweicht, und tragen sie danach samt input-Ereignis wieder ein.
// Ausgenommen: Dateifelder, versteckte Felder, Honeypots (aria-hidden/tabindex -1) und der Editor.

const SELECTOR = 'input[wire\\:model], textarea[wire\\:model], select[wire\\:model]';

function isTypedField(field) {
    if (field.matches('input[type="file"], input[type="hidden"], input[type="checkbox"], input[type="radio"]')) {
        return false;
    }
    if (field.tabIndex === -1 || field.closest('[aria-hidden="true"], .fi-fo-rich-editor')) {
        return false;
    }
    if (field instanceof HTMLSelectElement) {
        return [...field.options].some((option) => option.selected !== option.defaultSelected);
    }

    return field.value !== field.defaultValue;
}

document.addEventListener('livewire:init', () => {
    const typed = [...document.querySelectorAll(SELECTOR)]
        .filter(isTypedField)
        .map((field) => [field, field.value]);

    if (typed.length === 0) {
        return;
    }

    document.addEventListener('livewire:initialized', () => typed.forEach(([field, value]) => {
        field.value = value;
        field.dispatchEvent(new Event(field instanceof HTMLSelectElement ? 'change' : 'input', { bubbles: true }));
    }), { once: true });
}, { once: true });
