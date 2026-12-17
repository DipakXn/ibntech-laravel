const DESKTOP_QUERY = '(min-width: 992px)';
const FALLBACK_POPULAR = [
    'VAPT Audit',
    'ISO 27001',
    'SOC Services',
    'Cloud Migration',
    'Accounts Payable',
    'Hedge Fund BPO',
];

const CATEGORY_ICONS = {
    Blogs: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>',
    Articles: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>',
    'Case Studies': '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>',
    'White Papers': '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>',
    Industries: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>',
    Pages: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z"/></svg>',
};

const surfaces = {
    modal: { query: '', results: [], selected: 0, request: 0, timer: 0 },
    drawer: { query: '', results: [], selected: 0, request: 0, timer: 0 },
};

let previouslyFocused = null;

const isDesktop = () => window.matchMedia(DESKTOP_QUERY).matches;

const isContactOpen = () => document.documentElement.classList.contains('contact-modal-open');

const modal = () => document.getElementById('site-search-modal');

const drawerNav = () => document.getElementById('navbarNav');

const inputFor = (surface) => document.querySelector(`[data-site-search-input="${surface}"]`);

const resultsFor = (surface) => document.querySelector(`[data-site-search-results="${surface}"]`);

const clearButtonFor = (surface) => document.querySelector(`[data-site-search-clear="${surface}"]`);

const isModalOpen = () => {
    const dialog = modal();

    return Boolean(dialog && !dialog.hidden);
};

const isDrawerSearching = () => Boolean(drawerNav()?.classList.contains('is-searching'));

const isTypingElsewhere = () => {
    const active = document.activeElement;

    if (!active) {
        return false;
    }

    if (active.closest('#site-search-modal, .site-search-drawer')) {
        return false;
    }

    const tag = active.tagName.toLowerCase();

    return tag === 'input' || tag === 'textarea' || active.isContentEditable;
};

const categoryClass = (category) => category.toLowerCase().replace(/\s+/g, '-');

const highlightInto = (node, text, query) => {
    const value = String(text ?? '');
    const words = query.trim().split(/\s+/).filter(Boolean).map((word) => word.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));

    if (words.length === 0) {
        node.append(document.createTextNode(value));

        return;
    }

    const pattern = new RegExp(`(${words.join('|')})`, 'gi');
    let last = 0;

    for (const match of value.matchAll(pattern)) {
        const index = match.index ?? 0;

        if (index > last) {
            node.append(document.createTextNode(value.slice(last, index)));
        }

        const mark = document.createElement('mark');
        mark.textContent = match[0];
        node.append(mark);
        last = index + match[0].length;
    }

    if (last < value.length) {
        node.append(document.createTextNode(value.slice(last)));
    }
};

const countLabel = (query, total) => {
    if (total === 0) {
        return '0 matching resources';
    }

    const noun = total === 1 ? 'resource' : 'resources';

    return query.trim() ? `${total} matching ${noun}` : `${total} ${noun} available`;
};

const paintSelection = (container, selected) => {
    container.querySelectorAll('[data-result-index]').forEach((row) => {
        row.classList.toggle('is-selected', Number(row.dataset.resultIndex) === selected);
    });
};

