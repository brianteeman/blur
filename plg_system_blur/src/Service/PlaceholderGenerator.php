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
    private const MAX_SOURCE_PIXELS = 40_000_000;
    private const MEMORY_RESERVE = 32 * 1024 * 1024;
    private const MEMORY_PER_PIXEL = 8;

    /**
     * Generate a placeholder and return its URL and display dimensions.
     *
     * @return array{url:string,width:int,height:int}|null
     */
    public function generate(string $imageUrl): ?array
    {
        $resolved = $this->resolveLocalImage($imageUrl);

        if ($resolved === null) {
            return null;
        }

        $source = $resolved['path'];
        $info = $resolved['info'];

        $orientation = $this->getOrientation($source, $info['mime'] ?? '');
        $width = (int) $info[0];
        $height = (int) $info[1];

        if ($orientation >= 5 && $orientation <= 8) {
            [$width, $height] = [$height, $width];
        }

        $cacheKey = hash('sha256', $source . '|' . (string) @filemtime($source) . '|' . (string) @filesize($source) . '|32|35|2');
        $cacheDirectory = JPATH_ROOT . '/images/blur-cache';
        $cacheFile = $cacheDirectory . '/' . $cacheKey . '.webp';

        if (!is_file($cacheFile) || filesize($cacheFile) === 0) {
            if (!is_dir($cacheDirectory) && !@mkdir($cacheDirectory, 0755, true) && !is_dir($cacheDirectory)) {
                return null;
            }

            $this->protectCacheDirectory($cacheDirectory);

            if (!$this->createPlaceholder($source, $cacheFile, $orientation, (int) $info[0], (int) $info[1])) {
                return null;
            }
        }

        return ['url' => $this->cacheUrl($cacheKey), 'width' => $width, 'height' => $height];
    }

    /**
     * Resolve a URL to a file inside the Joomla root.
     */
    /**
     * @return array{path:string,info:array}|null
     */
    private function resolveLocalImage(string $imageUrl): ?array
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

        return ['path' => $file, 'info' => $imageInfo];
    }

    /**
     * Read EXIF orientation for JPEG files when the EXIF extension is available.
     */
    private function getOrientation(string $source, string $mime): int
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return 1;
        }

        try {
            $exif = @exif_read_data($source, 'IFD0');

            return isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
        } catch (\Throwable) {
            return 1;
        }
    }

    /**
     * Estimate whether decoding can fit within PHP's configured memory limit.
     */
    private function hasEnoughMemory(string $source, int $width, int $height): bool
    {
        $limit = trim((string) ini_get('memory_limit'));

        if ($limit === '' || $limit === '-1') {
            return true;
        }

        if (!preg_match('/^([0-9]+)\\s*([KMG]?)$/i', $limit, $matches)) {
            return true;
        }

        $bytes = (int) $matches[1] * match (strtoupper($matches[2] ?? '')) {
            'G' => 1024 * 1024 * 1024,
            'M' => 1024 * 1024,
            'K' => 1024,
            default => 1,
        };

        $estimate = ($width * $height * self::MEMORY_PER_PIXEL)
            + (int) filesize($source)
            + self::MEMORY_RESERVE;

        return $estimate <= ($bytes - memory_get_usage(true));
    }

    /**
     * Create the placeholder using GD, falling back to Imagick.
     */
    private function createPlaceholder(string $source, string $destination, int $orientation, int $sourceWidth, int $sourceHeight): bool
    {
        if (!$this->hasEnoughMemory($source, $sourceWidth, $sourceHeight)) {
            return false;
        }

        $temporaryFile = @tempnam(dirname($destination), 'blur-');

        if ($temporaryFile === false) {
            return false;
        }

        if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
            try {
                $contents = @file_get_contents($source);
                $original = $contents !== false ? @imagecreatefromstring($contents) : false;
                unset($contents);

                if ($original !== false) {
                    switch ($orientation) {
                        case 2:
                            imageflip($original, IMG_FLIP_HORIZONTAL);
                            break;
                        case 3:
                            $original = $this->rotateImage($original, 180);
                            break;
                        case 4:
                            imageflip($original, IMG_FLIP_VERTICAL);
                            break;
                        case 5:
                            $original = $this->rotateImage($original, 90);
                            imageflip($original, IMG_FLIP_HORIZONTAL);
                            break;
                        case 6:
                            $original = $this->rotateImage($original, -90);
                            break;
                        case 7:
                            $original = $this->rotateImage($original, -90);
                            imageflip($original, IMG_FLIP_HORIZONTAL);
                            break;
                        case 8:
                            $original = $this->rotateImage($original, 90);
                            break;
                    }

                    $width = imagesx($original);
                    $height = imagesy($original);
                    $scale = min(self::PLACEHOLDER_SIZE / $width, self::PLACEHOLDER_SIZE / $height);
                    $targetWidth = max(1, (int) round($width * $scale));
                    $targetHeight = max(1, (int) round($height * $scale));
                    $placeholder = imagecreatetruecolor($targetWidth, $targetHeight);

                    imagealphablending($placeholder, false);
                    imagesavealpha($placeholder, true);
                    $transparent = imagecolorallocatealpha($placeholder, 0, 0, 0, 127);
                    imagefilledrectangle($placeholder, 0, 0, $targetWidth, $targetHeight, $transparent);
                    imagecopyresampled($placeholder, $original, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);

                    $created = @imagewebp($placeholder, $temporaryFile, self::WEBP_QUALITY);
                    unset($placeholder, $original);

                    if ($created && is_file($temporaryFile) && filesize($temporaryFile) > 0) {
                        return $this->publishTemporaryFile($temporaryFile, $destination);
                    }
                }
            } catch (\Throwable) {
                @unlink($temporaryFile);
            }
        }

        if (class_exists(\Imagick::class)) {
            try {
                $image = new \Imagick();
                $image->setResourceLimit(\Imagick::RESOURCETYPE_MEMORY, 128 * 1024 * 1024);
                $image->setResourceLimit(\Imagick::RESOURCETYPE_MAP, 256 * 1024 * 1024);
                $image->readImage($source);
                $image->setIteratorIndex(0);

                if (method_exists($image, 'autoOrientImage')) {
                    $image->autoOrientImage();
                }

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
     * Rotate a GD image, retaining the original if rotation fails.
     */
    private function rotateImage(\GdImage $image, int $angle): \GdImage
    {
        $rotated = imagerotate($image, $angle, 0);

        return $rotated === false ? $image : $rotated;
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
                "<FilesMatch \"\.(php|phtml|phar)$\">\n    Require all denied\n</FilesMatch>\n"
            );
        }
    }
}
