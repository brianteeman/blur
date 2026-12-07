/**
 * Progressive image loading for the Joomla System - Blur plugin.
 *
 * @copyright Copyright (C) Brian Teeman
 * @license   GNU General Public License version 2 or later
 */

(() => {
    'use strict';

    const j2commerceImageSelector = [
        'img.j2commerce-product-main-image',
        'img[class*="j2commerce-product-main-image-"]',
        'img.j2commerce-item-additionalimage'
    ].join(',');

    const generations = new WeakMap();

    const nextGeneration = (image) => {
        const generation = (generations.get(image) || 0) + 1;
        generations.set(image, generation);

        return generation;
    };

    const isCurrentGeneration = (image, generation) => generations.get(image) === generation;

    /**
     * Find the conventional J2Commerce tiny WebP derivative for an image URL.
     */
    const getTinySource = (source) => {
        try {
            const url = new URL(source, document.baseURI);

            if (
                !['http:', 'https:'].includes(url.protocol)
                || url.origin !== window.location.origin
            ) {
                return null;
            }

            const parts = url.pathname.split('/');
            const filename = parts.pop();
            const folder = parts[parts.length - 1];

            if (
                folder === 'tiny'
                || !/\.(jpe?g|png|gif|webp)$/i.test(filename)
            ) {
                return null;
            }

            if (folder === 'thumbs') {
                parts.pop();
            }

            const basename = filename.replace(/\.[^.]+$/, '');

            if (!basename) {
                return null;
            }

            parts.push('tiny', basename + '.webp');
            url.pathname = parts.join('/');
            url.search = '';
            url.hash = '';

            return url.href;
        } catch (error) {
            return null;
        }
    };

    /**
     * Load the full-size image and reveal it when the download completes.
     */
    const loadFullImage = (image, source, generation) => {
        const fullImage = new Image();

        fullImage.decoding = 'async';

        fullImage.onload = () => {
            if (!isCurrentGeneration(image, generation)) {
                return;
            }

            image.dataset.blurCurrentSrc = source;
            image.src = source;
            image.classList.add('blur-image-loaded');
            image.classList.remove('blur-image-error');

            delete image.dataset.blurSrc;
            delete image.dataset.blurPlaceholderSrc;
            delete image.dataset.blurLoading;
        };

        fullImage.onerror = () => {
            if (!isCurrentGeneration(image, generation)) {
                return;
            }

            image.dataset.blurCurrentSrc = source;
            image.src = source;
            image.classList.add('blur-image-error');

            delete image.dataset.blurSrc;
            delete image.dataset.blurPlaceholderSrc;
            delete image.dataset.blurLoading;
        };

        fullImage.src = source;
    };

    /**
     * Load the original source recorded by the PHP response transformer.
     */
    const loadInitialImage = (image) => {
        const originalSource = image.dataset.blurSrc;

        if (
            !originalSource
            || image.dataset.blurPendingSrc
            || (image.dataset.blurCurrentSrc && image.dataset.blurCurrentSrc !== originalSource)
        ) {
            return;
        }

        const generation = nextGeneration(image);

        image.dataset.blurLoading = '1';
        image.dataset.blurCurrentSrc = originalSource;
        image.dataset.blurPlaceholderSrc = image.getAttribute('src');

        loadFullImage(image, originalSource, generation);
    };

    /**
     * Handle an image added or changed by J2Commerce after the initial response.
     *
     * J2Commerce creates a tiny WebP derivative beside product images. If it
     * exists, use it as the temporary preview while the new variant image loads.
     */
    const loadDynamicImage = (image) => {
        if (image.hasAttribute('srcset') || image.closest('picture')) {
            return;
        }

        const source = image.getAttribute('src');

        if (
            !source
            || source === image.dataset.blurCurrentSrc
            || source === image.dataset.blurPlaceholderSrc
        ) {
            return;
        }

        const generation = nextGeneration(image);
        const tinySource = getTinySource(source);

        if (!tinySource) {
            image.dataset.blurCurrentSrc = source;
            image.classList.add('blur-image-loaded');
            image.classList.remove('blur-image-error');
            delete image.dataset.blurPendingSrc;
            delete image.dataset.blurLoading;
            return;
        }

        image.dataset.blurPendingSrc = source;
        image.dataset.blurLoading = '1';

        const tinyImage = new Image();

        tinyImage.onload = () => {
            if (
                !isCurrentGeneration(image, generation)
                || image.getAttribute('src') !== source
            ) {
                return;
            }

            image.classList.remove('blur-image-loaded', 'blur-image-error');
            image.classList.add('blur-image');
            image.dataset.blurCurrentSrc = source;
            image.dataset.blurPlaceholderSrc = tinySource;
            delete image.dataset.blurPendingSrc;
            image.src = tinySource;

            loadFullImage(image, source, generation);
        };

        tinyImage.onerror = () => {
            if (!isCurrentGeneration(image, generation)) {
                return;
            }

            image.dataset.blurCurrentSrc = source;
            image.classList.add('blur-image-loaded');
            image.classList.remove('blur-image-error');
            delete image.dataset.blurPendingSrc;
            delete image.dataset.blurLoading;
        };

        tinyImage.src = tinySource;
    };

    /**
     * Start initial images, respecting native lazy-loading intent.
     */
    const observeInitialImage = (image) => {
        if (image.dataset.blurObserved === '1') {
            return;
        }

        image.dataset.blurObserved = '1';

        if (image.loading === 'lazy' && 'IntersectionObserver' in window) {
            const observer = new IntersectionObserver((entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        observer.unobserve(image);
                        loadInitialImage(image);
                    }
                });
            }, {
                rootMargin: '200px'
            });

            observer.observe(image);

            return;
        }

        loadInitialImage(image);
    };

    const initialise = (root = document) => {
        if (root instanceof HTMLImageElement && root.matches('img[data-blur-src]')) {
            observeInitialImage(root);
        }

        root.querySelectorAll('img[data-blur-src]').forEach(observeInitialImage);
    };

    /**
     * Watch J2Commerce galleries for variant image changes and newly inserted slides.
     */
    const observeJ2CommerceGalleries = () => {
        if (!('MutationObserver' in window)) {
            return;
        }

        const observer = new MutationObserver((mutations) => {
            mutations.forEach((mutation) => {
                if (mutation.type === 'attributes') {
                    const image = mutation.target;

                    if (
                        image instanceof HTMLImageElement
                        && image.matches(j2commerceImageSelector)
                    ) {
                        loadDynamicImage(image);
                    }

                    return;
                }

                mutation.addedNodes.forEach((node) => {
                    if (!(node instanceof Element)) {
                        return;
                    }

                    if (node.matches('img[data-blur-src]')) {
                        observeInitialImage(node);
                    } else if (node.matches(j2commerceImageSelector)) {
                        loadDynamicImage(node);
                    }

                    node.querySelectorAll('img[data-blur-src]').forEach(observeInitialImage);
                    node.querySelectorAll(j2commerceImageSelector).forEach((image) => {
                        if (!image.hasAttribute('data-blur-src')) {
                            loadDynamicImage(image);
                        }
                    });
                });
            });
        });

        observer.observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['src'],
            childList: true,
            subtree: true
        });
    };

    const initialisePlugin = () => {
        initialise();
        observeJ2CommerceGalleries();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialisePlugin, { once: true });
    } else {
        initialisePlugin();
    }
})();
