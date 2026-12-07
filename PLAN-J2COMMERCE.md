# J2Commerce support plan — next version

## Objective

Add first-class support for product images rendered by J2Commerce, while keeping Blur a general-purpose Joomla image-loading plugin. J2Commerce support should be an additional integration layer, not a fork of the core placeholder and loading pipeline.

This work is planned for the next version. It is not part of the initial release.

## Guiding principles

- Keep ordinary Joomla image processing working independently of J2Commerce.
- Reuse the existing placeholder generator, cache, validation and frontend loading behaviour wherever possible.
- Do not modify product records, media files, product descriptions or templates stored in the database.
- Do not introduce a hard dependency on J2Commerce for sites that do not use it.
- Do not assume a particular J2Commerce template override or HTML structure without testing supported versions.
- Preserve responsive image behaviour. Do not replace only `src` when a product image is governed by `srcset`, `<picture>` or lazy-loading attributes.
- Make it possible to disable J2Commerce handling without disabling Blur for ordinary Joomla images.

## Phase 1 — discovery and compatibility research

Before implementation:

1. Identify the supported J2Commerce versions and Joomla versions.
2. Inspect the product image rendering paths: product detail, category/listing, related products, featured products, cart and any product modules.
3. Establish which image fields and generated URLs are used in each context, including thumbnails and image variants.
4. Record the actual markup emitted by the default J2Commerce views and relevant modules.
5. Determine whether J2Commerce exposes events, layout overrides or other supported extension points suitable for integration.
6. Check how J2Commerce represents responsive images, lazy-loading and alternate image galleries.
7. Build a small compatibility matrix covering the supported J2Commerce versions and rendering contexts.

**Deliverable:** a documented set of integration points and representative HTML fixtures. No J2Commerce-specific code should be written until these are understood.

## Phase 2 — integration design

Choose the least intrusive supported integration point. Prefer a documented J2Commerce event or rendering API where one exists. Use final-HTML processing only as a fallback, and then scope it narrowly to positively identified J2Commerce product image markup.

Design the integration so that it can identify:
- Product primary images.
- Product listing and category thumbnails.
- Related/upsell/cross-sell images.
- Product gallery images, including alternate images.
- Product images in modules and other J2Commerce widgets.

Avoid relying solely on CSS class names that may change between releases. Where markup identification is unavoidable, isolate selectors and compatibility rules in one integration service.

## Phase 3 — safe source and responsive image handling

For each supported image context:

1. Identify the real original image URL and any thumbnail URL.
2. Preserve the complete source-selection logic, including `srcset`, `sizes`, `<picture>` and lazy-loading attributes.
3. Decide whether the placeholder should be generated from the original asset or from the already-generated thumbnail. Prefer the smallest suitable source that preserves the displayed crop and aspect ratio.
4. Preserve `width`, `height`, CSS sizing and crop behaviour so the placeholder does not cause layout shifts.
5. Handle gallery switching and image zoom/lightbox behaviour without leaving a stale placeholder or stale source.
6. Exclude remote, unsupported or unresolvable media safely.

Do not mark a product image as successfully processed unless the replacement preserves the browser's intended image selection and display dimensions.

## Phase 4 — implementation

- Add a dedicated J2Commerce integration service under the plugin's source tree.
- Keep the core placeholder generator independent of J2Commerce classes.
- Add a separate opt-in/enable setting for J2Commerce integration, defaulting to enabled only when the integration is available (final default to be settled during design).
- Detect J2Commerce availability without causing errors when it is not installed or enabled.
- Reuse the existing cache and image validation pipeline.
- Ensure generated cache keys distinguish different source assets and relevant output settings.
- Add clear debug logging for skipped or unsupported product-image markup, without logging sensitive data.
- Keep opt-out classes available for product images.

## Phase 5 — testing

Test each supported context across the compatibility matrix:

- Product detail primary image and alternate gallery images.
- Category and product listing thumbnails.
- Related, upsell and cross-sell products.
- Product images rendered by modules.
- Different image formats and image sizes.
- Responsive markup, multiple `srcset` candidates and `<picture>`.
- Lazy-loaded images and images loaded after gallery interaction.
- Missing images, remote images and invalid image paths.
- JavaScript disabled and failed image downloads.
- Cache reuse and regeneration after an image changes.
- No visible layout shift during placeholder-to-original replacement.
- No changes to product records, source files or generated J2Commerce thumbnails.

Test with the default J2Commerce output first, then representative template overrides. Confirm the normal non-commerce Joomla image behaviour remains unchanged.

## Phase 6 — documentation and release

- Document tested J2Commerce/Joomla version combinations.
- Explain which product image locations are supported and which are not.
- Document any integration setting and opt-out behaviour.
- Update the README, changelog and update manifest.
- Build and install the release ZIP on a clean Joomla site with and without J2Commerce installed.

## Acceptance criteria

J2Commerce support is ready when product images in the documented supported contexts use the same placeholder pipeline as ordinary Joomla images, without breaking responsive source selection, galleries, lazy-loading, sizing or the underlying product data. Sites without J2Commerce must continue to work exactly as they do with the first release.

## Explicitly out of scope unless separately agreed

- Rewriting J2Commerce templates or database content.
- Converting or resizing original product images.
- Taking ownership of J2Commerce image generation.
- Promising support for third-party overrides that have not been tested.
- Extending support to unrelated commerce extensions as part of this integration.
