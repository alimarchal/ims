# Marketplace listing kit (CodeCanyon / Envato style)

Material for publishing IMS as a downloadable item. Everything here is a draft for the author to review; prices,
support terms and the licence must be confirmed before submission.

| File | Use |
|---|---|
| [item-description.md](item-description.md) | Item page text (title, short pitch, sections, tags, category) |
| [features.md](features.md) | Feature bullets grouped by module |
| [requirements.md](requirements.md) | Server requirements and "compatible with" fields |
| [changelog.md](changelog.md) | Version history for the item page |
| [support-and-licence.md](support-and-licence.md) | Support policy and licence notes |
| [demo-credentials.md](demo-credentials.md) | Live-demo logins sheet |
| [screenshot-list.md](screenshot-list.md) | Ordered screenshot set and preview-image checklist |

Installation instructions for buyers: [../installation.md](../installation.md) (ship it as `documentation/` in the
download, together with the Urdu user guide PDF).

## Before submitting

- [ ] Add a `LICENSE` file that matches the marketplace licence (the repository has none yet).
- [ ] Replace the Laravel skeleton `CHANGELOG.md` at the repository root, or drop it from the package.
- [ ] Build the package from a clean clone: `composer install --no-dev -o`, `npm ci && npm run build`, then remove
      `node_modules/`, `.env`, `storage/logs/*`, `docs/screenshots/qa/` and any backups.
- [ ] Set up the live demo (see demo-credentials.md) with a nightly `ims:demo --force` reset.
- [ ] Create the 590×300 preview image and 80×80 icon (see screenshot-list.md).
- [ ] Confirm that `alimarchal/laravel-chart-of-accounts` may be redistributed under the same licence, or that buyers
      install it from GitHub through Composer (current setup).
