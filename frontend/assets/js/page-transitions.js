(() => {
    const body = document.body;
    const navigation = document.querySelector('.app-navbar');
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');

    if (!navigation || reduceMotion.matches) return;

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
            body.classList.add('page-leaving');
            window.setTimeout(() => window.location.assign(destination.href), 180);
        });
    });

    window.addEventListener('pageshow', () => {
        body.classList.remove('page-entering', 'page-leaving');
    });
})();
