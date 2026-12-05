# Integrated Examination Result Management System — Specification
**Institution:** Community School of Health Technology, Gusau  
**Address:** No. 004, Janyau Along Gidan Dawa Road, Gusau, Zamfara State  
**Purpose:** Reference specification for building a unified, continuous, multi-regulatory-body Laravel examination result management, checking, verification, and official document printing platform.

---

## 1. Reference Materials in This Folder
When this folder is placed inside the root of the new Laravel project (e.g., `reference/` or `legacy_results/`), it provides all existing schemas, sample data, visual branding assets, and manual document layouts:

| Item | Path | Purpose |
| :--- | :--- | :--- |
| **CHPRBN Legacy Portal** | `chprbn.cshtgusau.com/public_html/` | `index.php`, `Result.csv` (158 records), `passwords.csv` (158 records), `chprbn_logo.png`, `logo.png`, `provost.png` |
| **Health Records (HRORBN) Legacy Portal** | `healthrecords.cshtgusau.com/public_html/` | `index.php`, `Result.csv` (29 records), `passwords.csv` (29 records), `hrorbn.jpeg`, `logo.png`, `provost.png` |
| **Pharmacy Tech (PCN) Legacy Portal** | `pharmacytech.cshtgusau.com/public_html/` | `index.php`, `Result.csv` (65 records), `passwords.csv` (65 records), `pcn_logo.jpeg`, `logo.png`, `provost.png` |
| **Statement of Result Sample** | `statement.jpg` | Official A4 Portrait layout (border, Coat of Arms + School Logo, watermark, passport photo, table, attempt label, QR code, Provost stamp/signature) |
| **Testimonial Sample** | `testimonial.jpg` | Official A4 Landscape layout (green/red geometric border, School Logo, watermark, certification paragraph, From–To years, Academic Record/Conduct/Comment, QR code, Provost signature) |

---

## 2. Roles & Access Control

| Role | Capabilities |
| :--- | :--- |
| **Administrator / Examination Officer** | Manage regulatory bodies, programmes, subjects/components, and custom remark rules; create academic years & exam diets (`Regular` / `Resit`); bulk import results (`.csv` / `.xlsx`); bulk upload student passport photos (`.zip`); generate, view, export, and revoke student PINs; edit testimonial evaluations; **generate and print official Statements of Result and Testimonials** (single or batch) for eligible passed students. |
| **Student** | Log in with Exam/Index Number + PIN (and Exam Diet if applicable) to check released results and view/print their **Online Result Notification Slip**. *(Students cannot print the official bordered Statement of Result or Testimonial—those are issued exclusively by Admin/Exam Management.)* |
| **Public Verifier** | Scan QR code on any printed Statement of Result or Testimonial (`/verify/{token}`) to confirm document authenticity against the database without logging in. |

---

## 3. Regulatory Bodies & Extensible Assessment Models

Each regulatory body and programme defines its own **assessment components**, **grading/remark rules**, and **Statement of Result table structure**. New bodies (e.g., **MLSCN — Medical Laboratory Technician**, Environmental Health, Dental, etc.) must be configurable from the Admin Panel without rewriting code.

### 3.1 CHPRBN (Community Health Practitioners Registration Board of Nigeria)
* **Department / Cadre:** Department of Community Health (`CHEW`, extensible to `JCHEW`, etc.)
* **Legacy CSV Schema (`chprbn.cshtgusau.com/public_html/Result.csv`):**
  `S/N, Exam Number, Candidates Name, Gender, Cadre, Year, P1, P2, P3, Sub Total, Sub Total %, PE, PE %, PA, PA %, Total %, Refer Paper(s), Remark, No. of Attempt`
* **Assessment Components (CSV is the authoritative specification):**
  1. `P1` — Paper I (Theory), out of `100` (pass threshold: `50.00`)
  2. `P2` — Paper II (Theory), out of `100` (pass threshold: `50.00`)
  3. `P3` — Paper III (Theory), out of `100` (pass threshold: `50.00`)
     * `Sub Total` = `P1 + P2 + P3` (`/300`), `Sub Total %` = `Sub Total × 0.15` (i.e., 15% weight per paper = 45% total theory weight)
  4. `PE` — Practical Experience / Practical Exam, out of `100` (pass threshold: `50.00`), `PE %` = `PE × 0.45` (45% weight)
  5. `PA` — Project Assessment / Project Defence, **out of `10`** (normal range in CSV e.g. `4.00–10.00`, commonly `6.00–8.00`), `PA %` = `PA × 0.50` (5% weight)
  6. `Total %` — Final combined percentage (`Sub Total % + PE % + PA %`)
