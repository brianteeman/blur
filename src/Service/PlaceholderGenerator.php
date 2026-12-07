<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.blur
 *
 * @copyright   Copyright (C) Brian Teeman
 * @license     GNU General Public License version 2 or later
 */

namespace Teeman\Plugin\System\Blur\Service;

\defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;

/**
 * Creates and caches tiny WebP image placeholders.
 *
 * @since  0.1.0
 */
final class PlaceholderGenerator
{
    /**
     * Maximum width or height of a generated placeholder.
     */
    private const PLACEHOLDER_SIZE = 32;

    /**
     * WebP quality used for placeholders.
     */
    private const WEBP_QUALITY = 35;

    /**
     * Maximum source file size accepted for on-demand processing.
     */
    private const MAX_SOURCE_BYTES = 20_000_000;

    /**
     * Maximum number of source image pixels accepted for on-demand processing.
     */
    private const MAX_SOURCE_PIXELS = 16_000_000;

    /**
     * Generate a placeholder URL for a local image.
     *
     * Returns null when the image is remote, unsupported, unavailable, or
     * cannot be processed by the server.
     */
    public function generate(string $imageUrl): ?string
    {
        $source = $this->resolveLocalImage($imageUrl);

        if ($source === null) {
            return null;
        }

        // J2Commerce already creates tiny WebP derivatives beside product images.
        // Reuse them when they are available and newer than the source image.
        $existingPlaceholder = $this->findExistingPlaceholder($source);

        if ($existingPlaceholder !== null) {
            return $this->fileUrl($existingPlaceholder);
        }

        // A J2Commerce tiny image is already a lightweight preview; do not create
        // another placeholder for it.
        if (basename(dirname($source)) === 'tiny') {
            return null;
        }

        $modified = (string) @filemtime($source);
        $size = (string) @filesize($source);
        $cacheKey = hash(
            'sha256',
            $source . '|' . $modified . '|' . $size . '|' . self::PLACEHOLDER_SIZE . '|' . self::WEBP_QUALITY
        );

        $cacheDirectory = JPATH_ROOT . '/images/blur-cache';
        $cacheFile = $cacheDirectory . '/' . $cacheKey . '.webp';

        if (is_file($cacheFile) && filesize($cacheFile) > 0) {
            return $this->cacheUrl($cacheKey);
        }

        if (!is_dir($cacheDirectory) && !@mkdir($cacheDirectory, 0755, true) && !is_dir($cacheDirectory)) {
            return null;
        }

        $this->protectCacheDirectory($cacheDirectory);

        if (!$this->createPlaceholder($source, $cacheFile)) {
            return null;
        }

        return $this->cacheUrl($cacheKey);
    }

    /**
     * Get the intrinsic dimensions of a supported local image.
     *
     * @return  array{width:int,height:int}|null
     */
    public function getDimensions(string $imageUrl): ?array
    {
        $source = $this->resolveLocalImage($imageUrl);

        if ($source === null) {
            return null;
        }

        $imageInfo = @getimagesize($source);

        if ($imageInfo === false) {
            return null;
        }

        return [
            'width'  => (int) $imageInfo[0],
            'height' => (int) $imageInfo[1],
        ];
    }

