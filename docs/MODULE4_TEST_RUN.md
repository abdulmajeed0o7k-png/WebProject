# Module 4 automated test run

- Run at: 2026-12-28 01:47:57 +08
- Portal: http://127.0.0.1:8011/index.php
- Database: myfklab_m4_qa (rebuilt for the run)
- PHP 8.5.13
- 29 tests: 29 PASS, 0 FAIL

| ID | Requirement | Test | Result | Evidence |
| --- | --- | --- | --- | --- |
| A01 | NFR | A penalty QR link opens its receipt after sign-in | **PASS** | redirected to index.php?page=penalty-pdf&reference=PEN-DEMO-1401 |
| A02 | Roles | Only penalty staff can change penalty records | **PASS** | student 403, lab administrator 403 (reports only), faculty 403 |
| A03 | NFR | A penalty form without its CSRF token is refused | **PASS** | HTTP 403, nothing stored |
| A04 | Roles | Every penalty section opens for each role that may use it | **PASS** | staff and administrator: 4 sections each; lab administrator: reports only; student: own page |
| C01 | FR401 | Staff record a policy-breach incident | **PASS** | violation 1303 (IN-BE1543D071E75655), audited, listed for review |
| C02 | FR401 | Invalid incidents are refused with a message | **PASS** | refused: future time, malformed time, deactivated student, staff account, no description |
| C03 | FR401 | Staff correct an open incident; the old details stay in the audit log | **PASS** | description and time updated; audit keeps the previous text; inspection time unchanged |
| C04 | FR401 | Only a manual, unissued incident can be deleted | **PASS** | manual incident deleted and audited; damage and penalised incidents refused |
| C05 | FR401 | A dismissed incident is kept and cannot be penalised | **PASS** | DISMISSED, kept, reason audited; issue refused |
| P01 | FR402 | Issuing a penalty stores the fine, points, due date and a unique QR reference | **PASS** | PN-C5302467817FF610: RM 30.50, 15 points, due 2027-01-07 |
| P02 | FR402 | Invalid penalty values are refused | **PASS** | negative, 3-decimal and text fines, a past due date and a second penalty refused |
| P03 | FR402 | The receipt shows the notice and a QR code that opens the PDF | **PASS** | receipt, QR target and PDF (46055 bytes, inline and attachment) |
| P04 | FR402 | Students see only their own receipts | **PASS** | other student 404 (page and PDF); owner sees 15 points and the PDF |
| P05 | FR403 | Recording a verified payment | **PASS** | PAID with BURSARY-QA4-0001 (RM 30.50); own reference, duplicate and second payment refused |
| D01 | FR405 | Threshold rules at every boundary | **PASS** | 0, 1, 15, 19, 20, 49, 50, 79, 80, 81 and 200 points; 10/15/20 points per type |
| D02 | FR405 | Restrictions follow the accumulated points | **PASS** | 10: WARNING → 20: BORROWING → 35: BORROWING → 50: BORROWING_AND_BOOKING (the warning is lifted when borrowing is revoked) |
| D03 | FR406 | Borrowing and booking are blocked at 50 points, including at the desk | **PASS** | borrowing request, room booking and desk checkout refused |
| D04 | FR405 | Exactly 80 points keeps the suspension and asks for faculty review | **PASS** | 70: BORROWING_AND_BOOKING → 80: BORROWING_AND_BOOKING+FACULTY_REVIEW |
| D05 | FR405 | Above 80 points revokes all laboratory privileges for the study duration | **PASS** | 95: ALL_LAB; no end date; check-in refused; shown to the student |
| D06 | FR404 | Voiding a penalty recalculates the restrictions without leaving a wrong one | **PASS** | 95 → 80 (review again) → 20 points (borrowing only); voided rows kept with reason |
| D07 | FR404 | A voided incident reopens and its replacement penalty is linked | **PASS** | reopened, replacement issued, voided record kept, audit links them; 35 points → borrowing |
| I01 | FR304 | A late, damaged return creates late-return and damage incidents | **PASS** | damaged and late item → damage + late return; missing item → damage only (no late return) |
| I02 | FR405 | Penalties for Module 3 incidents carry 10 and 20 points and restrict borrowing | **PASS** | damage 20, late 10, missing 20 = 50 points: borrowing and booking revoked |
| I03 | FR406 | The restriction is visible when the student borrows | **PASS** | restrictions [BORROWING_AND_BOOKING]; request refused: A laboratory restriction prevents this borrowing request. |
| M01 | FR403 | Voiding a paid penalty keeps its payment in collections only | **PASS** | fines RM 177.50, payments RM 60.50 (includes RM 20.00 voided), balance RM 137.00; no restriction left |
| S01 | FR404 | Penalty search by keyword, status and type | **PASS** | university ID, reference fragment, payment receipt, VOID and OVERDUE status, type + keyword; invalid status reported; % and _ literal |
| S02 | FR404 | Incident register search | **PASS** | OPEN (6), student + DISMISSED, type + description; both searches kept together |
| R01 | FR407 | Reports use SQL totals, a period filter and drawn charts | **PASS** | 2 damage categories match SQL; future period RM 0.00; reversed period reported |
| R02 | FR407 | The staff dashboard shows enforcement figures from SQL | **PASS** | overdue 1, awaiting 6, restricted 2; top QA Integration Student (50); line and bar charts; lab administrator too |