const render = (surface) => {
    const container = resultsFor(surface);
    const state = surfaces[surface];

    if (!container) {
        return;
    }

    const query = state.query;
    const hasQuery = query.trim().length > 0;
    const items = state.results;
    container.replaceChildren();

    const clearButton = clearButtonFor(surface);

    if (clearButton && surface === 'modal') {
        clearButton.hidden = !hasQuery;
    }

    if (!hasQuery) {
        const topics = document.createElement('div');
        topics.className = 'site-search-topics';
        const label = document.createElement('div');
        label.className = 'site-search-topics__label';
        label.textContent = 'Quick Searches & Popular Topics';
        const list = document.createElement('div');
        list.className = 'site-search-topics__list';

        (state.popular || FALLBACK_POPULAR).forEach((topic) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'site-search-chip';
            button.dataset.searchTopic = topic;
            button.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>';
            const text = document.createElement('span');
            text.textContent = topic;
            button.append(text);
            list.append(button);
        });

        topics.append(label, list);
        container.append(topics);
    }

    if (hasQuery && items.length === 0) {
        const empty = document.createElement('div');
        empty.className = 'site-search-empty';
        const title = document.createElement('strong');
        title.textContent = `No matching results found for "${query}"`;
        const note = document.createElement('p');
        note.append('Try searching for broader keywords like ');
        ['Cybersecurity', 'Cloud'].forEach((topic, index) => {
            if (index === 1) {
                note.append(' or ');
            }

            const button = document.createElement('button');
            button.type = 'button';
            button.dataset.searchTopic = topic;
            button.textContent = topic;
            note.append(button);
        });
        note.append('.');
        empty.append(title, note);
        container.append(empty);
    } else if (items.length > 0) {
        const heading = document.createElement('div');
        heading.className = 'site-search-label';
        heading.textContent = hasQuery ? `Matching Results (${items.length})` : 'Featured & Recent Publications';
        container.append(heading);

        items.forEach((item, index) => {
            const link = document.createElement('a');
            link.className = 'site-search-hit';
            link.href = item.url;
            link.dataset.resultIndex = String(index);

            if (index === state.selected) {
                link.classList.add('is-selected');
            }

            const badge = document.createElement('span');
            const key = categoryClass(item.category || 'Pages');
            badge.className = `site-search-hit__badge site-search-hit__badge--${key}`;
            badge.innerHTML = CATEGORY_ICONS[item.category] || CATEGORY_ICONS.Pages;

            const body = document.createElement('span');
            body.className = 'site-search-hit__body';

            const topline = document.createElement('span');
            topline.className = 'site-search-hit__topline';
            const title = document.createElement('span');
            title.className = 'site-search-hit__title';
            highlightInto(title, item.title, query);
            const pill = document.createElement('span');
            pill.className = `site-search-hit__pill site-search-hit__pill--${key}`;
            pill.textContent = item.category;
            topline.append(title, pill);

            const snippet = document.createElement('span');
            snippet.className = 'site-search-hit__snippet';
            highlightInto(snippet, item.snippet, query);

            const meta = document.createElement('span');
            meta.className = 'site-search-hit__meta';
            const metaText = document.createElement('strong');
            metaText.textContent = item.meta || '';
            const path = document.createElement('span');
            path.className = 'site-search-hit__path';
            path.textContent = item.path || '';
            meta.append(metaText);

            if (item.path) {
                const dot = document.createElement('span');
                dot.textContent = '•';
                meta.append(dot, path);
            }

            body.append(topline, snippet, meta);

            const arrow = document.createElement('span');
            arrow.className = 'site-search-hit__arrow';
            arrow.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>';

            link.append(badge, body, arrow);
            container.append(link);
        });
    }

    if (surface === 'drawer') {
        const count = document.createElement('div');
        count.className = 'site-search-drawer__count';
        count.textContent = countLabel(query, items.length);
        container.append(count);
    } else {
        const count = document.querySelector('[data-site-search-count="modal"]');

        if (count) {
            count.textContent = hasQuery || items.length > 0
                ? countLabel(query, items.length)
                : 'Showing published resources across IBN Tech';
        }
    }

    const selected = container.querySelector(`[data-result-index="${state.selected}"]`);
    selected?.scrollIntoView({ block: 'nearest' });
};

const endpoint = () => modal()?.dataset.searchUrl || '';

const fetchResults = async (surface) => {
    const state = surfaces[surface];
    const url = endpoint();

    if (!url) {
        return;
    }

    const request = ++state.request;
    const target = new URL(url, window.location.href);

    if (state.query.trim()) {
        target.searchParams.set('q', state.query.trim());
    }

    try {
        const response = await fetch(target, {
            headers: {
                Accept: 'application/json',
            },
            credentials: 'same-origin',
        });

        if (!response.ok) {
            throw new Error('Search failed');
        }

        const payload = await response.json();

        if (request !== state.request) {
            return;
        }

        state.results = Array.isArray(payload.results) ? payload.results : [];
        state.popular = Array.isArray(payload.popular) ? payload.popular : FALLBACK_POPULAR;

        if (state.selected >= state.results.length) {
            state.selected = 0;
        }

        render(surface);
    } catch {
        if (request !== state.request) {
            return;
        }

        const container = resultsFor(surface);

        if (!container) {
            return;
        }

        container.replaceChildren();
        const status = document.createElement('p');
        status.className = 'site-search-status';
        status.textContent = 'Search is unavailable right now. Please try again.';
        container.append(status);
    }
};

