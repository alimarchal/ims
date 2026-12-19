# Certificate engine

Pure rendering engine (no database): `CertificateData` + template key -> PDF bytes via mPDF. Lives in `app/Services/Certificates`.

## API
```php
use App\Services\Certificates\{CertificateData, CertificateRenderer, CertificateTemplates, CertificatePreview, VerificationResult};

$data = CertificateData::fromArray($issue->snapshot);      // or new CertificateData(...), or CertificateData::sample('ur')
$pdf  = (new CertificateRenderer)->pdf($data, 'royal_blue', blackAndWhite: false);   // string, starts with %PDF
CertificateTemplates::all();                                // key => [key, name, description, orientation, view, palette]
(new CertificatePreview)->thumbnail('royal_blue');          // cached PNG (or SVG sketch) path for the gallery
(new CertificateRenderer)->view('certificates.verify', ['result' => $verificationResult]);  // or view('certificates.verify', ...)
```
`CertificateData`: holder/father/guardian, admission no, masked CNIC, programme, courses (name, hours, grade), duration, start/end/issue
dates, grade, percentage, serial, verify code + short URL (`https://host/c/AB12CD34`), institute/branch/address/phones, logo path,
signers (name, title, signature image), registration text, optional photo, `locale` en|ur|bilingual, optional Urdu names
(`holderNameUr`, `fatherNameUr`, `programNameUr`, `instituteNameUr`) and `titleOverride`. `fingerprint()` is a 16-char SHA-256
digest of the legal fields printed in the microtext line, so the verification service can recompute it from the stored snapshot.

## Templates (12)
`classic_gold`, `modern_minimal`, `royal_blue`, `emerald_academic`, `diploma_scroll` (portrait), `corporate_slate`,
`ornate_maroon` (portrait), `tech_gradient`, `monochrome_print`, `bilingual_urdu_english` (always bilingual), `achievement_ribbon`,
`simple_letterhead` (portrait). Gallery: `docs/screenshots/certificates/gallery.png`.

Each is `resources/views/certificates/templates/{key}.blade.php`: absolute-positioned blocks + tables (no flex/grid), shared
building blocks in `resources/views/certificates/blocks` (header, title, body, bottom = QR/serial/seal/signatures, footer).
Add a design: create the view, add a row in `CertificateTemplates::build()`; the tests pick it up automatically.

Every certificate carries: issuer, holder, programme, dates, unique serial, verification code, QR (vector, ECC Q) and printed
verification URL, tamper note, seal placeholder, signatures and a microtext line (serial + code + fingerprint).
The black and white flag removes tinted fills and maps every colour to grey (also QR ink and seal).

## Fonts (resources/fonts/certificates, all OFL)
Liberation Serif (Latin serif), Noto Sans (Latin sans), Lateef (Urdu, default) and Amiri (Naskh). mPDF 8 cannot parse Noto Nastaliq
Urdu (GPOS lookup type 5 format 3), so the PDFs use Lateef; the web UI keeps Noto Nastaliq through the browser font. Missing
logo/photo/signature files are skipped (a monogram placeholder is drawn); remote URLs are never fetched.

## Verification page
`certificates.verify` takes a `VerificationResult` (VALID / REVOKED / NOT_FOUND). Self-contained (inline CSS, offline, 320px safe,
dark-mode aware), shows the holder name masked (`Muhammad A** R*** K***`), programme, issue date, campus, serial; never CNIC/phone/address.

## Preview command
`php artisan ims:certificate:preview {template?} [--locale=en|ur|bilingual] [--bw]` writes PDFs and PNG thumbnails (needs `pdftoppm`,
otherwise skipped) to `storage/app/previews`. `CertificatePreview::thumbnail()` caches under `previews/thumbs` keyed by template file mtime.

## Tests
`vendor/bin/phpunit tests/Unit/Certificates`: all templates x en/ur/bilingual x colour/BW render one-page PDFs, QR/serial/URL/fingerprint
embedded, Urdu present and Lateef embedded, HTML escaping, long names + 40 courses stay on one page (3 locales), missing assets, grey-only BW.

## Print-quality engine, extra fields, photo and signed fingerprint (v2)

