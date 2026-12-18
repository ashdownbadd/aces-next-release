(() => {
    const stats = document.querySelector('[data-dashboard-stats]');
    const toggle = document.querySelector('[data-dashboard-stats-toggle]');

    if (!stats || !toggle) {
        return;
    }

    const label = toggle.querySelector('[data-dashboard-stats-label]');
    const hiddenCards = [...stats.querySelectorAll('.dashboard__stat--additional')];

    const icon = toggle.querySelector('svg');

    toggle.addEventListener('click', () => {
        const expanded =
            toggle.getAttribute('aria-expanded') === 'true';

        hiddenCards.forEach((card) => {
            if (expanded) {
                card.setAttribute('hidden', '');
                card.setAttribute('aria-hidden', 'true');
            } else {
                card.removeAttribute('hidden');
                card.removeAttribute('aria-hidden');
            }
        });

        toggle.setAttribute(
            'aria-expanded',
            expanded ? 'false' : 'true'
        );

        if (label) {
            label.textContent =
                expanded ?
                'Show More' :
                'Show Less';
        }

        if (icon) {
            icon.classList.toggle(
                'is-open',
                !expanded
            );
        }
    });
})();