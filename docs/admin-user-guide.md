# MultanTech admin guide

This guide covers the current admin portal. Sign in through the organization’s configured admin entry point; this document does not include private URLs or credentials.

## Products

Open **My Products** to search and filter the catalog. Edit a product to change its title, description, category, brand, selling price, manual price override, availability, publication, SEO fields, and image gallery. Supplier cost and selling price are shown separately. A manual price or other manual product choice is kept when supplier sync runs.

For a product CSV, use `title,price` as required columns. `sku`, `image_url`, and `description` are optional. This tool creates new product records; it is not a backup restore and does not preview before importing. Review new products after upload.

## Orders

Open **My Orders** to search and filter orders. Use the order details page to check customer and address details, line items, payment information, status, and invoice. Customer details are private. Deleting an order also removes its order-item rows; use that action only when appropriate. The portal records an audit event.

## Banners and promotions

Open **My Banners and Promos** to add or edit homepage slides. Set desktop/mobile images, link, button text, alt text, order, active state, and supported schedule dates. Check the homepage after saving.

## Articles

Open **My Articles** to create and edit guides, update the slug and SEO fields, set publication status, and manage featured-image text. Drafts are not public. A changed article URL gets a redirect where supported. Preview the article before publishing.

## Store settings

Open **My Settings** to change the available pricing, delivery, business, advance-payment, and integration settings. Save changes, then review cart and checkout behavior in staging.

## Supplier synchronization

Open **My Supplier Sync** to review the latest run and configured connection state. A manual run contacts the configured supplier service; use it only when authorized. The current verified feed supports supplier IDs, product details, price, one image, brand/category mapping, and availability states. It does not provide a numeric stock quantity or a full image gallery. Manual selling-price overrides and gallery edits are retained. Never share supplier credentials in a report or screenshot.

## Export a backup

Open **Export Data** and choose **Create full business backup**. Recent password verification is required. The ZIP contains JSON datasets for catalog, orders, banners, articles, redirects, mappings, and allow-listed storefront settings. A full business backup includes customer names, contact details, addresses, and order history. Store it privately and share it only with people authorized to handle that information.

Passwords, administrator accounts, sessions, API keys, supplier credentials, AI keys, audit logs, IP addresses, and security settings are excluded. Version 1 includes gallery metadata but not local image files; keep the media files separately. The server must have PHP `ZipArchive` enabled, with upload limits configured for 100 MB.

## Upload or restore a backup

Open **Upload Data** and select a ZIP created by this admin portal. Only the documented version 1 format is supported. Uploading validates the archive and displays a preview; it does not change the store. Review the add/update/skip counts and missing/invalid records, then choose **Apply additive restore** if the preview is expected.

Restore adds records and does not delete current records. Existing products and orders are skipped to protect manual catalog choices and order history. Matching uses supplier IDs, exact slugs, order numbers, setting keys, and stored row IDs; products are never matched by title alone. Allow-listed storefront settings can be updated only after a verified private backup of the current store is made. If that backup cannot be completed, the restore stops.

The uploaded archive is staged privately and the preview expires after 30 minutes. Version 1 does not carry local image files, so review images after restoring to another installation. Use the separate product CSV tool only for new products; it is not a general spreadsheet importer or a backup restore.
