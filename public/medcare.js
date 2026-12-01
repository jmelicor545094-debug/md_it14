document.querySelectorAll('form[data-confirm]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (!window.confirm(form.dataset.confirm)) event.preventDefault();
    });
});

document.querySelectorAll('[data-print]').forEach((button) => {
    button.addEventListener('click', () => window.print());
});

document.querySelectorAll('[data-line-form]').forEach((form) => {
    const list = form.querySelector('[data-lines]');
    const template = form.querySelector('template');
    const add = form.querySelector('[data-add-line]');
    let nextIndex = Math.max(-1, ...Array.from(list.children, (row) => Number(row.dataset.line))) + 1;

    function syncRows() {
        const rows = list.querySelectorAll('[data-line]');
        rows.forEach((row) => {
            row.querySelector('[data-remove-line]').disabled = rows.length === 1;
            const date = row.querySelector('input[data-expiry]');
            if (!date) return;
            const item = row.querySelector('select').selectedOptions[0];
            const expires = item?.dataset.expiry === '1';
            date.required = expires;
            date.disabled = !expires;
            if (!expires) date.value = '';
        });
        add.disabled = rows.length >= 30;
    }

    add.addEventListener('click', () => {
        if (list.children.length >= 30) return;
        const row = template.content.querySelector('[data-line]').cloneNode(true);
        row.dataset.line = nextIndex;
        row.querySelectorAll('[name]').forEach((field) => {
            field.name = field.name.replace('INDEX', nextIndex);
        });
        nextIndex++;
        list.append(row);
        syncRows();
        row.querySelector('select').focus();
    });

    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-remove-line]');
        if (!button || list.children.length < 2) return;
        button.closest('[data-line]').remove();
        syncRows();
        add.focus();
    });

    list.addEventListener('change', syncRows);
    syncRows();
});
