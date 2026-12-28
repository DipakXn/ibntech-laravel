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

    /* Hero slider */
    $$('[data-hero-slider]').forEach(hero => {
        const viewport = $('[data-slider-viewport]', hero);
        const slides = $$('[data-slider-slide]', hero);
        const dots = $$('[data-slider-dot]', hero);
        const prev = $('[data-slider-prev]', hero);
        const next = $('[data-slider-next]', hero);
        const pause = $('[data-slider-pause]', hero);
        const counter = $('[data-slider-current]', hero);
        const label = $('[data-slider-label]', hero);
        if (slides.length < 2) return;

        const delay = 7000;
        let current = 0;
        let timer = null;
        let userPaused = false;
        let hovered = false;
        let focused = false;
        let resumeOverride = false;
        let visible = true;
        let animations = [];
        let drag = null;
        let suppressClick = false;

        function finishAnimations() {
            animations.forEach(animation => animation.cancel());
            animations = [];
        }

        function canAutoplay() {
            return !userPaused && !reducedMotion.matches && !document.hidden && visible &&
                !drag && (resumeOverride || (!hovered && !focused));
        }

        function sync() {
            clearTimeout(timer);
            timer = null;
            viewport.setAttribute('aria-live', canAutoplay() ? 'off' : 'polite');
            if (canAutoplay()) {
                timer = setTimeout(() => show(current + 1, 1), delay);
            }
        }

        function show(target, direction = 0) {
            const nextIndex = (target + slides.length) % slides.length;
            if (nextIndex === current) {
                sync();
                return;
            }
            if (!direction) direction = nextIndex > current ? 1 : -1;

            const outgoing = slides[current];
            const incoming = slides[nextIndex];

            // Continue smoothly if another navigation interrupts a transition.
            const outgoingStart = animations.length ? getComputedStyle(outgoing).transform : 'translateX(0)';
            const incomingWasMoving = animations.length && incoming.getAnimations().length > 0;
            const incomingStart = incomingWasMoving
                ? getComputedStyle(incoming).transform
                : `translateX(${direction * 100}%)`;

            finishAnimations();

            if (outgoing.contains(document.activeElement)) {
                hero.focus({ preventScroll: true });
            }

            current = nextIndex;
            slides.forEach((slide, index) => {
                const active = index === current;
                slide.classList.toggle('is-active', active);
                slide.toggleAttribute('inert', !active);
                if (active) slide.removeAttribute('aria-hidden');
                else slide.setAttribute('aria-hidden', 'true');
                dots[index].classList.toggle('is-active', active);
                if (active) dots[index].setAttribute('aria-current', 'true');
                else dots[index].removeAttribute('aria-current');
            });
            counter.textContent = String(current + 1).padStart(2, '0');
            label.textContent = dots[current].dataset.label;

            if (!reducedMotion.matches && typeof incoming.animate === 'function') {
                const options = { duration: 650, easing: 'cubic-bezier(.22, .61, .36, 1)' };
                const start = outgoingStart === 'none' ? 'translateX(0)' : outgoingStart;
                animations = [
                    outgoing.animate([
                        { transform: start, visibility: 'visible' },
                        { transform: `translateX(${-direction * 100}%)`, visibility: 'visible' }
                    ], options),
                    incoming.animate([
                        { transform: incomingStart === 'none' ? 'translateX(0)' : incomingStart },
                        { transform: 'translateX(0)' }
                    ], options)
                ];
                const running = animations;
                running[1].onfinish = () => {
                    if (animations === running) finishAnimations();
                };
            }
            sync();
        }

        prev.addEventListener('click', () => show(current - 1, -1));
        next.addEventListener('click', () => show(current + 1, 1));
        dots.forEach((dot, index) => dot.addEventListener('click', () => show(index)));

        function updatePause() {
            pause.setAttribute('aria-pressed', String(userPaused));
            pause.setAttribute('aria-label', userPaused ? 'Play slideshow' : 'Pause slideshow');
            hero.classList.toggle('is-animation-paused', userPaused);
            hero.dispatchEvent(new CustomEvent('hero:pause', { detail: { paused: userPaused } }));
        }

        pause.addEventListener('click', () => {
            userPaused = !userPaused;
            // An explicit play action resumes even while this control retains focus.
            resumeOverride = !userPaused;
            updatePause();
            sync();
        });

        hero.addEventListener('keydown', event => {
            if (event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                event.preventDefault();
                const direction = event.key === 'ArrowRight' ? 1 : -1;
                show(current + direction, direction);
            }
        });

        hero.addEventListener('pointerenter', event => {
            if (event.pointerType === 'touch') return;
            hovered = true;
            sync();
        });
        hero.addEventListener('pointerleave', event => {
            if (event.pointerType === 'touch') return;
            hovered = false;
            if (!focused) resumeOverride = false;
            sync();
        });
        hero.addEventListener('focusin', () => {
            focused = true;
            sync();
        });
        hero.addEventListener('focusout', event => {
            if (!hero.contains(event.relatedTarget)) {
                focused = false;
                if (!hovered) resumeOverride = false;
                sync();
            }
        });

        viewport.addEventListener('pointerdown', event => {
            if (!event.isPrimary || (event.pointerType === 'mouse' && event.button !== 0)) return;
            suppressClick = false;
            drag = {
                id: event.pointerId,
                x: event.clientX,
                y: event.clientY,
                axis: null
            };
            sync();
        });

        viewport.addEventListener('pointermove', event => {
            if (!drag || event.pointerId !== drag.id) return;
            const dx = event.clientX - drag.x;
            const dy = event.clientY - drag.y;
            if (!drag.axis && Math.max(Math.abs(dx), Math.abs(dy)) > 10) {
                drag.axis = Math.abs(dx) > Math.abs(dy) ? 'x' : 'y';
                if (drag.axis === 'x') {
                    viewport.classList.add('is-dragging');
                    viewport.setPointerCapture(event.pointerId);
                }
            }
        });

        function endDrag(event, cancelled = false) {
            if (!drag || event.pointerId !== drag.id) return;
            const dx = event.clientX - drag.x;
            const horizontal = drag.axis === 'x';
            const id = drag.id;
            drag = null;
            viewport.classList.remove('is-dragging');
            if (viewport.hasPointerCapture(id)) viewport.releasePointerCapture(id);
            if (!cancelled && horizontal) {
                suppressClick = true;
                if (Math.abs(dx) >= 48) {
                    const direction = dx < 0 ? 1 : -1;
                    show(current + direction, direction);
                    return;
                }
            }
            sync();
        }

        viewport.addEventListener('pointerup', event => endDrag(event));
        viewport.addEventListener('pointercancel', event => endDrag(event, true));
        viewport.addEventListener('lostpointercapture', event => {
            if (event.target === viewport && drag) endDrag(event, true);
        });
        // A mouse press on a link may be released outside the viewport.
        window.addEventListener('pointerup', event => {
            if (drag) endDrag(event);
        });
        window.addEventListener('pointercancel', event => {
            if (drag) endDrag(event, true);
        });
        viewport.addEventListener('dragstart', event => event.preventDefault());
        viewport.addEventListener('click', event => {
            if (!suppressClick) return;
            suppressClick = false;
            event.preventDefault();
            event.stopPropagation();
        }, true);

        document.addEventListener('visibilitychange', sync);
        reducedMotion.addEventListener('change', () => {
            if (reducedMotion.matches) finishAnimations();
            sync();
        });
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(entries => {
                visible = entries[0].isIntersecting;
                sync();
            }, { threshold: .15 }).observe(hero);
        }
        sync();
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
