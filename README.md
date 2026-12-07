# Blur

A Joomla 6 system plugin that progressively loads local images using tiny, blurred WebP placeholders.

Blur gives visitors an immediate preview while the full-size image downloads. The original image is then revealed with a smooth transition. It works automatically with ordinary Joomla-rendered image elements; no content changes or per-image configuration are required.

## Features

- Generates tiny (maximum 32px) WebP placeholders on demand.
- Replaces supported local image sources while the full image loads.
- Fades from the blurred placeholder to the original image.
- Preserves the original image dimensions and aspect ratio to avoid layout shifts.
- Respects native lazy-loading and uses IntersectionObserver for images marked `loading="lazy"`.
- Caches generated placeholders in `images/blur-cache/`.
- Never modifies or converts original images.
- Allows individual images to opt out using the `no-blur` or `blur-skip` CSS class.
- Uses reduced-motion preferences to disable the transition when requested.
- Requires no external service.

## Requirements

- Joomla 6
- PHP 8.3 or later
- GD with WebP support, or Imagick with WebP support

If the server cannot process an image, the plugin leaves it unchanged. Placeholder generation is limited to source images no larger than 20 MB and 40 million pixels.

## Installation

1. Download `plg_system_blur.zip` from the [GitHub Releases](https://github.com/brianteeman/blur/releases) page.
2. In Joomla, go to **System → Install → Extensions** and install the ZIP.
3. Go to **System → Plugins**, find **System - Blur**, and enable it.

The plugin has no required configuration.

## Opting out individual images

Add either `no-blur` or `blur-skip` to an image's class attribute:

```html
<img src="/images/example.jpg" alt="Example" class="no-blur">
```

Existing classes are retained. The opt-out applies to that image only.

## What is processed

Blur currently processes ordinary `<img src="…">` elements in frontend HTML, including images rendered in articles, modules and template output, when the source is a supported local image.

Supported source formats are JPEG, PNG, GIF and WebP. Placeholders are WebP regardless of the original format.

The following are deliberately left untouched in this version:

- Images inside a `<picture>` element.
- Images using `srcset` or `data-srcset`.
- Remote images and data/blob URLs.
- SVG and AVIF images.
- CSS background images.
- Images inserted dynamically after the page has rendered.

Responsive image support needs to account for the browser's source selection and is not approximated by changing only the `src` attribute. J2Commerce-specific image handling is also not included in this release; it is planned for a subsequent version.

## Placeholder cache

Generated files are stored in `images/blur-cache/`. The cache key is based on the resolved source file, its modification time and size, and the placeholder generation settings. When the original file changes, a new cache entry is generated.

The cache is shared by page views and prevents the server from regenerating the same placeholder on every request. Original images are never overwritten.

## How it works

The system plugin examines the final frontend HTML response and updates eligible image tags. The placeholder generator resolves local image paths within the Joomla installation, validates the image type and size, and creates a small WebP preview using GD or Imagick.

The plugin adds the original source as a data attribute. The frontend script loads the full image and swaps it in when the download completes. CSS provides the blur-to-sharp transition. The original image remains available through a `noscript` fallback when JavaScript is disabled.

## Development

The installable extension lives in `plg_system_blur/`. The repository also contains the update manifest, documentation, and GitHub Actions workflows.

The current workflow checks PHP and JavaScript syntax. Automated Joomla browser/integration tests have not yet been added.

## Making a release

Releases are built and published automatically by GitHub Actions when a version tag is pushed. The workflow creates the installable `plg_system_blur.zip` from the contents of `plg_system_blur/` and attaches it to a GitHub Release. Joomla's update manifest points to the ZIP attached to the latest release.

To publish a release:

1. Update the version number in all three files: `plg_system_blur/blur.xml`, `update.xml`, and `plg_system_blur/changelog.xml`.
2. Update the release date and release notes in `plg_system_blur/changelog.xml`.
3. Commit and push those changes to `main`.
4. Create and push a tag matching the version, prefixed with `v`. For example, for version `1.0`:

   ```bash
   git tag v1.0
   git push origin v1.0
   ```

5. Check the **Actions** tab on GitHub to confirm that the release workflow completed. The workflow creates the GitHub Release and uploads `plg_system_blur.zip`.

Do not create the GitHub Release or upload the ZIP manually; pushing the version tag triggers the release workflow.

## License

GNU General Public License version 2 or later. See [LICENSE](LICENSE).