* **Outcomes & Custom Remarks:**
  * Component-level remarks on Statement: `PASS` or `REFER` / `FAIL` per configurable pass mark.
  * Overall `Remark` values: `Distinction`, `Credit`, `Pass` (**eligible for Statement & Testimonial**), `Refer` (lists `Refer Paper(s)` e.g. `P1`, `P2`, `P1, P2`, `ALL`), `Fail`.
  * `No. of Attempt`: Displayed on Statement of Result (e.g., `1st Attempt`, `2nd Attempt`).

### 3.2 HRORBN (Health Records Officers Registration Board of Nigeria)
* **Department / Programme:** Department of Health Information Management (`Health Information Management Technician`)
* **Legacy CSV Schema (`healthrecords.cshtgusau.com/public_html/Result.csv`):**
  `S/N, Index Number (HIM/), Name, HRM 111 (3), HPM 111 (3), CCD 111 (3), ANP 111 (2), CPS 111 (3), BSH 111 (3), Remarks / C. OVER`
* **Assessment Components:**
  * Course-based with **Credit Units**: `HRM 111` (3), `HPM 111` (3), `CCD 111` (3), `ANP 111` (2), `CPS 111` (3), `BSH 111` (3).
  * Each cell stores combined numeric score + letter grade (e.g., `43E`, `66B`, `30F`), parsed into `score` and `grade`.
  * Custom remarks per subject (e.g., `PASS` for grades `A–E`, `CARRY OVER` / `FAIL` for `F`).
* **Overall Outcomes:** `Pass` (**eligible**), `Carry Over` (lists failed course codes with units e.g. `CCD111(3), ANP111(2), BSH111(3)`), `Repeat`.

### 3.3 PCN (Pharmacy Council of Nigeria)
* **Department / Programme:** Department of Pharmacy Technician (`Pharmacy Technician` — NPCE)
* **Legacy CSV Schema (`pharmacytech.cshtgusau.com/public_html/Result.csv`):**
  `S/N, Index Number, Candidate Name, Program, ENG, AUM, PTP, ANA, BDT, PHC, Remark, Resit Subjects`
* **Assessment Components:**
  * Subject-status-based (no numeric score or credit units): `ENG` (Use of English), `AUM` (Action and Use of Medicines), `PTP` (Principles of Pharmacy Technician Practice), `ANA` (Anatomy and Physiology), `BDT` (Basic Dispensing Theory), `PHC` (Primary Health Care).
  * Each subject holds `PASS`, `RESIT`, or `REPEAT` (with custom program remarks).
* **Overall Outcomes:** `PASS` (**eligible**), `RESIT <subjects>` (with `Resit Subjects`), `REPEAT` / `ALL SUBJECTS (REPEAT)`.

### 3.4 Future Regulatory Bodies (e.g., MLSCN, etc.)
* Seen in `testimonial.jpg`: `MLSCN/25/1234` (*Medical Laboratory Technician*).
* Admin can create a new `RegulatoryBody` + `Program` + `AssessmentComponents` and select a grading mode (`weighted_components`, `scored_graded_courses`, or `status_only_courses`) plus custom pass/remark thresholds and upload template mapping.

---

## 4. Recommended Relational Database Schema (Laravel)

1. **`users`** — Admin / Exam Officer accounts (Laravel auth, role-based permissions).
2. **`regulatory_bodies`**
   * `id`, `code` (`CHPRBN`, `HRORBN`, `PCN`, `MLSCN`), `name`, `short_name`, `seal_image_path`, `default_exam_title`, `primary_color`, `is_active`, `timestamps`
3. **`programs`**
   * `id`, `regulatory_body_id` (FK), `name` (e.g. *Community Health Extension Worker*), `department_name`, `cadre_code` (e.g. `CHEW`), `grading_mode` (`weighted_components` | `scored_graded_courses` | `status_only_courses`), `pass_statuses_json` (e.g. `["PASS","CREDIT","DISTINCTION"]`), `statement_columns_config_json`, `is_active`, `timestamps`
4. **`assessment_components`**
   * `id`, `program_id` (FK), `code` (`P1`, `HRM 111`, `ENG`), `title`, `component_type` (`paper` | `practical` | `project` | `course` | `summary`), `max_score` (nullable), `weight_pct` (nullable), `pass_mark` (nullable), `credit_unit` (nullable), `sort_order`, `timestamps`
5. **`exam_diets`**
   * `id`, `regulatory_body_id` (FK), `program_id` (nullable FK), `title` (e.g. *2026 National Pre-Certification Examination*), `exam_year`, `exam_period` (e.g. *July 2026*), `exam_type` (`regular` | `resit`), `is_published` (boolean), `published_at`, `timestamps`