const scheduleFetch = (surface) => {
    const state = surfaces[surface];
    window.clearTimeout(state.timer);
    state.timer = window.setTimeout(() => {
        fetchResults(surface);
    }, 180);
};

const setQuery = (surface, value, immediate = false) => {
    const state = surfaces[surface];
    const input = inputFor(surface);
    state.query = value;
    state.selected = 0;

    if (input && input.value !== value) {
        input.value = value;
    }

    const clearButton = clearButtonFor(surface);

    if (clearButton && surface === 'modal') {
        clearButton.hidden = value.trim() === '';
    }

    if (immediate) {
        window.clearTimeout(state.timer);
        fetchResults(surface);

        return;
    }

    scheduleFetch(surface);
};

const openModal = () => {
    const dialog = modal();

    if (!dialog || isContactOpen()) {
        return;
    }

    if (!isDesktop()) {
        openDrawerSearch();

        return;
    }

    previouslyFocused = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    dialog.hidden = false;
    document.documentElement.classList.add('site-search-open');
    const input = inputFor('modal');
    setQuery('modal', input?.value || '', true);
    window.setTimeout(() => input?.focus(), 20);
};

const closeModal = () => {
    const dialog = modal();

    if (!dialog || dialog.hidden) {
        return;
    }

    dialog.hidden = true;
    document.documentElement.classList.remove('site-search-open');

    if (previouslyFocused && document.contains(previouslyFocused)) {
        previouslyFocused.focus();
    }
};

const ensureDrawerOpen = () => {
    const nav = drawerNav();

    if (!nav || nav.classList.contains('active')) {
        return;
    }

    document.getElementById('navbarToggler')?.click();
};

const activateDrawer = () => {
    const nav = drawerNav();
    const results = resultsFor('drawer');
    const clearButton = clearButtonFor('drawer');

    nav?.classList.add('is-searching');

    if (results) {
        results.hidden = false;
    }

    if (clearButton) {
        clearButton.hidden = false;
    }
};

const resetDrawer = () => {
    const nav = drawerNav();
    const input = inputFor('drawer');
    const results = resultsFor('drawer');
    const clearButton = clearButtonFor('drawer');
    const state = surfaces.drawer;

    window.clearTimeout(state.timer);
    state.query = '';
    state.results = [];
    state.selected = 0;
    state.request += 1;
    nav?.classList.remove('is-searching');

    if (input) {
        input.value = '';
    }

    if (results) {
        results.hidden = true;
        results.replaceChildren();
    }

    if (clearButton) {
        clearButton.hidden = true;
    }
};

const openDrawerSearch = () => {
    if (isContactOpen() || isDesktop()) {
        return;
    }

    ensureDrawerOpen();
    window.requestAnimationFrame(() => {
        const input = inputFor('drawer');
        activateDrawer();
        input?.focus();
        setQuery('drawer', input?.value || '', true);
    });
};

const moveSelection = (surface, direction) => {
    const state = surfaces[surface];

    if (state.results.length === 0) {
        return;
    }

    state.selected = (state.selected + direction + state.results.length) % state.results.length;
    const container = resultsFor(surface);

    if (!container) {
        return;
    }

    paintSelection(container, state.selected);
    container.querySelector(`[data-result-index="${state.selected}"]`)?.scrollIntoView({ block: 'nearest' });
};

const openSelected = (surface) => {
    const item = surfaces[surface].results[surfaces[surface].selected];

    if (!item?.url) {
        return;
    }

    window.location.assign(item.url);
};

const activeSurface = () => {
    if (isModalOpen()) {
        return 'modal';
    }

    if (isDrawerSearching()) {
        return 'drawer';
    }

    return null;
};

