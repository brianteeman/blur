/**
 * Progressive image loading for the Joomla System - Blur plugin.
 *
 * @copyright Copyright (C) Brian Teeman
 * @license   GNU General Public License version 2 or later
 */

(() => {
    'use strict';

    /**
     * Load the full-size image and reveal it when the download completes.
     */
    const loadFullImage = (image) => {
        const source = image.dataset.blurSrc;

        if (!source || image.dataset.blurLoading === '1') {
            return;
        }

        image.dataset.blurLoading = '1';

        const fullImage = new Image();

        fullImage.decoding = 'async';

        fullImage.onload = () => {
            image.src = source;
            image.classList.add('blur-image-loaded');
            image.classList.remove('blur-image-error');

            delete image.dataset.blurSrc;
            delete image.dataset.blurLoading;
        };

        fullImage.onerror = () => {
            image.src = source;
            image.classList.add('blur-image-error');

            delete image.dataset.blurSrc;
            delete image.dataset.blurSrc;
            delete image.dataset.blurLoading;
        };

        fullImage.src = source;
    };

    /**
     * Start loading an image, respecting native lazy-loading intent.
     */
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
                        loadFullImage(image);
                    }
                });
            }, {
                rootMargin: '200px'
            });

            observer.observe(image);

            return;
        }

        loadFullImage(image);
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