6. **`students`**
   * `id`, `program_id` (FK), `exam_number` (unique normalized uppercase, e.g. `B/130/074/24`), `full_name`, `gender`, `entry_year`, `graduation_year`, `passport_path` (nullable), `academic_record` (default `Good`), `conduct` (default `Good`), `testimonial_comment` (default `Satisfactory`), `timestamps`
7. **`student_exam_attempts`**
   * `id`, `student_id` (FK), `exam_diet_id` (FK), `attempt_number` (`1`, `2`, ...), `sub_total` (nullable), `sub_total_pct` (nullable), `total_pct` (nullable), `overall_status` (e.g. `PASS`, `CREDIT`, `DISTINCTION`, `REFER`, `CARRY OVER`, `RESIT`, `REPEAT`, `FAIL`), `overall_remark`, `referred_or_carryover_items` (nullable text), `is_passed` (boolean — **controls Statement & Testimonial eligibility**), `raw_import_row_json`, `timestamps`
8. **`student_component_results`**
   * `id`, `attempt_id` (FK), `component_id` (FK), `raw_score` (nullable), `weighted_pct` (nullable), `grade` (nullable), `status` (`PASS` | `REFER` | `RESIT` | `REPEAT` | `FAIL`), `custom_remark` (text displayed on Statement of Result), `timestamps`
9. **`result_pins`**
   * `id`, `student_id` (FK), `exam_diet_id` (FK), `pin_code_encrypted` (or hashed + admin-recoverable encrypted vault for manual distribution; **never** exposed in public HTML), `pin_lookup_hash`, `batch_reference`, `status` (`active` | `used` | `revoked`), `usage_count`, `max_uses` (nullable), `issued_by` (FK `users`), `payment_order_id` (nullable FK), `expires_at`, `timestamps`
10. **`payment_orders`** *(Future Payment Gateway Integration Table)*
    * `id`, `student_id` (FK), `exam_diet_id` (FK), `gateway` (`paystack` | `flutterwave` | `remita` | `manual`), `reference` (unique), `amount_kobo`, `currency`, `status` (`pending` | `paid` | `failed`), `gateway_payload_json`, `paid_at`, `timestamps`
11. **`issued_documents`**
    * `id`, `student_id` (FK), `attempt_id` (FK), `document_type` (`statement` | `testimonial`), `verification_token` (unique UUID/ULID for QR code), `issued_date`, `issued_by` (FK `users`), `snapshot_json` (immutable record of printed values), `printed_count`, `timestamps`

---

## 5. Core System Features & Requirements

### 5.1 Bulk Result Upload (CSV / Excel)
* Admin selects **Regulatory Body → Program → Exam Diet (`Regular` or `Resit`) → Year**.
* Supports `.csv`, `.xlsx`, `.xls` using `maatwebsite/excel` (or `phpoffice/phpspreadsheet`).
* Provides downloadable sample templates per programme matching the legacy CSV structures (`CHPRBN`, `HRORBN`, `PCN`, plus dynamic templates for new programmes).
* **Upload Workflow:** Upload → Parse & Validate headers/values → Show Preview Summary (New students, Updated/New attempts, Passed vs. Refer/Repeat counts, Validation warnings) → Confirm & Commit inside a DB transaction.
* Auto-computes or validates `custom_remark` and `is_passed` from the programme's configured rules, while respecting explicit remark columns from official board sheets.

### 5.2 Bulk Student Passport Upload (`.zip`)
* Admin uploads a `.zip` archive of passport photos (`.jpg`, `.jpeg`, `.png`).
* **Filename Matching Rule:** Normalize filenames and `exam_number` by stripping/replacing `/`, `-`, spaces, and case (e.g., `B_130_114_23.jpg` or `B-130-114-23.png` matches `B/130/114/23`), plus support an optional `manifest.csv` inside the ZIP mapping `filename,exam_number`.
* Store validated, resized images in `storage/app/public/passports/` (or private storage served securely) and link `students.passport_path`.
* Display a **Passport Import Report**: total images processed, matched students, missing/unmatched filenames, and students still missing passports.

### 5.3 PIN Management & Future Payment Gateway Readiness
* **Current (Manual Mode):**
  * Admin can bulk-generate random 5-to-8-digit PINs for an exam diet (skipping weak sequential PINs like `12345`), export/print PIN distribution sheets, and search/reset a student's PIN strictly inside the authenticated Admin Portal.
  * **Security fix over legacy portals:** Never embed `passwords.csv` or PIN tables in public HTML DOM; apply rate limiting (`throttle`) on student login attempts.
