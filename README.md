# Blur

A Joomla 6 system plugin that progressively loads local images using tiny, blurred WebP placeholders.

The aim is to make image-heavy pages feel faster: visitors can see a lightweight preview while the full image is downloaded.

## Goals

- Install and enable the plugin; no per-product or per-image configuration.
- Process existing local images automatically when their pages are visited.
- Generate and cache placeholders on demand.
- Never modify original images.
- Exclude common logos, icons, avatars and images explicitly marked `no-blur` or `blur-skip`.
- Work independently of the ecommerce extension, with J2Commerce v6 as the primary integration target.
- Support Joomla articles, modules, product listings, product pages and galleries.
- Use WebP for placeholders only. Original images are not converted.
- No AVIF conversion, external services or paid dependencies.

## Repository layout

```text
blur/
├── blur.xml
├── services/
│   └── provider.php
├── src/
│   ├── Extension/
│   │   └── Blur.php
│   └── Service/
│       └── PlaceholderGenerator.php
├── language/
│   └── en-GB/
│       ├── plg_system_blur.ini
│       └── plg_system_blur.sys.ini
├── js/
│   └── blur.js
├── css/
│   └── blur.css
├── README.md
└── LICENSE
```

## Requirements

- Joomla 6
- PHP 8.3 or later
- GD with WebP support, or Imagick with WebP support

If image processing is unavailable or an image cannot be processed, the plugin leaves that image unchanged.

## Current implementation status

The first development increment establishes the installable plugin and the initial blur-up pipeline.

Currently processed:
- Local JPEG, PNG, GIF and WebP images referenced by ordinary `img[src]` elements.
- J2Commerce images reuse an existing, sufficiently small `tiny/*.webp` derivative when one is available.
- Otherwise, a 32px WebP placeholder is generated using GD or Imagick.

Currently skipped:
- Images using `srcset` or `data-srcset`.
- Remote images, SVGs, AVIF and data URLs.
- Dynamically inserted non-J2Commerce images without an existing tiny derivative.
- CSS background images.

These exclusions are intentional: responsive images need dedicated handling so the plugin does not interfere with the browser's image selection. J2Commerce product galleries are watched for variant image changes; when the matching tiny WebP derivative exists, it is used while the new full-size image loads.

## Placeholder cache

Generated placeholders are stored in `images/blur-cache/`. The cache key includes the canonical source path, modification time, file size and placeholder settings. When the source image changes, a new cache entry is generated. Existing J2Commerce tiny derivatives are reused only when they are WebP files, no larger than 200px on either side, and at least as new as the source image.

Original images are never overwritten.

## Development

The plugin subscribes to Joomla's `onAfterRender` event and only processes frontend HTML responses. The image-processing service is kept separate from the plugin event class.

A GitHub Actions workflow checks PHP and JavaScript syntax on every push and pull request. A Joomla installation and J2Commerce integration test suite has not yet been added.
