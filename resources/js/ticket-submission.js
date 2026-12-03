export const preventDuplicateSubmission = (form, page = window) => {
    let pending = false;
    const buttons = [...form.querySelectorAll('button[type="submit"]')];
    const initialDisabled = buttons.map((button) => button.disabled);
    form.addEventListener('submit', (event) => {
        if (pending) {
            event.preventDefault();
            return;
        }
        if (event.defaultPrevented) return;
        pending = true;
        form.setAttribute('aria-busy', 'true');
        buttons.forEach((button) => { button.disabled = true; });
    });
    page.addEventListener('pageshow', (event) => {
        if (!event.persisted) return;
        pending = false;
        form.removeAttribute('aria-busy');
        buttons.forEach((button, index) => { button.disabled = initialDisabled[index]; });
    });
};
