'use strict';

const navigationToggle = document.querySelector('.nav-toggle');
const navigationLinks = document.querySelector('.nav-links');

if (navigationToggle && navigationLinks) {
    navigationToggle.addEventListener('click', () => {
        const isOpen = navigationToggle.getAttribute('aria-expanded') === 'true';
        navigationToggle.setAttribute('aria-expanded', String(!isOpen));
        navigationLinks.classList.toggle('is-open', !isOpen);
    });

    navigationLinks.addEventListener('click', (event) => {
        const clickedLink = event.target instanceof Element ? event.target.closest('a') : null;
        if (clickedLink) {
            navigationToggle.setAttribute('aria-expanded', 'false');
            navigationLinks.classList.remove('is-open');
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            navigationToggle.setAttribute('aria-expanded', 'false');
            navigationLinks.classList.remove('is-open');
            navigationToggle.focus();
        }
    });
}

