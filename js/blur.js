/**
 * Progressive image loading for the Joomla System - Blur plugin.
 *
 * @copyright Copyright (C) Brian Teeman
 * @license   GNU General Public License version 2 or later
 */

(() => {
    'use strict';

    const loadImage = (image) => {
        const originalSource = image.dataset.blurSrc;

        if (!originalSource || image.dataset.blurLoading === '1') {
            return;
        }

        image.dataset.blurLoading = '1';

        const fullImage = new Image();

        fullImage.onload = () => {
            image.src = originalSource;
            image.classList.add('blur-image-loaded');
            delete image.dataset.blurSrc;
            delete image.dataset.blurLoading;
        };

        fullImage.onerror = () => {
            image.src = originalSource;
            image.classList.add('blur-image-error');
            delete image.dataset.blurSrc;
            delete image.dataset.blurLoading;
        };

        fullImage.src = originalSource;
    };

    const observeImage = (image) => {
        if (image.dataset.blurObserved === '1') {
            return;
        }

        image.dataset.blurObserved = '1';

        if (image.loading === 'lazy' && 'IntersectionObserver' in window) {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        observer.unobserve(image);
                        loadImage(image);
                    }
                });
            }, {
                rootMargin: '200px'
            });

            observer.observe(image);

            return;
        }

        loadImage(image);
    };

    const initialise = () => {
        document.querySelectorAll('img[data-blur-src]').forEach(observeImage);
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialise, { once: true });
    } else {
        initialise();
    }
})();
