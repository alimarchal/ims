# Marks, attendance and certificates

For receptionists, teachers and the certificate officer. Everything works offline on the institute network; PDFs are made on the server.

## Who can do what

| Role | Marks | Attendance | Certificates |
|---|---|---|---|
| Certificate officer | view + enter | mark | everything (issue, revoke, settings, verify) |
| Branch manager | view + enter | mark | everything, own branch only |
| Teacher | enter, own course runs only | mark, own runs | view |
| Receptionist | view + enter (any teacher) | mark | view + verify |
| Viewer | no | no | view |

`marks.any_teacher` is the extra permission that lets a non-teacher edit another teacher's marks.

## 1. Attendance (one tap)

Open **Attendance**, pick the date, room and time slot. The students running in that room right now are listed. Tap **Present**, **Absent**, **Leave** or **Late** per student, or **Mark the rest present**. Future dates and students not in that run are refused.

![Attendance](../screenshots/certificates/02-attendance-d.png)

## 2. Marks

Open **Marks**, use search or Filters, then **Enter marks** on a course run. Components are theory, practical, viva, assignment and attendance, each with a maximum. Total, percentage and grade update as you type. Clearing a box removes that mark. Pass percentage and grade bands come from **Certificate settings > Rules and grades**.

Marks lock once a valid certificate exists for the enrolment. Revoke the certificate first if a mark must change.

![Marks](../screenshots/certificates/01-marks-d.png)

Course result = total obtained / total maximum. Programme result = course results weighted by credit hours.

## 3. Ready for certificate

**Ready for certificate** lists students whose every course run is done. A student is held back (reason shown) when: the enrolment is not active, a course is unfinished, a certificate is already valid, fees are outstanding (if *Fee clearance* is on), the result is below the pass mark (if *Result must pass* is on) or marks are missing (if *Marks required* is on).

![Ready](../screenshots/certificates/03-eligible-d.png)

## 4. Issue certificates

Select students and choose **Issue certificates** (up to 50 at once). Wizard steps:

1. Students and who is ready.
2. Design: a gallery of 12 designs with live thumbnails. The default follows the programme's default design.
3. Language (English, Urdu, bilingual) and black and white print.
4. Preview any PDF, then **Issue**.

![Design step](../screenshots/certificates/10-wizard-design-d.png)
![Preview](../screenshots/certificates/12-wizard-preview-d.png)

Each certificate gets a serial such as `DEMO-26-000001` (institute short code, year, gapless number) and an 8-character verification code without confusing letters (no I, L, O, 0, 1). The legal data is frozen at issue time, so later edits to a student do not change an issued certificate.

## 5. Issued certificates

**Issued certificates** lets you search, re-print (PDF), **Revoke** (a reason is required, needs `certificates.revoke`) and **Reissue** (revokes the old one with your reason and issues a new serial and code).

![Issued](../screenshots/certificates/05-issued-d.png)

## 6. Verification

- Public: anyone scanning the QR opens `https://<your site>/c/<code>`. It shows VALID, REVOKED or NOT FOUND. The holder name is partly hidden by default; CNIC, phone, address and the revocation reason are never shown. Unknown codes all look the same and repeated misses are rate limited.
- JSON: `GET /api/v1/certificates/verify/<code>` returns only non-sensitive fields.
- Staff: **Verify certificate** accepts a code, serial or scanned link (camera scanning where the browser supports it).

![Public page](../screenshots/certificates/13-public-valid-m.png)

## 7. Settings (certificate officer / owner)

**Certificate settings**: logo, up to three signers (name, title, signature image), registration line, pass mark and grade bands, the three eligibility switches, the holder-name display (masked, hidden, full), the verification base URL (use a short domain for smaller QR codes) and the daily digest recipients.

Uploads are PNG, JPG or WebP up to 1 MB and are stored privately. **Certificate designs** sets the institute default and a default per programme.

![Settings](../screenshots/certificates/07-settings-m.png)

## Daily digest

`php artisan ims:certificates:daily-digest` e-mails the certificates issued today to the recipients set in settings (nothing is sent if none are set). It is scheduled for 17:30 Asia/Karachi. Options: `--date=YYYY-MM-DD`, `--dry-run`, `--even-if-empty`.

## Not included

The engine has no seal image slot, so a seal upload is not offered. Issuing a certificate does not change the enrolment status.

## Fields and print (Settings)

1. Open Certificates, Settings, tab "Fields and print".
2. Tick the extra fields to print (father name, CNIC, date of birth, roll no and so on), reorder them and edit the English and Urdu labels. The preview on the right updates on request.
3. Choose the photo default (on or off), and the result display (none, grade only, or per-course table). Programs can override both. At issue time the wizard lets you override photo, results and remarks for that batch.
4. Verification: switch the QR code and the printed "Verify at" line, set the serial format, choose which fields the public page shows, and decide whether the public page offers "Download verified copy".
5. The short fingerprint on the certificate is checked on the public page. If a record was altered, the page shows a mismatch warning.

## Sending an invoice or receipt

Open the invoice or receipt, click Send, and choose WhatsApp, Email or SMS link. Only contacts who agreed to that channel are used. The download link in the message expires after 7 days.

## Special certificates (training, workshop, seminar and more)

1. Certificates, "Special certificate" card. Pick the type (each has its own serial series).
2. Recipient: type a person (name, father or organisation, CNIC, photo), pick existing students, or paste a list (one person per line: Name, Father or organisation, CNIC).
3. Event details: title (and Urdu title), dates, venue, hours, position, remarks. Tick which fields this type shows; "Save as default" keeps it.
4. Choose a design, language, black and white, photo, and optionally other signers. Preview, then issue. Every certificate gets the same QR and public verification page.

## Grading and result cards

- Settings, tab "Grading": choose how marks are entered (marks, percentage, letter, GPA, pass/fail), per programme if needed; set a pass mark per course and per component (for example practical 50); edit GPA points.
- The marks sheet follows the programme's mode. A failed course shows a "Retake" button: the failed result stays in the history and the marks are cleared for a new attempt.
- "Result card" on the marks sheet opens an A4 printable result card (English, Urdu or both).
- What appears on the certificate (nothing, overall grade, or per-course table) is set per programme in "Fields and print" and can be changed when issuing.