- **Output**: vector PDF (mPDF) with embedded fonts, PDF/A-1b metadata (title, author = institute, keywords = serial + fingerprint). The PDF/A flag is dropped only when a watermark is requested (transparency is not allowed in PDF/A). Logo, seal, signature and photo are re-encoded by `AssetPrep` (lossless PNG up to 1600 px, photo JPEG q95, circle crop as alpha PNG, greyscale in B/W mode). The QR code is vector. A guilloche-style ring and microtext line (`Ornaments::guilloche`, `CertificateContext::securityHtml`) form the security border (setting: on/off).
- **Colour note**: design colours are RGB. For a CMYK press, convert the PDF with the printer's ICC profile, or use B/W mode. Margins keep ink at least 3 mm inside the page; there are no crop marks.
- **Print-quality check**: `tests/Unit/Certificates/PrintQualityTest.php` renders every template to PNG at 300 dpi with `pdftoppm`, checks A4 pixel dimensions, edge-strip ink, embedded fonts and image count.
- **Extra fields**: catalogue in `ExtraFields::CATALOG` (DOB, gender, CNIC, district, qualification, roll no, hours, session, start/completion date, training location, grade, percentage, remarks, custom). Settings tab "Fields and print" chooses fields, order and en/ur labels, with a live preview (`POST /certificates/settings/preview`, PNG).
- **Photo**: global default, per-program override, and per-issue override (wizard). Position and shape come from each template's `layout`; no placeholder is drawn when off.
- **Snapshot and fingerprint**: snapshot v2 stores extras, results, frozen photo copy and options; `SnapshotSigner` adds an HMAC-SHA256 (key derived from `app.key`), shown as `XXXX-XXXX-XXXX`. The verify page and API report `integrity` = ok / mismatch / unsigned.
- **Verification options**: QR on/off, printed "Verify at {host}/c/{code}", serial pattern (`{prefix}{n}`, `{yy}`, `{yyyy}`), public fields subset, optional "Download verified copy" (`GET /c/{code}/pdf`, off by default, refused on mismatch).
- **Billing documents**: invoice, receipt and statement PDFs are PDF/A with institute footer and page numbers; settings `billing.document_footer`, `billing.document_accent`; the statement shows the balance in words.
- **Send**: `App\Services\Billing\DocumentSharer`; `POST /documents/{type}/{id}/send` (channel whatsapp / email / sms). Links are signed and expire after 7 days (`/d/{type}/{id}`). Every channel needs the contact's opt-in. Email, and WhatsApp when the Cloud API is configured, are queued with the PDF attached; otherwise a wa.me or sms: link is returned.
- **Not done yet**: grading modes and per-course pass marks, transcript PDF, special one-off certificate types, a per-template photo override UI.

## Special certificates and grading (v3)

- **Special / one-off certificates** (`Special\SpecialCertificateIssuer`, `Special\SpecialTypes`): training, workshop, seminar, internship, participation, achievement, appreciation, winner. `certificate_issues.enrollment_id` is now optional; `kind` holds the type and `student_id` the linked student (check `certificate_issues_target_chk`). The recipient is an existing student or a typed person (name, father or organisation, CNIC, photo); the event lines (title, dates, venue, hours, position, remarks, signers) are frozen in the same signed snapshot, so the public page, API, QR and fingerprint are unchanged. Each type has its own gapless serial series (`cert_*` numbering types in `config/modules/certificates.php`, for example TRN-26-000001). The optional fields of a type come from `certificates.special_fields.{type}`. Bulk issue takes a pasted list or CSV (`RecipientList`, up to 300 lines, one transaction per row). Routes: `GET/POST /certificates/special`, `POST /certificates/special/preview`, `PUT /certificates/special/fields`. A special certificate cannot be reissued: revoke it and issue a new one.
- **Grading modes** (`CertificateSettings::gradingMode`, `Assessment\Grading`): marks, percent, letter, gpa, passfail, per programme with an institute default. Storage is always obtained / max marks; teachers enter in the mode (`MarksService::normalise`). Pass marks: institute, per course (`assessment.course_pass`) and per component (`assessment.component_pass`, for example practical 50). A failed component fails the course. GPA points per grade: `assessment.gpa_points`. The certificate prints grade and percentage in the programme's mode; table rows hide the columns the mode does not use (`result_mode` none / grade / table stays per programme and per issue).
- **Retake**: `POST /marks/items/{item}/retake` archives the failed result in `enrollment_attempts` (marks as JSON) and clears the marks. Only a failed, not-yet-certified course can be retaken.
- **Result card / transcript**: `GET /marks/result-card/{enrollment}?lang=en|ur|bilingual&bw=0|1`, A4, PDF/A, B/W by default, with components, pass marks, attempts and the overall result (`Assessment\TranscriptService`, view `certificates/transcript.blade.php`).
