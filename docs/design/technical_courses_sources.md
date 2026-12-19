# Technical / vocational catalogue: research sources

Research date: **2026-12-19**, done with web search only. Most official hosts (navttc.gov.pk, tevta sites, digiskills.pk, vendor sites) were
**not directly fetchable** from the build sandbox (network proxy), so facts below come from search-result snippets of those official pages
and from third-party pages. Every item is marked: **V** = seen in an official-site snippet (search result of the official page, not opened
in full), **T** = third-party page only, **U** = unverified / assumed by the builder. The seeded catalogue is DEMO data: an institute must
confirm names, levels, durations and fees against the current notification of the awarding body before advertising them.

## Government and public programmes

| Item | Finding | Status | Source |
|---|---|---|---|
| NAVTTC Graphic Design | 3 months, NVQF Level 3, IT sector, in-person, free (government-funded seats) | V | navttc.gov.pk/courses/graphic-design/ |
| NAVTTC Web Development | 6 months; course page says NVQF Level 4, the student listing says Level 3 (pages disagree) | V, conflicting | navttc.gov.pk/courses/web-development/ |
| NAVTTC short-course table | Graphic Designing & Video Editing (code 020211GDV, 6 months); 3D Animation (020211DAN, 6 months); Advance CAD CAM (070715CD, 3 months); Computer Application & Office Professional (040413OM, 3 months); Certificate in Office Management (3 months, conventional list) | V | navttc.gov.pk/track/short-course/, /conventional-courses/ |
| NAVTTC lesson plans (PMYSD / Hunarmand) | Web, Software & Mobile App Development certificate 26 weeks / 600 h; Machine Learning & Deep Learning 26 weeks / 520 h; Certificate in Cyber Security 26 weeks / 520 h; Software Development (Python, Java, SQL, C++) and Advanced Python 12 weeks / 240 h; Computer Application & Office Professional 3 months | V | navttc.gov.pk lesson-plan PDFs (3Months / 6Months folders) |
| NVQF structure | 8 levels: 1-4 National Vocational Certificates, 5 Diploma, 6-8 degrees (older NAVTTC booklets cover levels 1-4 only) | V (nvqf.pk) / T | web.nvqf.pk/structure-of-nvqf; navttc.gov.pk NVQF manual PDFs |
| NAVTTC free-course volume | "194 trades, 139 of them 6 months at Level 3, 33 at 3 months" | T only, internally inconsistent | pakera.pk |
| Punjab TEVTA | Computer Operator 6 months (Level II, Matric); DIT 1 year; CM Punjab free IT courses 3 or 6 months (Python, Cyber Security, AI/ML, UI-UX, Data Analytics, Digital Marketing, Cloud) | T | result.pk, jobshub365, jobustad, ilm.com.pk |
| AJK TEVTA | Free short courses (finance, IT, hospitality, heavy machinery) under the PM special package for AJK youth; women's admissions in computer applications and freelancing; durations "6 months to 1 year" | T (no official catalogue reached) | gotest.com.pk, result.pk, jobustad.com |
| Muzaffarabad private institutes | 3-month basic computer, 6-month AutoCAD / web development, 1-year DIT; claim TEVTA AJK / TTB affiliation and NAVTTC registration | T, marketing pages | comsat.edu.pk, pentiuminstitute.com |
| NTB / National Training Bureau | Only Islamabad industrial trades found (automation, CNC, HVACR) under the PM Hunarmand / Skills for All programme; **no evidence** of NTB computer courses in AJK | T | directory pages |
| DigiSkills.pk | Batch 05 (2026): 24 free online courses incl. Freelancing, E-Commerce Management, Shopify & Dropshipping, Digital Marketing, SEO, Affiliate Marketing, WordPress, Virtual Assistant, QuickBooks, AutoCAD, Digital Literacy, Communication & Soft Skills (enrolment closed 30 Nov 2026) | V (search of digiskills.pk) + T | digiskills.pk/Courses.aspx, phoneworld.com.pk |
| Kamyab Jawan / e-Rozgar / Hunarmand Pakistan | Programme names confirmed to exist; **no course list** retrieved | U | n/a |

## Software versions used in course labels (as of Dec 2026)

| Product | Label used | Status |
|---|---|---|
| Microsoft Word, Excel, PowerPoint, Outlook, Access, Teams | "Microsoft 365 / Office 2024" | U (naming from general knowledge; Microsoft pages not reached) |
| Adobe Photoshop | "Photoshop 2027 (v28)": Adobe release notes snippet showed 28.0.1 (Dec 2026) and LTS 27.x | V (helpx.adobe.com snippet) |
| Adobe Premiere Pro | "Premiere Pro 2027": Wikipedia lists CC 2027 (27.0); Adobe MAX 2026 (10-12 Nov) announced 2027 versions | T |
| Illustrator, InDesign, After Effects | "Adobe Creative Cloud (current release)" - 2027 naming not confirmed | U |
| CorelDRAW | "CorelDRAW Graphics Suite 2026" | T (download-listing site) |
| AutoCAD | "AutoCAD 2027" | T |
| SketchUp | "SketchUp 2027" | T |
| Python | "Python 3.15" (final 2026-10-09, 3.15.3 on 2026-12-08) | V (python.org snippet) |
| Laravel | "Laravel 13" (the version this app itself runs on) | V (repository) |
| React, PHP, WordPress, Tally, QuickBooks, InPage | "React 19", "PHP 8.x", "WordPress (current)", "Tally Prime (current)", "QuickBooks Online / Desktop", "InPage Urdu (Professional)" | U (kept generic on purpose) |

The labels live in `courses.software_version` and are editable (Excel import column `software_version`).

## Not verified at all (assumed by the builder)
Course hours and fees (all PKR amounts are **sample/demo**), Urdu names, categories, the 1/3/6/12-month bundles for CCNA, CCTV, Mobile
repair, Electrical, Solar, Amazon VA/FBA, IELTS, Arabic and Quran-reading short courses, and Urdu typing. These are common private-institute
offerings in Pakistan but no official syllabus or NVQF level was checked, so `nvqf_level` is left empty for them.