* **Future (Online Payment Mode):**
  * Keep PIN issuance behind a clean `PinIssuanceService` and `PaymentGatewayInterface` so a "Buy Result Checking PIN" flow (Paystack / Flutterwave / Remita webhook → creates `payment_orders` row → auto-generates `result_pins` row) can be enabled later without modifying result checking or printing logic.

### 5.4 Student Online Result Checking Portal
* Single unified entry page for **Community School of Health Technology, Gusau**:
  * Student enters `Exam / Index Number` and `PIN` (and optionally selects Exam Diet if they have multiple attempts across diets/years).
  * Renders a clean, mobile-responsive **Online Result Notification Slip** styled dynamically for their regulatory body (`CHPRBN` papers/PE/PA breakdown, `HRORBN` credit-unit scores & grades, `PCN` subject statuses, etc.), with browser print support for personal reference.
  * Clearly indicates if they passed or have `Refer` / `Carry Over` / `Resit` / `Repeat` requirements.

### 5.5 Admin Official Printing: Statement of Result & Testimonial
* **Strict Eligibility Gate:** Admin can only generate/print an official **Statement of Result** or **Testimonial** when `student_exam_attempts.is_passed === true` (e.g., `PASS`, `CREDIT`, `DISTINCTION`). If a student has `REFER`, `CARRY OVER`, `RESIT`, `REPEAT`, or `FAIL`, printing official certificates is blocked with a clear notice.
* **Official Statement of Result (matches `statement.jpg`):**
  * A4 Portrait print template with ornate border, School Logo + Nigerian Coat of Arms, circular school watermark, **Student Passport Photo**, Candidate metadata (`NAME OF CANDIDATE`, `CANDIDATES NUMBER`, `DATE OF ISSUED`, `DEPARTMENT`), dynamic `SUBJECT | MARKS | REMARKS` (or programme-configured columns with custom remarks), attempt badge (`1st Attempt`, `2nd Attempt`), Issue Date, **Verification QR Code**, and Provost signature/stamp overlay.
* **Official School Testimonial (matches `testimonial.jpg`):**
  * A4 Landscape print template with green/red/gold geometric frame, School Logo, circular watermark, certification text (`full_name`, `exam_number`, `programme_title`, `From` year `To` year), `1. Academic Record`, `2. Conduct`, `3. Comment` (fixing the manual card's typo `"qualitites"` → `"qualities"`), Issue Date, **Verification QR Code**, Provost signature/stamp, and *"Any alteration renders it invalid"*.
* **Batch & Single Printing:** Admin can filter passed students by Regulatory Body / Programme / Exam Diet / Year, preview individual documents, or select multiple/all passed students for batch PDF/print generation. Each issuance records an `issued_documents` entry with a unique QR `verification_token`.

### 5.6 Legacy Data Migration Seeder
Include an Artisan command / Seeder to import the existing 2026 datasets from this folder into the new database while **preserving existing student PINs**:
* `chprbn.cshtgusau.com/public_html/Result.csv` + `passwords.csv` (158 records)
* `healthrecords.cshtgusau.com/public_html/Result.csv` + `passwords.csv` (29 records)
* `pharmacytech.cshtgusau.com/public_html/Result.csv` + `passwords.csv` (65 records)

---

## 6. Suggested Build Sequence (Prompts for the New Laravel Project)
When you copy this folder into the root of your new Laravel project (e.g. `./legacy_reference/`), build it in 4 clean steps:
1. **Prompt 1 (Foundation & Migration):** Read `INTEGRATION_SPECIFICATION.md` and the 3 legacy folders in `./legacy_reference/`. Create the Laravel migrations, models, seeders, and an Artisan migration command to import all 3 regulatory bodies, programmes, assessment components, 2026 results, and existing PINs.
2. **Prompt 2 (Admin & Bulk Imports):** Build the authenticated Admin Dashboard with Regulatory Body/Program/Exam Diet management, CSV/Excel result importer (with validation preview and template download), ZIP passport uploader (with Exam Number normalization & match report), and manual PIN management (plus `PaymentGatewayInterface` stub for future payment integration).
3. **Prompt 3 (Student Portal):** Build the unified Student Result Checker login (rate-limited, Index/Exam No. + PIN) and dynamic Online Result Notification Slip tailored to each regulatory body's grading schema.
4. **Prompt 4 (Official Print Engine & QR Verification):** Using `statement.jpg` and `testimonial.jpg` as visual references, build the Admin-only single & batch printable **Statement of Result** (A4 Portrait, passport photo, custom component remarks) and **Testimonial** (A4 Landscape), gated to passed students (`is_passed = true`), with `issued_documents` tracking and public `/verify/{token}` QR verification.
