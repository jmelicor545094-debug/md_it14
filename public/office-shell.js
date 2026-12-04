/* Workspace tabs reveal commands. Commands keep their original URLs and form owners. */
document.querySelectorAll('[data-office-shell]').forEach(shell => {
    const main = shell.querySelector('main');
    const tabs = [...shell.querySelectorAll('[data-tab]')];
    const panels = [...shell.querySelectorAll('[data-panel]')];
    const current = panels.find(panel => !panel.hidden);
    const toggles = [...shell.querySelectorAll('[data-disclose]')];
    const toggleFor = id => toggles.find(button => button.dataset.disclose === id);
    const setDisclosure = (button, open) => {
        button.setAttribute('aria-expanded', String(open));
        document.getElementById(button.dataset.disclose).classList.toggle('open', open);
    };
    const choose = tab => {
        tabs.forEach(link => {
            const active = link === tab;
            link.classList.toggle('selected', active);
            link.setAttribute('aria-selected', String(active));
            link.tabIndex = active ? 0 : -1;
        });
        panels.forEach(panel => { panel.hidden = panel.dataset.panel !== tab.dataset.tab; });
        shell.querySelector('[data-section-name]').textContent = tab.textContent;
    };
    shell.classList.add('interactive');
    shell.querySelector('.office-tabs').setAttribute('role', 'tablist');
    panels.forEach(panel => panel.setAttribute('role', 'tabpanel'));
    tabs.forEach(tab => {
        tab.setAttribute('role', 'tab');
        tab.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            choose(tab);
            if (window.matchMedia('(max-width: 639px)').matches) {
                setDisclosure(toggleFor('filing-index'), false);
                setDisclosure(toggleFor('office-actions'), true);
                document.getElementById(tab.getAttribute('aria-controls')).querySelector('a').focus();
            }
        });
    });
    choose(tabs.find(tab => tab.classList.contains('selected')));
    toggles.forEach(button => button.addEventListener('click', () => {
        const open = button.getAttribute('aria-expanded') !== 'true';
        toggles.forEach(other => setDisclosure(other, open && other === button));
    }));
    shell.querySelector('.office-tools').addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            const open = toggles.find(button => button.getAttribute('aria-expanded') === 'true');
            if (open) { setDisclosure(open, false); open.focus(); }
            return;
        }
        const tab = event.target.closest('[data-tab]');
        const panel = event.target.closest('[data-panel]');
        if (!tab && !panel) return;
        const controls = tab ? tabs : [...panel.querySelectorAll('a,button')];
        const i = controls.indexOf(event.target.closest('a,button'));
        const positions = { ArrowRight: (i + 1) % controls.length, ArrowLeft: (i + controls.length - 1) % controls.length, Home: 0, End: controls.length - 1 };
        if (!(event.key in positions)) return;
        event.preventDefault();
        const next = controls[positions[event.key]];
        if (tab) choose(next);
        next.focus();
    });

    function addCommands(caption, commands) {
        if (!commands.length) return;
        const group = document.createElement('div');
        group.className = 'ribbon-group';
        const row = document.createElement('div');
        row.className = 'commands';
        for (const [control, icon] of commands) {
            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            const use = document.createElementNS(svg.namespaceURI, 'use');
            use.setAttribute('href', '#office-' + icon);
            svg.append(use);
            svg.setAttribute('aria-hidden', 'true');
            control.prepend(svg);
            row.append(control);
        }
        const label = document.createElement('small');
        label.textContent = caption;
        group.append(row, label);
        current.append(group);
    }
    const output = [...main.querySelectorAll('[data-print],a[href*="export=xlsx"]')];
    addCommands('Output', output.map(control => [control, control.matches('[data-print]') ? 'print' : 'out']));
    addCommands('Page actions', [...main.querySelectorAll('.page-header a.button')].map(link => [link, 'list']));

    function jump(label, target, icon) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = label;
        button.addEventListener('click', () => {
            target.scrollIntoView({ block: 'center' });
            if (!target.matches('input,select,button')) target.tabIndex = -1;
            target.focus({ preventScroll: true });
        });
        return [button, icon];
    }
    const search = main.querySelector('form.filter input[name=q]');
    if (search && search.form.method === 'get') {
        const form = search.form;
        const field = search.closest('label');
        if (field) {
            form.id ||= 'office-page-filter-form';
            const bar = shell.querySelector('.formula-bar');
            search.setAttribute('form', form.id);
            const submit = document.createElement('button');
            submit.type = 'submit';
            submit.setAttribute('form', form.id);
            submit.textContent = 'Search';
            bar.append(field, submit);
            bar.hidden = false;
            const filters = [...form.querySelectorAll('select,input:not([type=hidden])')];
            if (filters.length) addCommands('Filter', [jump('Filters', filters[0], 'filter')]);
        }
    }
    if (main.querySelector('[data-dashboard], .chart-table')) {
        const buttons = ['Table', 'Charts'].map(label => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.dataset.chartView = label.toLowerCase();
            return [button, label === 'Table' ? 'grid' : 'list'];
        });
        addCommands('View', buttons);
        window.medcareView(buttons.map(([button]) => button), main);
    }
});
