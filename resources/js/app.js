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

function bindCategoryFocus() {
    document.querySelectorAll('[data-category-scope]').forEach((scope) => {
        if (!(scope instanceof HTMLElement) || scope.dataset.catBound === '1') {
            return;
        }
        scope.dataset.catBound = '1';

        const cards = Array.from(scope.querySelectorAll('[data-cat-card]'));
        const rows = Array.from(scope.querySelectorAll('[data-cat-row]'));
        const segs = Array.from(scope.querySelectorAll('[data-cat-seg]'));

        const clear = () => {
            scope.classList.remove('has-cat-focus');
            cards.forEach((el) => el.classList.remove('is-active'));
            rows.forEach((el) => el.classList.remove('is-active'));
            segs.forEach((el) => el.classList.remove('is-active'));
        };

        const highlight = (catKey, focusedCard = null) => {
            if (!catKey) {
                clear();
                return;
            }
            scope.classList.add('has-cat-focus');
            cards.forEach((el) => {
                const match = focusedCard ? el === focusedCard : el.getAttribute('data-cat-card') === catKey;
                el.classList.toggle('is-active', match);
            });
            rows.forEach((el) => {
                const match = el.getAttribute('data-cat-row') === catKey;
                el.classList.toggle('is-active', match);
                if (match && focusedCard) {
                    el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                }
            });
            segs.forEach((el) => {
                el.classList.toggle('is-active', el.getAttribute('data-cat-seg') === catKey);
            });
        };

        cards.forEach((card) => {
            const catKey = card.getAttribute('data-cat-card');
            card.addEventListener('pointerenter', () => highlight(catKey, card));
            card.addEventListener('pointerleave', clear);
            card.addEventListener('focus', () => highlight(catKey, card));
            card.addEventListener('blur', clear);
        });

        rows.forEach((row) => {
            const catKey = row.getAttribute('data-cat-row');
            row.addEventListener('pointerenter', () => highlight(catKey));
            row.addEventListener('pointerleave', clear);
            row.addEventListener('focus', () => highlight(catKey));
            row.addEventListener('blur', clear);
        });

        segs.forEach((seg) => {
            const catKey = seg.getAttribute('data-cat-seg');
            seg.addEventListener('pointerenter', () => highlight(catKey));
            seg.addEventListener('pointerleave', clear);
        });
    });
}

document.addEventListener('DOMContentLoaded', bindCategoryFocus);
document.addEventListener('livewire:navigated', bindCategoryFocus);
bindCategoryFocus();
