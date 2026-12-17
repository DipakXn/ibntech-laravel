<div
    id="site-search-modal"
    class="site-search-modal"
    hidden
    role="dialog"
    aria-modal="true"
    aria-labelledby="site-search-title"
    data-search-url="{{ route('site-search') }}"
>
    <button type="button" class="site-search-modal__backdrop" data-site-search-close tabindex="-1" aria-label="Close search"></button>

    <div class="site-search-modal__panel">
        <h2 id="site-search-title" class="site-search-sr">Website-wide search</h2>
        <div class="site-search-modal__accent" aria-hidden="true"></div>

        <div class="site-search-modal__bar" role="search">
            <span class="site-search-modal__icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m1.85-5.15a7 7 0 11-14 0 7 7 0 0114 0z" />
                </svg>
            </span>
            <label class="site-search-sr" for="modal-site-search">Search the website</label>
            <input
                id="modal-site-search"
                class="site-search-modal__input"
                type="text"
                autocomplete="off"
                autocorrect="off"
                spellcheck="false"
                placeholder="Search Blogs, Articles, Case Studies, White Papers, Industries & Pages..."
                data-site-search-input="modal"
            >
            <button type="button" class="site-search-modal__clear" data-site-search-clear="modal" hidden aria-label="Clear search query">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
            <button type="button" class="site-search-modal__close" data-site-search-close>
                <span class="site-search-modal__esc">ESC</span>
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
                <span class="site-search-sr">Close search</span>
            </button>
        </div>

        <div class="site-search-modal__results" data-site-search-results="modal"></div>

        <div class="site-search-modal__footer">
            <div class="site-search-modal__keys">
                <span><kbd>↑</kbd><kbd>↓</kbd> navigate</span>
                <span><kbd>Enter</kbd> open</span>
                <span class="site-search-modal__key-esc"><kbd>Esc</kbd> close</span>
            </div>
            <div data-site-search-count="modal">Showing published resources across IBN Tech</div>
        </div>
    </div>
</div>
