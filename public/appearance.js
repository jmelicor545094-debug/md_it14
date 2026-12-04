/* Storage is optional in private and restricted browsing contexts. */
(() => {
    const root = document.documentElement;
    const system = matchMedia('(prefers-color-scheme: dark)');
    const buttons = document.querySelectorAll('button[data-theme-choice]');
    function apply(choice) {
        root.dataset.themeChoice = choice;
        root.dataset.theme = choice === 'auto' ? (system.matches ? 'dark' : 'light') : choice;
        buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.themeChoice === choice)));
    }
    apply(root.dataset.themeChoice || 'auto');
    system.addEventListener('change', () => apply(root.dataset.themeChoice));
    buttons.forEach(button => button.addEventListener('click', () => {
        const choice = button.dataset.themeChoice;
        apply(choice);
        try { localStorage.setItem('medcare-theme', choice); } catch {}
    }));
})();

window.medcareView = (buttons, main) => {
    function apply(view) {
        main.dataset.chartView = view;
        buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.chartView === view)));
    }
    let view = 'charts';
    try { if (sessionStorage.getItem('medcare-view') === 'table') view = 'table'; } catch {}
    apply(view);
    buttons.forEach(button => button.addEventListener('click', () => {
        apply(button.dataset.chartView);
        try { sessionStorage.setItem('medcare-view', button.dataset.chartView); } catch {}
    }));
};
