# Support and licence (draft for the author to confirm)

## Support

Item support (per marketplace policy) covers:

- Answering questions about how to use the features described on the item page
- Help with reported bugs and problems
- Updates that keep the item working and fix security issues

Not included:

- Installation on the buyer's server (offer as a paid service if wanted)
- Customisation, new features or third-party integrations (WhatsApp Business API set-up, SMS gateway contracts)
- Problems caused by hosting that does not meet [requirements.md](requirements.md) (for example shared hosting without SSH or PostgreSQL)

Response time: **[to be set, e.g. within 2 business days, Monday–Friday, PKT]**.
Contact: **[support e-mail / item comments / support form]**.

Before contacting support, buyers should run `php artisan ims:doctor` and include its output, the PHP and PostgreSQL
versions and the last lines of `storage/logs/laravel.log` (without personal data).

## Licence

- Sold under the marketplace's standard licences (Regular / Extended). In short, from the marketplace terms: a Regular
  licence covers one end product used by the buyer or one client, with no charge to end users; charging end users
  (for example a hosted subscription service) needs an Extended licence. Check the current marketplace terms before
  publishing; this summary is not legal advice.
- The repository currently has **no `LICENSE` file**; add one that matches the chosen licence before release.
- Third-party packages keep their own licences (Laravel, React and most dependencies are MIT;
  `mpdf/mpdf` is GPL-2.0-only — review its compatibility with the chosen licence, or switch PDF output to dompdf where
  possible). Run `composer licenses` and `npx license-checker --summary` to produce the full list for the package.
- `alimarchal/laravel-chart-of-accounts` is the author's own package; state its licence in the package documentation.
- Fonts: Noto Nastaliq Urdu and Inter are SIL Open Font License 1.1.
- Demo data, names and pictures in screenshots are synthetic.
