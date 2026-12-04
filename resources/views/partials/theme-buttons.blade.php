<div class="modes" role="group" aria-label="Color theme">
            @foreach(['Dark' => 'M19 15a8 8 0 0 1-10-10 8 8 0 1 0 10 10z', 'Auto' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18z M12 3v18', 'Light' => 'M16 12a4 4 0 1 1-8 0 4 4 0 1 1 8 0z M12 1v3 M12 20v3 M1 12h3 M20 12h3 M4 4l2 2 M18 18l2 2 M4 20l2-2 M18 6l2-2'] as $mode => $icon)
                <button type="button" data-theme-choice="{{ strtolower($mode) }}" aria-label="{{ $mode }}" aria-pressed="{{ $mode === 'Auto' ? 'true' : 'false' }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}"/></svg>
                </button>
            @endforeach
        </div>
