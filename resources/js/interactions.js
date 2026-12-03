document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const message = form.dataset.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

document.addEventListener('change', (event) => {
    const target = event.target;
    if (target instanceof HTMLElement && target.matches('[data-auto-submit]')) {
        const form = target.closest('form');
        if (form) {
            form.submit();
        }
    }
});

document.addEventListener('input', (event) => {
    const target = event.target;
    if (target instanceof HTMLInputElement && target.hasAttribute('data-only-letters')) {
        target.value = target.value.replace(/[^\p{L}\s]/gu, '');
    }
});