    /**
     * Resolve a URL to a file inside the Joomla root.
     */
    private function resolveLocalImage(string $imageUrl): ?string
    {
        $imageUrl = trim($imageUrl);

        if ($imageUrl === '' || preg_match('#^(data:|blob:|javascript:|//)#i', $imageUrl)) {
            return null;
        }

        $parts = parse_url(html_entity_decode($imageUrl, ENT_QUOTES | ENT_HTML5, 'UTF-8'));

        if ($parts === false || (($parts['path'] ?? '') === '' && isset($parts['query']))) {
            return null;
        }

        $siteHost = parse_url(Uri::root(), PHP_URL_HOST);

        if (
            !empty($parts['host']) && strtolower($parts['host']) !== strtolower((string) $siteHost)
            || !empty($parts['scheme']) && !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
        ) {
            return null;
        }

        $path = rawurldecode($parts['path'] ?? '');

        if ($path === '' || str_contains($path, "\0")) {
            return null;
        }

        $basePath = trim(Uri::root(true), '/');

        if ($basePath !== '' && ($path === '/' . $basePath || str_starts_with($path, '/' . $basePath . '/'))) {
            $path = substr($path, strlen('/' . $basePath));
        }

        $relativePath = ltrim($path, '/');

        if ($relativePath === '') {
            return null;
        }

        $root = realpath(JPATH_ROOT);
        $file = realpath(JPATH_ROOT . '/' . $relativePath);

        if ($root === false || $file === false || !is_file($file)) {
            return null;
        }

        if (!str_starts_with($file, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }

        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));

        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            return null;
        }

        $imageInfo = @getimagesize($file);

        if (
            $imageInfo === false
            || !in_array($imageInfo['mime'] ?? '', ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)
            || (($imageInfo[0] ?? 0) * ($imageInfo[1] ?? 0)) > self::MAX_SOURCE_PIXELS
            || (filesize($file) ?: 0) > self::MAX_SOURCE_BYTES
        ) {
            return null;
        }

        return $file;
    }

    /**
     * Create the placeholder using GD, falling back to Imagick.
     */
    private function createPlaceholder(string $source, string $destination): bool
    {
        $temporaryFile = @tempnam(dirname($destination), 'blur-');

        if ($temporaryFile === false) {
            return false;
        }

        if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
            try {
                $contents = @file_get_contents($source);
                $original = $contents !== false ? @imagecreatefromstring($contents) : false;

                if ($original !== false) {
                    $width = imagesx($original);
                    $height = imagesy($original);

                    if ($width > 0 && $height > 0) {
                        $scale = min(self::PLACEHOLDER_SIZE / $width, self::PLACEHOLDER_SIZE / $height);
                        $targetWidth = max(1, (int) round($width * $scale));
                        $targetHeight = max(1, (int) round($height * $scale));
                        $placeholder = imagecreatetruecolor($targetWidth, $targetHeight);

                        imagealphablending($placeholder, false);
                        imagesavealpha($placeholder, true);
                        $transparent = imagecolorallocatealpha($placeholder, 0, 0, 0, 127);
                        imagefilledrectangle($placeholder, 0, 0, $targetWidth, $targetHeight, $transparent);

                        imagecopyresampled(
                            $placeholder,
                            $original,
                            0,
                            0,
                            0,
                            0,
                            $targetWidth,
                            $targetHeight,
                            $width,
                            $height
                        );

                        $created = @imagewebp($placeholder, $temporaryFile, self::WEBP_QUALITY);

                        imagedestroy($placeholder);
                        imagedestroy($original);

                        if ($created && is_file($temporaryFile) && filesize($temporaryFile) > 0) {
                            return $this->publishTemporaryFile($temporaryFile, $destination);
                        }

                        @unlink($temporaryFile);
                    } else {
                        imagedestroy($original);
                    }
                }
            } catch (\Throwable) {
                @unlink($temporaryFile);
            }
        }

        if (class_exists(\Imagick::class)) {
            try {
                $image = new \Imagick($source);
                $image->setIteratorIndex(0);
                $image->thumbnailImage(self::PLACEHOLDER_SIZE, self::PLACEHOLDER_SIZE, true, true);
                $image->setImageFormat('webp');
                $image->setImageCompressionQuality(self::WEBP_QUALITY);
                $created = $image->writeImage($temporaryFile);
                $image->clear();
                $image->destroy();

                if ($created && is_file($temporaryFile) && filesize($temporaryFile) > 0) {
                    return $this->publishTemporaryFile($temporaryFile, $destination);
                }
            } catch (\Throwable) {
                // An unsupported image or unavailable codec should not break page rendering.
            }
        }

        @unlink($temporaryFile);

        return false;
    }

    /**
     * Publish a completed temporary file, tolerating concurrent generation.
     */
    private function publishTemporaryFile(string $temporaryFile, string $destination): bool
    {
        if (@rename($temporaryFile, $destination)) {
            return true;
        }

        @unlink($temporaryFile);

        // Another request may have completed the same placeholder first.
        return is_file($destination) && filesize($destination) > 0;
    }

    /**
     * Find a J2Commerce tiny derivative for an original or thumbnail image.
     */
    private function findExistingPlaceholder(string $source): ?string
    {
        $directory = dirname($source);

        if (basename($directory) === 'tiny') {
            return null;
        }

        if (basename($directory) === 'thumbs') {
            $directory = dirname($directory);
        }

        $candidate = realpath($directory . '/tiny/' . pathinfo($source, PATHINFO_FILENAME) . '.webp');
        $root = realpath(JPATH_ROOT);

        if ($candidate === false || $root === false || !is_file($candidate)) {
            return null;
        }

        if (!str_starts_with($candidate, $root . DIRECTORY_SEPARATOR)) {
            return null;
        }

        $sourceModified = @filemtime($source);
        $candidateModified = @filemtime($candidate);

        if ($sourceModified === false || $candidateModified === false || $candidateModified < $sourceModified) {
            return null;
        }

        $imageInfo = @getimagesize($candidate);

        if (
            $imageInfo === false
            || ($imageInfo['mime'] ?? '') !== 'image/webp'
            || max((int) $imageInfo[0], (int) $imageInfo[1]) > 200
        ) {
            return null;
        }

        return $candidate;
    }

    /**
     * Return a public URL for an image file inside the Joomla root.
     */
    private function fileUrl(string $file): string
    {
        $root = realpath(JPATH_ROOT);

        if ($root === false) {
            return '';
        }

        $relativePath = ltrim(substr($file, strlen($root)), DIRECTORY_SEPARATOR);
        $relativePath = str_replace(DIRECTORY_SEPARATOR, '/', $relativePath);

        return rtrim(Uri::root(), '/') . '/' . $relativePath;
    }

    /**
     * Return the public URL of a cached placeholder.
     */
    private function cacheUrl(string $cacheKey): string
    {
        return rtrim(Uri::root(), '/') . '/images/blur-cache/' . $cacheKey . '.webp';
    }

    /**
     * Add basic directory protection files.
     */
    private function protectCacheDirectory(string $directory): void
    {
        $index = $directory . '/index.html';
        $rules = $directory . '/.htaccess';

        if (!is_file($index)) {
            @file_put_contents($index, '');
        }

        if (!is_file($rules)) {
            @file_put_contents(
                $rules,
                "<FilesMatch \"\\.(php|phtml|phar)$\">\n    Require all denied\n</FilesMatch>\n"
            );
        }
    }
}
