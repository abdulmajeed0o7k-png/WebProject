# Module 3 rubric compliance report

**Module 3:** Manage Hardware Borrowing and Return. **Owner:** Brhaish Abdulmajeed Gamal (CB24139). **Group 6, MyFKLab, BCS2243.**

This report maps each criterion of the final prototype rubric to evidence in the code and in the test results. The status column says what the evidence shows. It is not a mark: the lecturer decides the mark. Where a criterion depends on work outside Module 3 (deployment, the other members' modules), that is stated.

- Test results: `docs/MODULE3_TEST_RUN.md` (35 HTTP tests) and `docs/MODULE3_BROWSER_RUN.md` (15 browser checks).
- Requirement coverage: `docs/MODULE3_TRACEABILITY.md`.
- Queries: `docs/MODULE3_SQL_REPORTS.md`.

The rubric template mentions a parking system. It was read as a generic template, and every criterion is applied to the borrowing module.

| # | Criterion (marks) | Evidence | Status |
| --- | --- | --- | --- |
| 1 | Consistent design (2) | Module 3 pages use the shared layout, sidebar, typography and colour tokens. Bootstrap components are themed with the same tokens through the bridge in `public/assets/portal.css` (section 1b). Pixel comparison of 30 pages before and after: other modules unchanged apart from the new navigation link and QR download button | Evidence in place |
| 2 | Login, logout and session (4) | Shared sign-in with throttling, 30-minute idle and 8-hour absolute session limits, POST-only sign-out that destroys the session. Every Module 3 route requires sign-in and a role. QR links return the user to the record after sign-in. Tests S01–S05 | Evidence in place |
| 3 | Appropriate HTML elements, more than 90% (4) | `form`, `fieldset`/`legend`, `label` for every control, `input type="search"`, `"date"` and `"datetime-local"`, `select`, `textarea`, `table` with `caption`, `thead`, `th scope` and `tfoot`, `dl` for record details, `ol` for history, `article`/`section` with headings, `figure`/`figcaption` for QR codes, `canvas`, native `dialog` for equipment details, `details`/`summary` for optional forms | Evidence in place (by inspection) |
| 4 | CSS framework, more than 80% of the UI (4) | Bootstrap 5.3.3, served locally (`public/assets/vendor/bootstrap`, MIT licence). Module 3 uses its grid (`row`, `col-*`, `row-cols-*`), cards, forms (`form-control`, `form-select`, `form-check`, `form-label`, `form-text`), buttons, tables, alerts, badges, list groups, modals and utilities. Measured in the browser: 515 of 555 interface elements (92.8%) on the seven Module 3 page and role views | Evidence in place for Module 3. Other members convert their own pages for their own marks |
| 5 | JavaScript, at least 3 working methods (4) | `public/assets/borrowing.js`: confirmation and review modals (Bootstrap `Modal`), `setCustomValidity` date checks, checkout verification gating, inspection form logic, double-submit prevention, live countdown (`setInterval`), auto-submit. `public/assets/charts.js`: SVG charts with tooltips and keyboard focus. `public/assets/qr.js`: QR drawing and PNG download (`canvas.toBlob`). `portal.js`: catalogue live refresh (`fetch`, `DOMParser`). Browser checks B01–B17 | Evidence in place |
| 6 | Complete prototype requirements (4) | FR301–FR307 implemented; each requirement detail is traced to code and tests in `docs/MODULE3_TRACEABILITY.md` | Evidence in place |
| 7 | QR code generation and storage (2) | Unique `BR-` plus 16 hexadecimal reference generated per request and stored in `borrowings.qr_reference` (`UNIQUE NOT NULL`); the QR code encodes the record's address. Tests F05, B04 | Evidence in place |
| 8 | QR destination page (2) | The code opens **Borrowing records** for that reference. The owner sees status, items, deadlines and history; staff see the desk actions; other students get 404. Signed-out users sign in and are returned to the record. Tests S02, F06, F15 | Evidence in place |
| 9 | Single-table reports, at least 2 (2) | Student: requests by status (S1) and requests per month (S2) from `borrowings`. Staff: desk totals (T1, `borrowing_items`) and requests by status (T2, `borrowings`) | Evidence in place |
| 10 | JOIN reports, at least 3 (8) | Student: active items and deadlines (J1, 5 tables), overdue items with duration (J2), items and hours by category (J3), recent returns (J4). Staff: most borrowed models (T3) and overdue follow-up (T4, 5 tables) | Evidence in place |
| 11 | COUNT() and SUM() (2) | Period totals (`COUNT(DISTINCT …)`, `COUNT`, `SUM` of borrowing seconds), category items and hours, staff desk totals. Figures checked against independent calculations in F28 | Evidence in place |
| 12 | Charts, at least 2 (4) | Student dashboard: requests by status (bar), requests per month (line), hours by category (bar). Staff: requests by status and most borrowed models (bar). All drawn from database data, with data tables and tooltips. B11 | Evidence in place |
| 13 | Search, at least 3 functions (4) | Equipment catalogue (name or tag, category, lab, dates); borrowing history (keyword, status including Overdue, date range) for students and staff; exact reference lookup at the desk; reporting period. `LIKE` wildcards escaped. Tests F01, F27, F15, F29 | Evidence in place |
| 14 | Module integration (4) | Module 1: clearance gate, equipment approval and service status, shared accounts and roles. Module 4: restrictions block requests and checkout; late, damage and loss violations go to the penalty queue. Tests F09, F02, F10, F19, F25 | Evidence in place for Module 3's side |
| 15 | Git and deployment (4) | Work committed on `main` in described commits, with a pre-change tag `pre-module3-final`. No secrets committed (`app/config.local.php` is ignored). No database migration is needed for deployment. Deployment steps are in `docs/MODULE3_DEMO_GUIDE.md` | Git: in place. Deployment: **pending**. Pushed to GitHub `main`; the owner deploys |
| 16 | Logical system flow (6) | Request (CONFIRMED) → checkout (ACTIVE) → partial or full return → CLOSED; cancel only before pickup; delete only cancelled. Every transition is checked on the server inside a locked transaction and recorded in the history. Tests F13–F26 cover valid and invalid transitions. For first-time users, every student borrowing page has the same three tabs (Borrow equipment, My requests, Borrowing dashboard), tasks are shown as numbered steps, and a button that is not ready says why (B06, B17) | Evidence in place |

## What still depends on people outside this work

1. **Deployment (criterion 15).** Push `main` and deploy to the agreed host. Follow `docs/MODULE3_DEMO_GUIDE.md`, section "Deployment readiness". Then retest the QR code with a phone at the hosted address.
2. **Other modules and criterion 4.** Bootstrap is loaded on every page and themed to match, so the other members' pages already look the same. For their own CSS-framework marks, they should use Bootstrap classes in their views, as Module 3 does.
3. **Shared changes to confirm with the team.** All were checked against the pages they affect:
   - `layout.php`: the Bootstrap files and navigation entries.
   - The CSP line in `index.php`.
   - The Bootstrap bridge in `portal.css`.
   - The QR download button in `qr.js` and `qr_code()`.
   - The optional chart type in `report_chart()`.
   - The `data-no-stack` option in `portal.js`.
