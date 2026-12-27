# Module 4 browser checks

- Run at: 2026-12-28 01:49:12 +08
- Portal: http://127.0.0.1:8011/index.php
- Browser: chrome.exe (headless, DevTools protocol)
- 8 checks: 8 PASS, 0 FAIL

| ID | Check | Result | Evidence |
| --- | --- | --- | --- |
| B01 | Staff dashboard draws the enforcement charts without errors | **PASS** | line and bar charts drawn as SVG, 4 students listed, no console or CSP errors |
| B02 | Reports tab draws four charts and checks the period | **PASS** | charts bar:true, bar:true, bar:true, bar:true; reversed period refused before submit |
| B03 | Issue dialog: points preview, fine formatting and due-date hint | **PASS** | preview "15 demerit points are assigned by policy for this violation type. The student's total goes from 0 to 15: Warning."; 12.5 → 12.50; 1.234 and a past date refused; hint "Payment due in 14 days (Mon, 11 Jan 2027)." |
| B04 | Record form: character count and future-time check | **PASS** | "1987 characters left."; future time refused before submit |
| B05 | Search: a status choice submits, Clear resets that search only | **PASS** | auto-submitted (6 matching penalties.); Clear kept iq=QA4003 |
| B06 | The receipt draws its QR code and offers PDF and QR downloads | **PASS** | 225 px QR for index.php?page=penalty-pdf&reference=PN-E64F675163B6395C; Download QR and Download PDF shown |
| B07 | Narrow screen: history and student pages fit without sideways scrolling | **PASS** | page width at 390 px: staff 390 px, student 390 px |
| B08 | A penalty form is sent once and its button is then disabled | **PASS** | second submission ignored; button disabled |
