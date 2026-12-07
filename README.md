# Blur

A Joomla 6 system plugin that progressively loads local images using tiny, blurred WebP placeholders.

The aim is to make image-heavy pages feel faster: visitors can see a lightweight preview while the full image is downloaded.

## Goals

- Install and enable the plugin; no per-image configuration.
- Process existing local Joomla images automatically when their pages are visited.
- Generate and cache placeholders on demand.
- Never modify original images.
- Allow individual images to opt out with the `no-blur` or `blur-skip` class.
- Work with ordinary Joomla content, including articles, modules and template output.
- Use WebP for placeholders only. Original images are not converted.
- No external services or paid dependencies.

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
- Images in Joomla articles, modules and other rendered HTML, provided they use a local image URL.

Currently skipped:
- Images using `srcset` or `data-srcset`.
- Images inside `picture` elements.
- Remote images, SVGs, AVIF and data URLs.
- Images explicitly marked with the `no-blur` or `blur-skip` class.
- CSS background images and images inserted dynamically after the page has loaded.

Responsive images need dedicated handling so the plugin does not interfere with the browser's image selection. Support for responsive and dynamically inserted images can be added in a later development increment.

## Placeholder cache

Generated placeholders are stored in `images/blur-cache/`. The cache key includes the canonical source path, modification time, file size and placeholder settings. When the source image changes, a new cache entry is generated.

Original images are never overwritten. The plugin generates a 32px WebP preview using GD or Imagick and caches it for subsequent page views.

## Development

The plugin subscribes to Joomla's `onAfterRender` event and only processes frontend HTML responses. The image-processing service is kept separate from the plugin event class.

A GitHub Actions workflow checks PHP and JavaScript syntax on every push and pull request. A Joomla installation test suite has not yet been added.
