# Course catalogue: demo catalogue, Excel/CSV import and export, typed rooms

## 1. The demo technical catalogue
`TechnicalCatalogSeeder` loads about 60 individual courses (Microsoft Word, Excel, PowerPoint, Outlook, Access, Teams, Power BI; Photoshop, Illustrator, InDesign, Premiere Pro, After Effects, CorelDRAW, Canva; AutoCAD, SketchUp; QuickBooks, Tally Prime; Python, JavaScript, React, PHP, Laravel, WordPress, SQL, Git; ChatGPT and AI tools; CCNA, cyber security; digital marketing, SEO, freelancing, Shopify, Amazon VA/FBA; mobile repair, CCTV, electrical, solar; Spoken English 15 days / 1 month / 3 months, IELTS, Arabic, Quran reading) and about 30 programmes (CIT, DIT, DITY, Office Automation, Graphic Design, Web Development, Digital Marketing, Freelancing, Accounting and NAVTTC-style programmes with an NVQF level note), with sample fee rates, an extra "Intensive" pace plan and typed rooms.

* It runs automatically in the demo (`php artisan db:seed --class=DemoSeeder`, `ims:demo`).
* For a real institute add it on purpose: `php artisan ims:install --with-catalog` or `php artisan ims:company:create --with-catalog`. It is OFF by default.
* Every row it creates is flagged `is_demo`. **All fee amounts are sample PKR amounts**: replace them (Fees > Fee rates, or the Excel import below). Running it again adds nothing and never overwrites what you edited.
* What was verified on the web and what was assumed: `docs/design/technical_courses_sources.md`. Software version labels (for example "Photoshop 2027", "Python 3.15") are editable text in the `software_version` column.

![Courses](../screenshots/catalog2/01-courses-d.png)

## 2. Edit the catalogue in Excel
Academics > **Import / export**.

1. **Download** the Excel template (sample rows and drop-down lists) or **Export current catalogue**. CSV of one table is also offered.
2. **Fill in**. One row per code in four sheets: *Courses*, *Programs*, *Program courses* (programme code, course code, order), *Fee rates* (fee type, course or programme code, optional pace and branch, amount, `effective_from`, `effective_to`).
3. **Upload** the file. You first see a **preview** of every row: new, changed (old value struck through, new value shown), same, or wrong with the reason.
4. **Save N changes** applies all good rows in one transaction (all or nothing) and writes the audit log entry `catalog.imported`. Rows with a mistake are skipped and listed.

Rules:
* Matching is by **code**: found = update, not found = create. **Nothing is ever deleted** (deactivate with `is_active = no`).
* Only columns that are present in the file are changed. Inside a present column a blank cell clears an optional value (shown in the preview), so delete a column you do not want to touch.
* Fee rows are **effective-dated**: a new `effective_from` ends the rate it interrupts on the day before. The same start date with another amount is a correction and is refused when that rate was already used on an invoice (add a later date instead). Changing rates needs the permission *Add and change fee types, fee rates* and, for all-branch rates, head-office access.
* The file may be `.xlsx` (built-in reader; formulas are not evaluated) or UTF-8 `.csv` (choose the table if it cannot be detected). Up to 5 MB and 3000 rows per table. A preview is kept for 30 minutes.

![Preview](../screenshots/catalog2/05-preview-d.png)

Permissions: import needs `catalog.manage`; export needs `catalog.view` (the fee sheet also needs `fees.view`).

## 3. Rooms and labs
Academics > **Rooms & slots**: each room has a type (lab, classroom, computer lab, design lab, English classroom, workshop, seminar hall), seats and **equipment notes**. **Room rules** is an optional table: for a course category (office, design, programming, language, vocational ...) tick the room types it may use; a category with no tick can use any room. Code that books a room calls `App\Services\Catalog\RoomRules::assertAllowed($category, $roomKind)` (see `docs/design/requests/catalog-to-billing.md`).

![Rooms](../screenshots/catalog2/08-rooms-d.png)
![Room rules](../screenshots/catalog2/09-room-rules-d.png)
