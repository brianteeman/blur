<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.blur
 *
 * @copyright   Copyright (C) Brian Teeman
 * @license     GNU General Public License version 2 or later
 */

namespace Teeman\Plugin\System\Blur\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\SubscriberInterface;
use Teeman\Plugin\System\Blur\Service\PlaceholderGenerator;

/**
 * Progressive image loading system plugin.
 *
 * @since  0.1.0
 */
final class Blur extends CMSPlugin implements SubscriberInterface
{
    /**
     * Returns the events this plugin subscribes to.
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterRender' => 'onAfterRender',
        ];
    }

    /**
     * Process frontend HTML after it has been rendered.
     */
    public function onAfterRender(): void
    {
        $app = $this->getApplication();

        if (!$app->isClient('site')) {
            return;
        }

        $document = $app->getDocument();

        if (!$document || $document->getType() !== 'html') {
            return;
        }

        $body = $app->getBody();

        if (stripos($body, '<img') === false) {
            return;
        }

        $generator = new PlaceholderGenerator();
        $processed = 0;
        $originalBody = $body;
        $scanPosition = 0;
        $insidePicture = false;

        $body = preg_replace_callback(
            '/<img\b[^>]*>/i',
            function (array $matches) use (&$processed, $originalBody, $generator, &$scanPosition, &$insidePicture): string {
                $tag = $matches[0][0];
                $offset = $matches[0][1];

                // Track picture elements without repeatedly scanning the whole response.
                $between = substr($originalBody, $scanPosition, $offset - $scanPosition);
                $pictureOpen = strripos($between, '<picture');
                $pictureClose = strripos($between, '</picture>');

                if ($pictureOpen !== false || $pictureClose !== false) {
                    $insidePicture = $pictureOpen !== false && ($pictureClose === false || $pictureOpen > $pictureClose);
                }

                $scanPosition = $offset + strlen($tag);

                // Leave images inside picture elements to the browser's responsive image selection.
                if ($insidePicture) {
                    return $tag;
                }

                // Do not interfere with responsive image selection in this first pass.
                if (preg_match('/\s(srcset|data-srcset)\s*=/i', $tag)) {
                    return $tag;
                }

                // Images already processed by another implementation are left alone.
                if (preg_match('/\sdata-blur-src\s*=/i', $tag)) {
                    return $tag;
                }

                if (!preg_match('/\ssrc\s*=\s*(["\'])(.*?)\1/i', $tag, $srcMatch)) {
                    return $tag;
                }

                $originalSrc = html_entity_decode($srcMatch[2], ENT_QUOTES | ENT_HTML5, 'UTF-8');

                // Resolve relative image URLs against Joomla's site root, not the current page URL.
                if (!preg_match('#^(?:[a-z][a-z0-9+.-]*:|//|/)#i', $originalSrc)) {
                    $originalSrc = rtrim(Uri::root(), '/') . '/' . ltrim($originalSrc, '/');
                }

                if ($this->isExcludedImage($tag)) {
                    return $tag;
                }

                $placeholder = $generator->generate($originalSrc);
                $dimensions = $generator->getDimensions($originalSrc);

                if ($placeholder === null || $dimensions === null) {
                    return $tag;
                }

                $originalTag = $tag;
                $escapedOriginal = htmlspecialchars($originalSrc, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $escapedPlaceholder = htmlspecialchars($placeholder, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

                $tag = preg_replace(
                    '/(\ssrc\s*=\s*)(["\']).*?\2/i',
                    '$1"' . $escapedPlaceholder . '"',
                    $tag,
                    1
                );

                $tag = preg_replace('/\s*\/?>$/', '', $tag);
                $tag = $this->addClass($tag, 'blur-image');

                if (!preg_match('/\\swidth\\s*=/i', $tag)) {
                    $tag .= ' width="' . (int) $dimensions['width'] . '"';
                }

                if (!preg_match('/\\sheight\\s*=/i', $tag)) {
                    $tag .= ' height="' . (int) $dimensions['height'] . '"';
                }

                $tag = $this->addStyle($tag, 'aspect-ratio: ' . (int) $dimensions['width'] . ' / ' . (int) $dimensions['height']);

                $tag .= ' data-blur-src="' . $escapedOriginal . '">';

                $processed++;

                // The original image remains available when JavaScript is disabled.
                return $tag . '<noscript>' . $originalTag . '</noscript>';
            },
            $originalBody,
            -1,
            $matchCount,
            PREG_OFFSET_CAPTURE
        );

        if (!is_string($body) || $processed === 0) {
            return;
        }

        $app->setBody($this->injectAssets($body));
    }

    /**
     * Check whether an image has explicitly opted out of processing.
     */
    private function isExcludedImage(string $tag): bool
    {
        if (!preg_match("/\\sclass\\s*=\\s*([\"'])(.*?)\\1/i", $tag, $classMatch)) {
            return false;
        }

        return (bool) preg_match('/(?:^|\\s)(no-blur|blur-skip)(?:\\s|$)/i', $classMatch[2]);
    }

    /**
     * Add a class to an image tag without discarding existing classes.
     */
    private function addClass(string $tag, string $class): string
    {
        if (preg_match('/\sclass\s*=\s*(["\'])(.*?)\1/i', $tag, $classMatch)) {
            $classes = trim($classMatch[2] . ' ' . $class);

            return preg_replace(
                '/\sclass\s*=\s*(["\']).*?\1/i',
                ' class="' . htmlspecialchars($classes, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"',
                $tag,
                1
            );
        }

        return $tag . ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"';
    }

    /**
     * Add a CSS declaration to an image without discarding existing inline styles.
     */
    private function addStyle(string $tag, string $declaration): string
    {
        if (preg_match('/\\sstyle\\s*=\\s*(["\'])(.*?)\\1/i', $tag, $styleMatch)) {
            $styles = rtrim(trim($styleMatch[2]), ';');

            return preg_replace(
                '/\\sstyle\\s*=\\s*(["\']).*?\\1/i',
                ' style="' . htmlspecialchars($styles . '; ' . $declaration, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"',
                $tag,
                1
            );
        }

        return $tag . ' style="' . htmlspecialchars($declaration, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '"';
    }

    /**
     * Add the frontend assets after the document has been rendered.
     *
     * onAfterRender runs after the Web Asset Manager has rendered the document
     * head, so the tags are inserted into the final HTML response directly.
     */
    private function injectAssets(string $body): string
    {
        $pluginUrl = rtrim(Uri::root(true), '/') . '/media/plg_system_blur';
        $stylePath = JPATH_ROOT . '/media/plg_system_blur/css/blur.css';
        $scriptPath = JPATH_ROOT . '/media/plg_system_blur/js/blur.js';
        $styleVersion = is_file($stylePath) ? (string) filemtime($stylePath) : '0.1.0';
        $scriptVersion = is_file($scriptPath) ? (string) filemtime($scriptPath) : '0.1.0';

        $assets = sprintf(
            '<link rel="stylesheet" href="%1$s/css/blur.css?v=%3$s">'
            . "\n"
            . '<script src="%2$s/js/blur.js?v=%4$s" defer></script>'
            . "\n"
            . '<noscript><style>img.blur-image{display:none!important}</style></noscript>',
            htmlspecialchars($pluginUrl, ENT_QUOTES, 'UTF-8'),
            htmlspecialchars($pluginUrl, ENT_QUOTES, 'UTF-8'),
            $styleVersion,
            $scriptVersion
        );

        if (stripos($body, '</head>') !== false) {
            return preg_replace('/<\/head>/i', $assets . "\n</head>", $body, 1);
        }

        if (stripos($body, '</body>') !== false) {
            return preg_replace('/<\/body>/i', $assets . "\n</body>", $body, 1);
        }

        return $assets . $body;
    }
}
