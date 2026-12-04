document.addEventListener('change', (event) => {
    const target = event.target;
    if (!(target instanceof HTMLElement)) {
        return;
    }

    const form = target.closest('form[data-auto-submit="true"]');
    if (form instanceof HTMLFormElement && form.checkValidity()) {
        form.submit();
    }
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter') {
        return;
    }

    const target = event.target;
    if (!(target instanceof HTMLInputElement)) {
        return;
    }

    const form = target.closest('form[data-auto-submit="true"]');
    if (form instanceof HTMLFormElement && form.checkValidity()) {
        event.preventDefault();
        form.submit();
    }
});
