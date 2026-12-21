(() => {
    const body = document.body;
    const navigation = document.querySelector('.app-navbar');
    const navList = navigation?.querySelector('.navbar-nav');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    if (!navigation || reduceMotion.matches) return;

    // --- Desktop Sliding Active Pill ---
    const PILL_KEY = 'campus_energy_nav_pill_rect';
    let pill = null;

    function getTargetRect(link) {
        if (!navList || !link) return null;
        const listRect = navList.getBoundingClientRect();
        const linkRect = link.getBoundingClientRect();
        return {
            x: linkRect.left - listRect.left,
            w: linkRect.width,
            h: linkRect.height,
            y: linkRect.top - listRect.top
        };
    }

    function applyPillRect(rect, animate = true) {
        if (!pill || !rect) return;
        if (!animate) pill.style.transition = 'none';
        pill.style.width = `${rect.w}px`;
        pill.style.height = `${rect.h}px`;
        pill.style.transform = `translate(${rect.x}px, ${rect.y}px)`;
        if (!animate) {
            pill.getBoundingClientRect(); // force reflow
            pill.style.transition = '';
        }
        pill.classList.add('is-ready');
    }

    if (navList && window.innerWidth >= 992) {
        const activeLink = navList.querySelector('.nav-link.active');
        if (activeLink) {
            navList.classList.add('has-sliding-pill');
            pill = document.createElement('span');
            pill.className = 'nav-sliding-pill';
            pill.setAttribute('aria-hidden', 'true');
            navList.prepend(pill);

            const targetRect = getTargetRect(activeLink);
            const prevRaw = window.sessionStorage.getItem(PILL_KEY);
            window.sessionStorage.removeItem(PILL_KEY);

            if (prevRaw) {
                try {
                    const prevRect = JSON.parse(prevRaw);
                    applyPillRect(prevRect, false);
                    window.requestAnimationFrame(() => {
                        window.requestAnimationFrame(() => applyPillRect(targetRect, true));
                    });
                } catch (_) {
                    applyPillRect(targetRect, false);
                }
            } else {
                applyPillRect(targetRect, false);
            }

            window.addEventListener('resize', () => {
                if (window.innerWidth < 992) {
                    pill.classList.remove('is-ready');
                    navList.classList.remove('has-sliding-pill');
                } else {
                    navList.classList.add('has-sliding-pill');
                    const cur = navList.querySelector('.nav-link.active');
                    if (cur) applyPillRect(getTargetRect(cur), false);
                }
            });
        }
    }

    body.classList.add('page-entering');
    window.requestAnimationFrame(() => {
        window.requestAnimationFrame(() => body.classList.remove('page-entering'));
    });

    navigation.querySelectorAll('.nav-link').forEach((link) => {
        link.addEventListener('click', (event) => {
            if (
                event.button !== 0 ||
                event.metaKey ||
                event.ctrlKey ||
                event.shiftKey ||
                event.altKey ||
                link.target && link.target !== '_self' ||
                link.hasAttribute('download')
            ) {
                return;
            }

            const destination = new URL(link.href, window.location.href);
            if (destination.origin !== window.location.origin || destination.href === window.location.href) {
                return;
            }

            event.preventDefault();

            if (pill && window.innerWidth >= 992) {
                const curActive = navList.querySelector('.nav-link.active');
                if (curActive) {
                    const curRect = getTargetRect(curActive);
                    if (curRect) window.sessionStorage.setItem(PILL_KEY, JSON.stringify(curRect));
                    curActive.classList.remove('active');
                }
                link.classList.add('active');
                applyPillRect(getTargetRect(link), true);
            }

            body.classList.add('page-leaving');
            window.setTimeout(() => window.location.assign(destination.href), 220);
        });
    });

    window.addEventListener('pageshow', () => {
        body.classList.remove('page-entering', 'page-leaving');
    });
})();
