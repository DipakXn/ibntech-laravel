(() => {
    'use strict';

    const root = document.querySelector('.ibn-wireframe');
    if (!root) return;

    const $ = (selector, scope = root) => scope.querySelector(selector);
    const $$ = (selector, scope = root) => Array.from(scope.querySelectorAll(selector));
    const desktop = window.matchMedia('(min-width: 992px)');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    const header = $('#site-header');
    const navbar = $('.navbar', header);
    const nav = $('#navbarNav');
    const toggler = $('#navbarToggler');
    const backdrop = $('.site-ibn-nav-backdrop', header);
    const dropdowns = $$('.nav-item.dropdown', header);
    const topbar = $('.site-ibn-topbar', header);
    const categories = $$('.menu-category-heading', header);
    const menuContent = $('.menu-content', header);

    let closeTimer;
    let previousOverflow = '';

    function updateLock() {
        const locked = header.classList.contains('is-open') ||
            !$('#site-search-modal').hidden ||
            $('#wf-contact-dialog').open;
        if (locked && document.body.dataset.wfLocked !== 'true') {
            previousOverflow = document.body.style.overflow;
            document.body.style.overflow = 'hidden';
            document.body.dataset.wfLocked = 'true';
        } else if (!locked && document.body.dataset.wfLocked === 'true') {
            document.body.style.overflow = previousOverflow;
            delete document.body.dataset.wfLocked;
        }
    }

    function updateHeaderPosition() {
        const bottom = Math.round(navbar.getBoundingClientRect().bottom);
        header.style.setProperty('--nav-panel-top', `${bottom}px`);
        header.style.setProperty('--nav-bar-bottom', `${navbar.offsetHeight}px`);
        header.style.setProperty('--drawer-topbar-height',
            `${header.classList.contains('is-open') ? topbar.offsetHeight : 0}px`);
    }

    function setDropdown(item, open) {
        item.classList.toggle('is-open', open && desktop.matches);
        item.classList.toggle('active', open && !desktop.matches);
        $('.dropdown-toggle', item).setAttribute('aria-expanded', String(open));
        if (open) updateHeaderPosition();
    }

    function closeDropdowns(except = null) {
        dropdowns.forEach(item => {
            if (item !== except) setDropdown(item, false);
        });
    }

    function setCategory(category, open) {
        const submenu = document.getElementById(category.dataset.target);
        category.classList.toggle('active', open);
        category.setAttribute('aria-expanded', String(open));
        if (submenu) submenu.classList.toggle('active', open);
    }

    function selectCategory(category) {
        if (desktop.matches) {
            categories.forEach(item => setCategory(item, item === category));
        } else {
            const open = !category.classList.contains('active');
            categories.forEach(item => setCategory(item, item === category && open));
        }
    }

    function arrangeNavigation() {
        categories.forEach((category, index) => {
            const submenu = document.getElementById(category.dataset.target);
            if (!submenu) return;
            if (desktop.matches) {
                menuContent.appendChild(submenu);
                setCategory(category, index === 0);
            } else {
                category.insertAdjacentElement('afterend', submenu);
                setCategory(category, false);
            }
        });
        menuContent.hidden = !desktop.matches;
    }

    function setMobile(open, restoreFocus = false) {
        open = open && !desktop.matches;
        header.classList.toggle('is-open', open);
        nav.classList.toggle('active', open);
        toggler.setAttribute('aria-expanded', String(open));
        const label = open ? 'Close menu' : 'Open menu';
        toggler.setAttribute('aria-label', label);
        $('.navbar-toggler__label', toggler).textContent = label;
        const icon = $('.nav-menu-icon', toggler);
        icon.classList.toggle('fa-bars', !open);
        icon.classList.toggle('fa-xmark', open);
        backdrop.hidden = !open;
        nav.inert = !desktop.matches && !open;
        if (!open) closeDropdowns();
        updateHeaderPosition();
        updateLock();
        if (restoreFocus) toggler.focus();
    }

    toggler.addEventListener('click', () => setMobile(!header.classList.contains('is-open')));
    backdrop.addEventListener('click', () => setMobile(false, true));

    dropdowns.forEach(item => {
        const toggle = $('.dropdown-toggle', item);
        item.addEventListener('pointerenter', event => {
            if (!desktop.matches || event.pointerType === 'touch') return;
            clearTimeout(closeTimer);
            closeDropdowns(item);
            setDropdown(item, true);
        });
        item.addEventListener('pointerleave', event => {
            if (!desktop.matches || event.pointerType === 'touch') return;
            clearTimeout(closeTimer);
            closeTimer = setTimeout(() => {
                if (!item.contains(document.activeElement)) setDropdown(item, false);
            }, 180);
        });
        toggle.addEventListener('click', event => {
            event.preventDefault();
            const isOpen = toggle.getAttribute('aria-expanded') === 'true';
            closeDropdowns(item);
            // A mouse click on a hover-opened desktop menu keeps it open.
            const keepOpen = desktop.matches && event.detail > 0 &&
                window.matchMedia('(hover: hover)').matches && event.pointerType !== 'touch';
            setDropdown(item, keepOpen ? true : !isOpen);
        });
        toggle.addEventListener('keydown', event => {
            if (event.key === ' ') {
                event.preventDefault();
                const isOpen = toggle.getAttribute('aria-expanded') === 'true';
                closeDropdowns(item);
                setDropdown(item, !isOpen);
            } else if (event.key === 'ArrowDown') {
                event.preventDefault();
                closeDropdowns(item);
                setDropdown(item, true);
                const first = $$('.dropdown-menu a, .dropdown-menu [role="button"]', item)
                    .find(el => el.getClientRects().length);
                first?.focus();
            }
        });
    });

    categories.forEach(category => {
        category.addEventListener('pointerenter', event => {
            if (desktop.matches && event.pointerType !== 'touch') selectCategory(category);
        });
        category.addEventListener('click', () => selectCategory(category));
        category.addEventListener('keydown', event => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                selectCategory(category);
            }
        });
    });

    document.addEventListener('click', event => {
        if (!event.target.closest('.nav-item.dropdown')) closeDropdowns();
    });

    function syncBreakpoint() {
        setMobile(false);
        closeDropdowns();
        arrangeNavigation();
    }
    desktop.addEventListener('change', syncBreakpoint);
    window.addEventListener('resize', updateHeaderPosition);
    window.addEventListener('scroll', updateHeaderPosition, { passive: true });

    /* Search */
    const searchModal = $('#site-search-modal');
    const searchInput = $('#modal-site-search');
    let searchReturnFocus = null;
    const searchIndex = [];
    const seen = new Set();

    function addSearchItem(title, href, type) {
        title = title.replace(/\s+/g, ' ').trim();
        const key = `${title.toLowerCase()}|${href}`;
        if (!title || !href || href === '#' || seen.has(key)) return;
        seen.add(key);
        searchIndex.push({ title, href, type });
    }

    $$('[data-service-panel]').forEach(card => {
        addSearchItem($('h3', card).textContent, `#${card.id}`, 'Services');
    });
    $$('[data-service-panel] .services-tabs__items a').forEach(link => addSearchItem(link.textContent, link.getAttribute('href'), 'Services'));
    $$('.navbar-nav .submenu a').forEach(link => {
        const content = link.querySelector('div') || link;
        const clone = content.cloneNode(true);
        clone.querySelectorAll('.sub-dc').forEach(el => el.remove());
        addSearchItem(clone.textContent, link.getAttribute('href'), 'Pages');
    });
    addSearchItem('LedgerGenie', '#ledgergenie', 'Products');
    $$('.home-featured-card h4').forEach(heading => {
        const link = heading.closest('.home-featured-card').querySelector('a');
        addSearchItem(heading.textContent, link.getAttribute('href'), 'Resources');
    });

    function renderSearch(input) {
        const type = input.dataset.siteSearchInput;
        const results = $(`[data-site-search-results="${type}"]`);
        const clear = $(`[data-site-search-clear="${type}"]`);
        const query = input.value.trim().toLowerCase();
        results.replaceChildren();
        clear.hidden = !query;

        if (type === 'drawer') {
            nav.classList.toggle('is-searching', Boolean(query));
            results.hidden = !query;
        }
        if (type === 'drawer' && !query) return;

        const matches = query
            ? searchIndex.filter(item => `${item.title} ${item.type}`.toLowerCase().includes(query))
            : searchIndex.slice(0, 8);

        matches.slice(0, 20).forEach(item => {
            const link = document.createElement('a');
            link.className = 'site-search-hit';
            link.href = item.href;
            const body = document.createElement('span');
            body.className = 'site-search-hit__body';
            const title = document.createElement('span');
            title.className = 'site-search-hit__title';
            title.textContent = item.title;
            const meta = document.createElement('span');
            meta.className = 'site-search-hit__meta';
            meta.textContent = item.type;
            body.append(title, meta);
            link.appendChild(body);
            results.appendChild(link);
        });

        if (!matches.length) {
            const empty = document.createElement('p');
            empty.className = 'site-search-empty';
            empty.textContent = 'No results found.';
            results.appendChild(empty);
        }
        if (type === 'modal') {
            $('[data-site-search-count="modal"]').textContent =
                `${matches.length} ${matches.length === 1 ? 'result' : 'results'}`;
        }
    }

    function openSearch() {
        searchReturnFocus = document.activeElement;
        closeDropdowns();
        searchModal.hidden = false;
        searchInput.value = '';
        renderSearch(searchInput);
        updateLock();
        searchInput.focus();
    }

    function closeSearch(restoreFocus = true) {
        if (searchModal.hidden) return;
        searchModal.hidden = true;
        updateLock();
        if (restoreFocus && searchReturnFocus) searchReturnFocus.focus();
    }

    $('[data-site-search-open]').addEventListener('click', openSearch);
    $$('[data-site-search-close]').forEach(button => button.addEventListener('click', () => closeSearch()));
    $$('[data-site-search-input]').forEach(input => {
        input.addEventListener('input', () => renderSearch(input));
        input.addEventListener('keydown', event => {
            const type = input.dataset.siteSearchInput;
            const links = $$(`[data-site-search-results="${type}"] a`);
            if (event.key === 'ArrowDown' && links.length) {
                event.preventDefault();
                links[0].focus();
            } else if (event.key === 'Enter') {
                event.preventDefault();
                links[0]?.click();
            }
        });
    });
    $$('[data-site-search-clear]').forEach(button => {
        button.addEventListener('click', () => {
            const input = $(`[data-site-search-input="${button.dataset.siteSearchClear}"]`);
            input.value = '';
            renderSearch(input);
            input.focus();
        });
    });
    $$('[data-site-search-results]').forEach(results => {
        results.addEventListener('keydown', event => {
            if (!['ArrowDown', 'ArrowUp'].includes(event.key)) return;
            const links = $$('a', results);
            const index = links.indexOf(document.activeElement);
            if (index < 0) return;
            event.preventDefault();
            if (event.key === 'ArrowDown') links[Math.min(index + 1, links.length - 1)].focus();
            else if (index > 0) links[index - 1].focus();
            else $(`[data-site-search-input="${results.dataset.siteSearchResults}"]`).focus();
        });
    });

    /* Contact preview */
    const contactDialog = $('#wf-contact-dialog');
    let contactReturnFocus = null;

    function openContact(trigger) {
        setMobile(false);
        closeDropdowns();
        contactReturnFocus = trigger;
        contactDialog.showModal();
        updateLock();
    }
    $$('[data-close-dialog]').forEach(button => button.addEventListener('click', () => contactDialog.close()));
    contactDialog.addEventListener('close', () => {
        updateLock();
        contactReturnFocus?.focus();
    });
    contactDialog.addEventListener('click', event => {
        if (event.target === contactDialog) {
            const rect = contactDialog.getBoundingClientRect();
            if (event.clientX < rect.left || event.clientX > rect.right ||
                event.clientY < rect.top || event.clientY > rect.bottom) {
                contactDialog.close();
            }
        }
    });

    $$('[data-preview-form]').forEach(form => {
        form.addEventListener('submit', event => {
            event.preventDefault();
            if (!form.reportValidity()) return;
            const status = $('[data-form-status]', form);
            status.hidden = false;
            form.reset();
        });
    });

    $$('.consent-tooltip__trigger').forEach(button => {
        button.addEventListener('click', event => {
            event.preventDefault();
            const tooltip = button.closest('.consent-tooltip');
            const open = !tooltip.classList.contains('is-open');
            tooltip.classList.toggle('is-open', open);
            button.setAttribute('aria-expanded', String(open));
        });
    });

    /* Links and anchors */
    root.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (!link) return;

        if (link.hasAttribute('data-contact-modal-trigger')) {
            event.preventDefault();
            openContact(link);
            return;
        }
        if (link.hasAttribute('data-placeholder-link')) {
            event.preventDefault();
            return;
        }

        const href = link.getAttribute('href') || '';
        if (!href.startsWith('#') || href === '#') return;
        let target = document.getElementById(href.slice(1));
        if (!target) return;

        event.preventDefault();
        closeSearch(false);
        setMobile(false);
        closeDropdowns();

        if (link.dataset.selectService) {
            const select = $('#home-contact-service');
            if (select) select.value = link.dataset.selectService;
        }

        if (target.hasAttribute('data-service-panel')) {
            const section = target.closest('[data-services-tabs]');
            if (section) {
                section.dispatchEvent(new CustomEvent('services:activate', {
                    detail: { id: target.dataset.servicePanel }
                }));
                target = section;
            }
        }

        if (href === '#top') {
            window.scrollTo({ top: 0, behavior: reducedMotion.matches ? 'auto' : 'smooth' });
        } else {
            target.scrollIntoView({ behavior: reducedMotion.matches ? 'auto' : 'smooth', block: 'start' });
        }
        history.replaceState(null, '', href);
    });

    document.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
            event.preventDefault();
            if (searchModal.hidden) openSearch();
            else closeSearch();
            return;
        }
        if (event.key === 'Escape') {
            if (!searchModal.hidden) {
                closeSearch();
                return;
            }
            const opened = dropdowns.find(item => $('.dropdown-toggle', item).getAttribute('aria-expanded') === 'true');
            if (opened) {
                setDropdown(opened, false);
                $('.dropdown-toggle', opened).focus();
            } else if (header.classList.contains('is-open')) {
                setMobile(false, true);
            }
            $$('.consent-tooltip.is-open').forEach(tooltip => {
                tooltip.classList.remove('is-open');
                $('.consent-tooltip__trigger', tooltip).setAttribute('aria-expanded', 'false');
            });
        }
        if (event.key === 'Tab' && !searchModal.hidden) {
            const focusable = $$('button, input, a[href]', searchModal)
                .filter(el => !el.hidden && el.tabIndex >= 0 && el.getClientRects().length);
            if (!focusable.length) return;
            const first = focusable[0];
            const last = focusable[focusable.length - 1];
            if (event.shiftKey && document.activeElement === first) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && document.activeElement === last) {
                event.preventDefault();
                first.focus();
            }
        }
    });

    /* Testimonials */
    $$('[data-home-testimonials]').forEach(carousel => {
        const viewport = $('[data-home-testimonials-viewport]', carousel);
        const track = $('[data-home-testimonials-track]', carousel);
        const cards = $$('[data-home-testimonial-card]', track);
        const dotsHost = $('[data-home-testimonials-dots]', carousel);
        const mobile = window.matchMedia('(max-width: 720px)');
        let page = 0;
        let count = 1;
        let perPage = 2;
        let timer = null;
        let focused = false;
        let userPaused = false;
        let touching = false;
        let visible = false;
        let touchX = null;
        const pauseButton = document.createElement('button');
        pauseButton.type = 'button';
        pauseButton.className = 'home-testimonials__autoplay';
        dotsHost.insertAdjacentElement('afterend', pauseButton);

        function render() {
            const gap = parseFloat(getComputedStyle(track).columnGap) || 0;
            const width = cards[0] ? cards[0].getBoundingClientRect().width : 0;
            const start = Math.min(page * perPage, Math.max(0, cards.length - perPage));
            track.style.transform = `translateX(-${start * (width + gap)}px)`;
            cards.forEach((card, index) => {
                const hidden = index < start || index >= start + perPage;
                card.inert = hidden;
                card.setAttribute('aria-hidden', String(hidden));
            });
            Array.from(dotsHost.children).forEach((dot, index) => {
                dot.classList.toggle('is-active', index === page);
                dot.setAttribute('aria-current', index === page ? 'true' : 'false');
            });
        }

        function restart() {
            clearInterval(timer);
            timer = null;
            const stopped = userPaused;
            pauseButton.textContent = stopped ? 'Play' : 'Pause';
            pauseButton.setAttribute('aria-label', stopped ? 'Play testimonial slideshow' : 'Pause testimonial slideshow');
            pauseButton.setAttribute('aria-pressed', String(stopped));
            pauseButton.hidden = !carousel.hasAttribute('data-home-testimonials-autoplay') || count < 2;

            if (carousel.hasAttribute('data-home-testimonials-autoplay') && !stopped &&
                !focused && !touching && visible && !document.hidden && count > 1) {
                timer = setInterval(() => {
                    page = (page + 1) % count;
                    render();
                }, 5000);
            }
        }

        function go(next) {
            page = (next + count) % count;
            render();
            restart();
        }

        function layout() {
            perPage = mobile.matches ? 1 : 2;
            count = Math.max(1, Math.ceil(cards.length / perPage));
            page = Math.min(page, count - 1);
            dotsHost.replaceChildren();
            for (let i = 0; i < count; i++) {
                const dot = document.createElement('button');
                dot.type = 'button';
                dot.setAttribute('aria-label', `Show testimonials page ${i + 1}`);
                dot.addEventListener('click', () => go(i));
                dotsHost.appendChild(dot);
            }
            render();
            restart();
        }

        $('[data-home-testimonials-prev]', carousel).addEventListener('click', () => go(page - 1));
        $('[data-home-testimonials-next]', carousel).addEventListener('click', () => go(page + 1));
        viewport.addEventListener('touchstart', event => {
            touchX = event.changedTouches[0].clientX;
            touching = true;
            restart();
        }, { passive: true });
        viewport.addEventListener('touchend', event => {
            touching = false;
            if (touchX !== null) {
                const delta = event.changedTouches[0].clientX - touchX;
                if (Math.abs(delta) > 45) go(page + (delta < 0 ? 1 : -1));
            }
            touchX = null;
            restart();
        }, { passive: true });
        viewport.addEventListener('touchcancel', () => {
            touching = false;
            touchX = null;
            restart();
        }, { passive: true });

        pauseButton.addEventListener('click', () => {
            userPaused = !userPaused;
            focused = false;
            restart();
        });

        carousel.addEventListener('focusin', event => {
            focused = event.target !== pauseButton && event.target.matches(':focus-visible');
            restart();
        });
        carousel.addEventListener('focusout', event => {
            if (!carousel.contains(event.relatedTarget)) {
                focused = false;
                restart();
            }
        });
        document.addEventListener('visibilitychange', restart);
        reducedMotion.addEventListener('change', restart);
        mobile.addEventListener('change', layout);
        window.addEventListener('resize', render);

        if ('IntersectionObserver' in window) {
            new IntersectionObserver(entries => {
                visible = entries[0].isIntersecting;
                restart();
            }, { threshold: 0.2 }).observe(carousel);
        } else {
            visible = true;
        }
        layout();
    });

    /* Flowing digital data streams */
    $$('[data-home-hero]').forEach(hero => {
        const canvas = $('[data-hero-streams]', hero);
        const visual = $('.home-hero__visual', hero);
        const copy = $('.home-hero__copy', hero);
        const ctx = canvas && canvas.getContext('2d');
        if (!ctx || !visual || !copy) return;
        let copyBounds = { right: 0, bottom: 0 };

        let width = 0;
        let height = 0;
        let target = { x: 0, y: 0 };
        let streams = [];
        let frame = 0;
        let lastTime = 0;
        let elapsed = 0;
        let visible = true;
        let paused = false;

        function buildStreams() {
            const mobile = width <= 900;
            const count = mobile ? 9 : 16;
            streams = [];

            for (let i = 0; i < count; i++) {
                const ratio = i / (count - 1);
                streams.push({
                    startX: -30,
                    startY: height * (-.05 + ratio * 1.1),
                    endX: target.x,
                    endY: target.y + (ratio - .5) * 36,
                    phase: i * .73,
                    speed: .055 + (i % 5) * .012,
                    offset: (i * .618) % 1,
                    outgoing: false
                });
            }

            if (!mobile) {
                // Bring additional streams into the cloud from above and below.
                for (let i = 0; i < 6; i++) {
                    const fromTop = i < 3;
                    const ratio = (i % 3) / 2;
                    streams.push({
                        startX: target.x + (ratio - .35) * Math.min(420, width - target.x),
                        startY: fromTop ? -30 : height + 30,
                        endX: target.x + (ratio - .5) * 50,
                        endY: target.y,
                        phase: 1 + i * .9,
                        speed: .06 + (i % 3) * .012,
                        offset: (i * .29) % 1,
                        outgoing: false,
                        vertical: true
                    });
                }
            }

            const outgoingCount = mobile ? 5 : 8;
            for (let i = 0; i < outgoingCount; i++) {
                const ratio = i / (outgoingCount - 1);
                streams.push({
                    startX: target.x,
                    startY: target.y + (ratio - .5) * 30,
                    endX: width + 30,
                    endY: mobile
                        ? height * (.65 + ratio * .4)
                        : height * (.08 + ratio * .85),
                    phase: 2 + i * .81,
                    speed: .07 + (i % 3) * .015,
                    offset: (i * .37) % 1,
                    outgoing: true
                });
            }
        }

        function pointAt(stream, t) {
            if (stream.vertical) {
                const sway = Math.sin(Math.PI * t) *
                    (45 * Math.sin(stream.phase + elapsed * .3) + 35);
                return {
                    x: stream.startX + (stream.endX - stream.startX) * t + sway,
                    y: stream.startY + (stream.endY - stream.startY) * t
                };
            }
            const dx = stream.endX - stream.startX;
            const wave = Math.sin(elapsed * .35 + stream.phase) * Math.min(35, height * .045);
            const x0 = stream.startX;
            const y0 = stream.startY;
            const x1 = stream.startX + dx * .42;
            const y1 = stream.startY + wave;
            const x2 = stream.startX + dx * (stream.outgoing ? .55 : .7);
            const y2 = stream.endY - wave * .6;
            const x3 = stream.endX;
            const y3 = stream.endY;
            const u = 1 - t;
            const curve = Math.sin(Math.PI * t) * Math.min(90, height * .12);
            return {
                x: u * u * u * x0 + 3 * u * u * t * x1 + 3 * u * t * t * x2 + t * t * t * x3,
                y: u * u * u * y0 + 3 * u * u * t * y1 + 3 * u * t * t * y2 + t * t * t * y3
                    + curve * Math.sin(t * Math.PI * 1.5 + stream.phase * .25 + elapsed * .25)
            };
        }

        function draw() {
            if (!width || !height) return;
            ctx.clearRect(0, 0, width, height);
            const mobile = width <= 900;

            streams.forEach((stream, index) => {
                const gradient = ctx.createLinearGradient(0, 0, width, 0);
                if (mobile) {
                    gradient.addColorStop(0, 'rgba(165,214,167,.16)');
                    gradient.addColorStop(.5, 'rgba(129,199,132,.32)');
                    gradient.addColorStop(1, 'rgba(165,214,167,.18)');
                } else {
                    gradient.addColorStop(0, 'rgba(165,214,167,.10)');
                    gradient.addColorStop(.4, 'rgba(165,214,167,.18)');
                    gradient.addColorStop(.75, 'rgba(129,199,132,.48)');
                    gradient.addColorStop(1, 'rgba(129,199,132,.22)');
                }

                ctx.beginPath();
                for (let step = 0; step <= 60; step++) {
                    const p = pointAt(stream, step / 60);
                    if (step === 0) ctx.moveTo(p.x, p.y);
                    else ctx.lineTo(p.x, p.y);
                }
                ctx.strokeStyle = gradient;
                ctx.lineWidth = index % 3 === 0 ? 1.4 : 1;
                ctx.stroke();

                const pulses = mobile ? 1 : 2;
                for (let j = 0; j < pulses; j++) {
                    const progress = (stream.offset + j / pulses + elapsed * stream.speed) % 1;
                    const head = pointAt(stream, progress);
                    const intensity = mobile ? .65 : (.3 + .7 * Math.min(1, head.x / Math.max(1, target.x)));
                    const fade = Math.min(1, progress / .08, (1 - progress) / .08);
                    const alpha = intensity * Math.max(0, fade);

                    ctx.beginPath();
                    for (let step = 0; step <= 10; step++) {
                        const t = Math.max(0, progress - .065 + step * .0065);
                        const p = pointAt(stream, t);
                        if (step === 0) ctx.moveTo(p.x, p.y);
                        else ctx.lineTo(p.x, p.y);
                    }
                    ctx.strokeStyle = `rgba(129,199,132,${(alpha * .8).toFixed(3)})`;
                    ctx.lineWidth = 2;
                    ctx.lineCap = 'round';
                    ctx.stroke();

                    ctx.beginPath();
                    ctx.arc(head.x, head.y, 6, 0, Math.PI * 2);
                    ctx.fillStyle = `rgba(76,175,80,${(alpha * .2).toFixed(3)})`;
                    ctx.fill();

                    ctx.beginPath();
                    ctx.arc(head.x, head.y, index % 3 === 0 ? 2.3 : 1.7, 0, Math.PI * 2);
                    ctx.fillStyle = `rgba(200,230,201,${alpha.toFixed(3)})`;
                    ctx.fill();
                }

                // Small source nodes suggest data entering the connected network.
                if (!stream.outgoing && index % 2 === 0) {
                    const source = pointAt(stream, .08 + (index % 4) * .035);
                    ctx.beginPath();
                    ctx.arc(source.x, source.y, 3, 0, Math.PI * 2);
                    ctx.fillStyle = 'rgba(31,31,92,.8)';
                    ctx.fill();
                    ctx.strokeStyle = mobile ? 'rgba(165,214,167,.35)' : 'rgba(165,214,167,.4)';
                    ctx.lineWidth = 1;
                    ctx.stroke();
                }
            });

            // Keep the heading, description, buttons, and trust indicators clear.
            let mask;
            if (mobile) {
                const start = copyBounds.bottom;
                mask = ctx.createLinearGradient(0, start, 0, start + 48);
            } else {
                const start = copyBounds.right;
                mask = ctx.createLinearGradient(start, 0, start + 80, 0);
            }
            mask.addColorStop(0, 'rgba(0,0,0,1)');
            mask.addColorStop(1, 'rgba(0,0,0,0)');
            ctx.save();
            ctx.globalCompositeOperation = 'destination-out';
            ctx.fillStyle = mask;
            ctx.fillRect(0, 0, width, height);
            ctx.restore();
        }

        function tick(now) {
            frame = 0;
            if (lastTime) elapsed += Math.min((now - lastTime) / 1000, .05);
            lastTime = now;
            draw();
            frame = requestAnimationFrame(tick);
        }

        function sync() {
            const run = visible && !paused && !document.hidden && !reducedMotion.matches;
            if (run && !frame) {
                lastTime = 0;
                frame = requestAnimationFrame(tick);
            } else if (!run && frame) {
                cancelAnimationFrame(frame);
                frame = 0;
                lastTime = 0;
            }
            if (!run) draw();
        }

        function resize() {
            const rect = hero.getBoundingClientRect();
            const visualRect = visual.getBoundingClientRect();
            const copyRect = copy.getBoundingClientRect();
            copyBounds = {
                right: copyRect.right - rect.left,
                bottom: copyRect.bottom - rect.top
            };
            width = rect.width;
            height = rect.height;
            if (!width || !height) return;
            const dpr = Math.min(window.devicePixelRatio || 1, 2);
            canvas.width = Math.round(width * dpr);
            canvas.height = Math.round(height * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            const hub = $('[data-hero-hub]', hero);
            const hubRect = hub ? hub.getBoundingClientRect() : visualRect;
            target = {
                x: hubRect.left - rect.left + hubRect.width * .5,
                y: hubRect.top - rect.top + hubRect.height * (hub ? 46 / 112 : .5)
            };
            buildStreams();
            draw();
        }

        hero.addEventListener('hero:pause', event => {
            paused = Boolean(event.detail.paused);
            sync();
        });
        reducedMotion.addEventListener('change', sync);
        document.addEventListener('visibilitychange', sync);

        if ('ResizeObserver' in window) {
            const observer = new ResizeObserver(resize);
            observer.observe(hero);
            observer.observe(visual);
            observer.observe(copy);
        } else {
            window.addEventListener('resize', resize);
        }

        if ('IntersectionObserver' in window) {
            new IntersectionObserver(entries => {
                visible = entries[0].isIntersecting;
                sync();
            }).observe(hero);
        }

        resize();
        sync();
    });

    /* Interactive hero */
    $$('[data-home-hero]').forEach(hero => {
        const pointerDevice = window.matchMedia('(hover: hover) and (pointer: fine)');
        const svg = $('.home-hero__network', hero);
        const cards = $$('[data-hero-service]', hero);
        const satellites = $$('[data-hero-satellite]', hero);
        const connections = $$('[data-hero-connection]', hero);
        const linkLayer = $('.home-hero__pointer-links', hero);
        const svgNS = 'http://www.w3.org/2000/svg';
        const nodes = $$('[data-hero-node]', hero);

        let frame = 0;
        let pointer = null;
        let hoveredCard = null;
        let focusedCard = null;

        const canAnimate = () => pointerDevice.matches && !reducedMotion.matches;

        function highlightService() {
            const card = hoveredCard || focusedCard;
            const id = card ? card.dataset.heroService : '';
            if (id) hero.dataset.activeService = id;
            else delete hero.dataset.activeService;
            satellites.forEach(item => item.classList.toggle('is-highlighted', item.dataset.heroSatellite === id));
            $$('[data-hero-art]', hero).forEach(item => item.classList.toggle('is-highlighted', item.dataset.heroArt === id));
            connections.forEach(item => item.classList.toggle('is-highlighted', item.dataset.heroConnection === id));
        }

        function clearPointerLinks() {
            linkLayer.replaceChildren();
            nodes.forEach(node => node.classList.remove('is-near'));
        }

        function resetCard(card) {
            card.style.removeProperty('--tilt-x');
            card.style.removeProperty('--tilt-y');
        }

        function drawNetwork(clientX, clientY) {
            clearPointerLinks();
            const layerMatrix = linkLayer.getScreenCTM();
            if (!layerMatrix) return;
            const inverse = layerMatrix.inverse();
            const point = svg.createSVGPoint();
            point.x = clientX;
            point.y = clientY;
            const cursor = point.matrixTransform(inverse);
            const nearby = [];

            nodes.forEach(node => {
                const matrix = node.getScreenCTM();
                if (!matrix) return;
                const local = svg.createSVGPoint();
                local.x = Number(node.getAttribute('cx'));
                local.y = Number(node.getAttribute('cy'));
                const screen = local.matrixTransform(matrix);
                const distance = Math.hypot(screen.x - clientX, screen.y - clientY);
                if (distance < 110) nearby.push({ node, screen, distance });
            });

            nearby.sort((a, b) => a.distance - b.distance).slice(0, 6).forEach(({ node, screen, distance }) => {
                const end = screen.matrixTransform(inverse);
                const line = document.createElementNS(svgNS, 'line');
                line.setAttribute('x1', cursor.x.toFixed(1));
                line.setAttribute('y1', cursor.y.toFixed(1));
                line.setAttribute('x2', end.x.toFixed(1));
                line.setAttribute('y2', end.y.toFixed(1));
                line.setAttribute('opacity', (1 - distance / 110).toFixed(2));
                linkLayer.appendChild(line);
                node.classList.add('is-near');
            });
        }

        function renderPointer() {
            frame = 0;
            if (!pointer || !canAnimate()) return;
            const { x, y, target } = pointer;
            const rect = hero.getBoundingClientRect();
            const localX = x - rect.left;
            const localY = y - rect.top;

            hero.classList.add('is-pointer-active');
            hero.style.setProperty('--hero-x', `${localX}px`);
            hero.style.setProperty('--hero-y', `${localY}px`);
            hero.style.setProperty('--parallax-x', ((localX / rect.width) * 2 - 1).toFixed(3));
            hero.style.setProperty('--parallax-y', ((localY / rect.height) * 2 - 1).toFixed(3));

            const card = target.closest('[data-hero-service]');
            cards.forEach(item => {
                if (item !== card) {
                    resetCard(item);
                    return;
                }
                const bounds = item.getBoundingClientRect();
                const px = Math.max(0, Math.min(1, (x - bounds.left) / bounds.width));
                const py = Math.max(0, Math.min(1, (y - bounds.top) / bounds.height));
                item.style.setProperty('--card-x', `${(px * 100).toFixed(1)}%`);
                item.style.setProperty('--card-y', `${(py * 100).toFixed(1)}%`);
                item.style.setProperty('--tilt-x', `${((.5 - py) * 10).toFixed(2)}deg`);
                item.style.setProperty('--tilt-y', `${((px - .5) * 10).toFixed(2)}deg`);
            });

            drawNetwork(x, y);
        }

        function resetPointer() {
            if (frame) cancelAnimationFrame(frame);
            frame = 0;
            pointer = null;
            hero.classList.remove('is-pointer-active');
            ['--hero-x', '--hero-y', '--parallax-x', '--parallax-y'].forEach(name => hero.style.removeProperty(name));
            cards.forEach(resetCard);
            clearPointerLinks();
        }

        hero.addEventListener('pointermove', event => {
            if (event.pointerType !== 'mouse' || !canAnimate()) return;
            pointer = { x: event.clientX, y: event.clientY, target: event.target };
            if (!frame) frame = requestAnimationFrame(renderPointer);
        }, { passive: true });

        hero.addEventListener('pointerleave', () => {
            hoveredCard = null;
            highlightService();
            resetPointer();
        });

        cards.forEach(card => {
            card.addEventListener('pointerenter', event => {
                if (event.pointerType !== 'mouse' || !pointerDevice.matches) return;
                hoveredCard = card;
                highlightService();
            });
            card.addEventListener('pointerleave', () => {
                if (hoveredCard === card) hoveredCard = null;
                resetCard(card);
                highlightService();
            });
            card.addEventListener('focus', () => {
                focusedCard = card.matches(':focus-visible') ? card : null;
                highlightService();
            });
            card.addEventListener('blur', () => {
                focusedCard = null;
                highlightService();
            });
        });

        /* Rotating expertise */
        const keyword = $('[data-hero-keyword]', hero);
        const pause = $('[data-hero-pause]', hero);
        const words = ['Cybersecurity', 'Cloud', 'AI Automation', 'SAP', 'Enterprise Outsourcing'];
        let wordIndex = 0;
        let timer = null;
        let paused = false;
        let visible = true;

        function syncRotation() {
            clearInterval(timer);
            timer = null;
            if (paused || reducedMotion.matches || !visible || document.hidden) return;
            timer = setInterval(() => {
                wordIndex = (wordIndex + 1) % words.length;
                keyword.textContent = words[wordIndex];
                keyword.classList.remove('is-changing');
                void keyword.offsetWidth;
                keyword.classList.add('is-changing');
            }, 3000);
        }

        pause.addEventListener('click', () => {
            paused = !paused;
            pause.setAttribute('aria-pressed', String(paused));
            pause.setAttribute('aria-label', paused ? 'Resume hero animations' : 'Pause hero animations');
            hero.classList.toggle('is-animation-paused', paused);
            hero.dispatchEvent(new CustomEvent('hero:pause', { detail: { paused } }));
            syncRotation();
        });

        function syncPreferences() {
            resetPointer();
            hoveredCard = null;
            highlightService();
            if (reducedMotion.matches) {
                wordIndex = 0;
                keyword.textContent = words[0];
                keyword.classList.remove('is-changing');
            }
            syncRotation();
        }

        reducedMotion.addEventListener('change', syncPreferences);
        pointerDevice.addEventListener('change', syncPreferences);
        document.addEventListener('visibilitychange', syncRotation);
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(entries => {
                visible = entries[0].isIntersecting;
                syncRotation();
            }).observe(hero);
        }
        syncRotation();
    });

    /* Service tabs */
    $$('[data-services-tabs]').forEach(section => {
        const list = $('[role="tablist"]', section);
        const tabs = $$('[role="tab"]', section);
        const panels = $$('[data-service-panel]', section);

        function activate(id, focus = false) {
            const selected = tabs.find(tab => tab.dataset.serviceTab === id);
            if (!selected) return false;

            tabs.forEach(tab => {
                const active = tab === selected;
                tab.setAttribute('aria-selected', String(active));
                tab.tabIndex = active ? 0 : -1;
            });
            panels.forEach(panel => {
                panel.hidden = panel.dataset.servicePanel !== id;
            });

            if (focus) selected.focus({ preventScroll: true });

            if (list.scrollWidth > list.clientWidth) {
                const listRect = list.getBoundingClientRect();
                const tabRect = selected.getBoundingClientRect();
                if (tabRect.left < listRect.left) {
                    list.scrollLeft -= listRect.left - tabRect.left + 8;
                } else if (tabRect.right > listRect.right) {
                    list.scrollLeft += tabRect.right - listRect.right + 8;
                }
            }
            return true;
        }

        section.addEventListener('services:activate', event => {
            if (activate(event.detail.id)) event.detail.handled = true;
        });

        tabs.forEach((tab, index) => {
            tab.addEventListener('click', () => activate(tab.dataset.serviceTab));
            tab.addEventListener('keydown', event => {
                let next = null;
                if (event.key === 'ArrowRight' || event.key === 'ArrowDown') next = (index + 1) % tabs.length;
                else if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') next = (index - 1 + tabs.length) % tabs.length;
                else if (event.key === 'Home') next = 0;
                else if (event.key === 'End') next = tabs.length - 1;
                if (next === null) return;
                event.preventDefault();
                activate(tabs[next].dataset.serviceTab, true);
            });
        });

        function activateFromHash() {
            const hash = window.location.hash;
            if (!hash.startsWith('#service-')) return;
            if (activate(hash.slice('#service-'.length))) {
                requestAnimationFrame(() => section.scrollIntoView({ behavior: 'auto', block: 'start' }));
            }
        }
        window.addEventListener('hashchange', activateFromHash);
        activateFromHash();
    });

    syncBreakpoint();
})();
