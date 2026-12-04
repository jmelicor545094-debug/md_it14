<script>
    (() => {
        let choice = 'auto';
        try { choice = localStorage.getItem('medcare-theme') || 'auto'; } catch {}
        if (!['dark','light','auto'].includes(choice)) choice = 'auto';
        document.documentElement.dataset.themeChoice = choice;
        document.documentElement.dataset.theme = choice === 'auto'
            ? (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : choice;
    })();
</script>
<link rel="icon" type="image/svg+xml" href="{{ asset('images/davao-medcare-mark.svg') }}">
<script src="{{ asset('appearance.js') }}" defer></script>