const onKeydown = (event) => {
    const shortcut = (event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k';
    const slash = event.key === '/' && !isTypingElsewhere() && !isModalOpen() && !isDrawerSearching();

    if (shortcut || slash) {
        if (isContactOpen()) {
            return;
        }

        event.preventDefault();

        if (isModalOpen()) {
            closeModal();

            return;
        }

        if (!isDesktop() && isDrawerSearching()) {
            window.setTimeout(resetDrawer, 0);

            return;
        }

        if (isDesktop()) {
            openModal();
        } else {
            openDrawerSearch();
        }

        return;
    }

    const surface = activeSurface();

    if (!surface) {
        return;
    }

    if (event.key === 'Escape') {
        event.preventDefault();

        if (surface === 'modal') {
            closeModal();
        } else {
            window.setTimeout(resetDrawer, 0);
        }

        return;
    }

    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        moveSelection(surface, event.key === 'ArrowDown' ? 1 : -1);

        return;
    }

    if (event.key === 'Enter' && !event.target?.closest('a.site-search-hit, button')) {
        if (surfaces[surface].results.length === 0) {
            return;
        }

        event.preventDefault();
        openSelected(surface);
    }
};

const onClick = (event) => {
    const topic = event.target.closest('[data-search-topic]');

    if (topic) {
        event.preventDefault();
        const surface = topic.closest('#site-search-modal') ? 'modal' : 'drawer';
        const input = inputFor(surface);
        setQuery(surface, topic.dataset.searchTopic || '', true);
        input?.focus();

        return;
    }

    const openButton = event.target.closest('[data-site-search-open]');

    if (openButton) {
        event.preventDefault();
        openModal();

        return;
    }

    const closeButton = event.target.closest('[data-site-search-close]');

    if (closeButton) {
        event.preventDefault();
        closeModal();

        return;
    }

    const clearButton = event.target.closest('[data-site-search-clear]');

    if (!clearButton) {
        return;
    }

    event.preventDefault();
    const surface = clearButton.dataset.siteSearchClear;

    if (surface === 'drawer') {
        resetDrawer();
        inputFor('drawer')?.blur();

        return;
    }

    const input = inputFor('modal');
    setQuery('modal', '', true);
    input?.focus();
};

const onInput = (event) => {
    const input = event.target.closest('[data-site-search-input]');

    if (!input) {
        return;
    }

    const surface = input.dataset.siteSearchInput;

    if (surface === 'drawer') {
        activateDrawer();
    }

    setQuery(surface, input.value);
};

const onFocusOut = (event) => {
    if (!event.target.closest?.('[data-site-search-input="drawer"]')) {
        return;
    }

    window.setTimeout(() => {
        const drawer = document.querySelector('.site-search-drawer');
        const input = inputFor('drawer');

        if (!isDrawerSearching() || drawer?.contains(document.activeElement) || input?.value.trim()) {
            return;
        }

        resetDrawer();
    }, 0);
};

const onFocusIn = (event) => {
    const fromInput = event.target.closest('[data-site-search-input="drawer"]');
    const fromBar = event.type === 'pointerdown'
        && event.target.closest('.site-search-drawer__bar')
        && !event.target.closest('[data-site-search-clear]');
    const input = fromInput || (fromBar ? inputFor('drawer') : null);

    if (!input || isDesktop()) {
        return;
    }

    activateDrawer();

    if (event.type === 'pointerdown' && document.activeElement !== input) {
        input.focus();
    }

    if (surfaces.drawer.results.length === 0 && resultsFor('drawer')?.childElementCount === 0) {
        setQuery('drawer', input.value, true);
    }
};

const onPointerOver = (event) => {
    const row = event.target.closest('[data-result-index]');

    if (!row) {
        return;
    }

    const surface = row.closest('#site-search-modal') ? 'modal' : 'drawer';
    const index = Number(row.dataset.resultIndex);

    if (surfaces[surface].selected === index) {
        return;
    }

    surfaces[surface].selected = index;
    paintSelection(row.parentElement, index);
};

const bindGlobal = () => {
    if (document.documentElement.dataset.siteSearchBound === 'true') {
        return;
    }

    document.documentElement.dataset.siteSearchBound = 'true';
    document.addEventListener('keydown', onKeydown);
    document.addEventListener('click', onClick);
    document.addEventListener('input', onInput);
    document.addEventListener('focusin', onFocusIn);
    document.addEventListener('pointerdown', onFocusIn);
    document.addEventListener('focusout', onFocusOut);
    document.addEventListener('pointerover', onPointerOver);
    document.addEventListener('site-nav:closed', resetDrawer);
};

export const initSiteSearch = () => {
    bindGlobal();

    const dialog = modal();

    if (!dialog || dialog.dataset.ready === 'true') {
        return;
    }

    dialog.dataset.ready = 'true';
};
