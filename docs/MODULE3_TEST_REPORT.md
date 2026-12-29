# Module 3 testing report: Manage Hardware Borrowing and Return

**Module owner:** Brhaish Abdulmajeed Gamal (CB24139). **Tested:** 27–28 Dec 2026, on `main` from commit `947445d` onwards.

## Summary

| Suite | What it covers | Result |
| --- | --- | --- |
| Automated HTTP tests (`tests/module3/run.php`) | Server rules for FR301–FR307, sessions, roles, CSRF, integration with Modules 1 and 4 | **35 PASS**, 0 FAIL, 0 BLOCKED |
| Browser checks (`tests/module3/browser-checks.js`) | JavaScript behaviour, modals, QR decoding and download, charts, mobile layout, CSP errors | **17 PASS**, 0 FAIL |
| Visual regression of the other modules after adding Bootstrap | 30 page and role screenshots compared pixel by pixel with screenshots taken before the change | No content change; see below |
| Not run (BLOCKED) | Hosted deployment, phone camera on a real device, load test, screen-reader walk-through | See "Not tested" |

The full, unedited results with evidence for each test are in:

- `docs/MODULE3_TEST_RUN.md` (HTTP tests, run 2026-12-28 00:03 +08)
- `docs/MODULE3_BROWSER_RUN.md` (browser checks, run 2026-12-28 00:03 +08)

"PASS" means the test ran and gave the expected result. "BLOCKED" means it could not be run in this environment.

## Test environment

| Item | Value |
| --- | --- |
| Web server | PHP 8.2.12 built-in server, `php -S 127.0.0.1:8010 -t public` |
| Database | XAMPP MariaDB 10.4.32. A separate database, `myfklab_m3_qa`, was rebuilt from `database/schema.sql` and `database/demo.sql` at the start of every run. The working `myfklab` database was not used or changed. |
| Test data | The demo accounts plus clearly labelled QA fixtures: students QA9001 to QA9004 (`@test.invalid` emails) and units `QA-IOT-01` to `QA-IOT-12`, owned by "QA fixture" |
| Browser | Microsoft Edge 159 (Chromium), headless, at 1366 px and 390 px wide |
| Safety | The HTTP runner refuses any database whose name does not end in `_qa` or `_test`, runs only from the command line, and `tests/` is denied to web requests (`tests/.htaccess`) |

## How to repeat the tests

```sh
# Terminal 1: the portal, against a QA database (created by the runner)
MYFKLAB_DB_NAME=myfklab_m3_qa php -S 127.0.0.1:8010 -t public

# Terminal 2: the HTTP tests, writing the results file
MYFKLAB_DB_NAME=myfklab_m3_qa php tests/module3/run.php docs/MODULE3_TEST_RUN.md

# Optional: browser checks (tools installed outside the project)
npm install --prefix /path/to/scratch puppeteer-core pngjs jsqr
NODE_PATH=/path/to/scratch/node_modules node tests/module3/browser-checks.js /path/to/output
```

On Windows with XAMPP, use `C:\xampp\php\php.exe` for `php`.

## Automated HTTP tests

| ID | Requirement | Scenario | Result |
| --- | --- | --- | --- |
| S01 | Auth | Signed-out visitor sent to sign-in | PASS |
| S02 | FR303 | QR link opens the record after sign-in | PASS |
| S03 | Auth | Sign-out is POST only and ends the session | PASS |
| S04 | Auth | Form without CSRF token refused (403) | PASS |
| S05 | Roles | Each role reaches only its Module 3 pages | PASS |
| F01 | FR301 | Search by name, category, laboratory and asset tag | PASS |
| F02 | FR301 | Maintenance, unapproved and on-loan units cannot be selected or requested | PASS |
| F03 | FR301 | Reversed, past and malformed times refused with a message | PASS |
| F04 | FR301 | 0 units, 11 units, a malformed id or a missing purpose refused | PASS |
| F05 | FR302 | Two-unit request stored with a unique `BR-` reference and audited | PASS |
| F06 | FR302 | QR code visible to the owner; 404 for another student and for unknown references | PASS |
| F07 | FR302 | Overlapping and duplicate requests refused; a later period accepted | PASS |
| F08 | FR302 | Four rounds of two simultaneous requests for one unit: one accepted, one refused, one stored | PASS |
| F09 | FR302, M1 | Rejected clearance blocks requests | PASS |
| F10 | FR302, M4 | BORROWING restriction blocks requests | PASS |
| F11 | FR302, M4 | WARNING restriction does not block | PASS |
| F12 | FR306 | Student edits purpose before pickup; staff cannot | PASS |
| F13 | FR306 | Cancel keeps the record, frees the unit; other students cannot cancel | PASS |
| F14 | FR306 | Only cancelled requests can be deleted; the deletion is audited | PASS |
| F15 | FR303 | Desk lookup by reference; unknown (404) and malformed references explained | PASS |
| F16 | FR303 | Checkout refused without identity and every unit verified | PASS |
| F17 | FR303 | Revised deadline: refused without agreement, in the past, or overlapping a later reservation; accepted with agreement, audited and shown to the student | PASS |
| F18 | FR303 | Second checkout refused | PASS |
| F19 | FR303 | Unit in maintenance or ALL_LAB restriction blocks checkout; allowed once cleared | PASS |
| F20 | FR304 | Inspecting an uncollected request refused | PASS |
| F21 | FR304 | Partial return keeps the record ACTIVE; the last item closes it; damage needs a note and sends the unit to maintenance | PASS |
| F22 | FR304 | Missing item has no return time; unit becomes MISSING and cannot be requested | PASS |
| F23 | FR305 | Late and damaged return gives exactly two violations | PASS |
| F24 | FR305 | Re-inspection refused; no duplicate violations | PASS |
| F25 | FR305, M4 | Violations appear in the Module 4 penalty records | PASS |
| F26 | FR306 | Cancel after pickup refused | PASS |
| F27 | FR306 | History search: status, keyword, `%` and `_` literal, dates, validation, staff by student ID, student isolation, overdue filter | PASS |
| F28 | FR307 | Dashboard figures equal independent calculations from raw rows | PASS |
| F29 | FR307 | Empty dashboard shows five empty states and no PHP warnings; invalid period explained | PASS |
| F30 | FR307 | Staff overdue list and duration ("1 d 2 h") | PASS |

The 12 scenarios in the proposal's Module 3 test plan map onto this list. In order: search (F01), unavailable units (F02), multi-unit request (F05), clearance (F09), restriction (F10), QR reference (F05, F06), cancellation (F13), checkout (F16–F18), partial return (F21), damage (F21), missing (F22), late and damaged violations (F23).

## Browser checks

| ID | Check | Result |
| --- | --- | --- |
| B01 | Return-before-pickup message from `setCustomValidity` | PASS |
| B02 | Catalogue refreshes in place when dates change and keeps the selection | PASS |
| B03 | Review modal lists units, times and purpose; a double click sends one request | PASS |
| B04 | QR code decodes (jsQR) to the record address; Download QR code saves `<reference>.png` | PASS |
| B05 | Cancel asks in a Bootstrap modal; "Keep request" leaves it unchanged | PASS |
| B06 | Checkout button disabled until identity and every unit are ticked, with the reason written beside it | PASS |
| B07 | Changing the deadline shows and requires the agreement box | PASS |
| B08 | Checkout confirmed in a modal and recorded | PASS |
| B09 | Inspection: selection enables fields; damage or missing makes the note required, with a matching prompt; hint text | PASS |
| B10 | Partial return through the browser; record history updates | PASS |
| B11 | Three SVG charts drawn; tooltips on hover and on keyboard focus (arrow keys on the line chart) | PASS |
| B12 | Live "Due in" and "Overdue by" text | PASS |
| B13 | Reporting period submits on change | PASS |
| B14 | No sideways scrolling at 390 px on 8 Module 3 page and role combinations | PASS |
| B15 | No script errors or Content Security Policy violations on any visited page | PASS |
| B16 | Saving a pickup correction keeps the checkout ticks, revised deadline and agreement | PASS |
| B17 | The same three borrowing tabs (Borrow equipment, My requests, Borrowing dashboard) on every student page, with the current one marked | PASS |

## Other checks

**Regression of other modules after adding Bootstrap.** Screenshots of 30 page and role combinations were taken before the change and compared pixel by pixel after it, on the same demo data. The pages covered every role, the sign-in page, and every module's pages.

- Pages outside Module 3 changed only in two ways:
  - The student sidebar has the new "Borrowing dashboard" link.
  - QR cards (equipment, booking and penalty) have a Download QR code button.
- A fieldset legend on two pages moved by 1 px.
- Page content, colours and spacing were otherwise identical.

**Use of the CSS framework.** On the seven Module 3 page and role views, 515 of 555 interface elements (92.8%) use Bootstrap classes or sit inside a Bootstrap component, and every form control on the history, desk and dashboard pages is a Bootstrap control. This was measured in the browser. The lowest page is the borrowing dashboard at 73.6%, because its stat tiles keep the shared portal design used on every dashboard.

## Defects found and fixed

| Defect | Found by | Fix |
| --- | --- | --- |
| "Delete permanently" used an inline `onsubmit` confirm, which the Content Security Policy blocked, so no confirmation appeared | Code inspection | Replaced by a Bootstrap confirmation modal (`data-confirm`), B05 |
| Staff "Borrowing desk" link opened the equipment list, not the records | Inspection | The link now opens **Borrowing desk** (`loans`) |
| Requests and cancellations were not in the audit log | Inspection | `CREATE_REQUEST` and `CANCEL_REQUEST` entries (F05, F13) |
| Checkout did not require equipment verification | Gap analysis against FR303 | Identity and per-unit verification, enforced on the server (F16) |
| History had no search; the staff reference lookup could not report a missing record | Gap analysis against FR306 | SQL search and filters; 404 with explanation (F15, F27) |
| A student could post any action value and it was treated as cancel | Inspection | Actions are now matched explicitly; unknown actions are refused (F14) |

Six tests failed on the first run. Each failure was investigated before anything was changed:

- **F17:** the application correctly refused a revised deadline that overlapped another student's next-day reservation. The test now checks that refusal explicitly and uses a deadline that does not overlap.
- **F18:** failed only as a knock-on effect of F17.
- **F01, F23, F27, F28:** errors in the test itself (counting, ENUM sort order, too weak a text match, and a chart correctly left out when its values are all zero). The assertions were corrected.

No application code was changed to make a test pass.

## Not tested (BLOCKED)

| Item | Reason |
| --- | --- |
| Deployment to the team's hosting server | The owner deploys, as agreed. Steps are in `docs/MODULE3_DEMO_GUIDE.md` |
| Scanning the QR code with a phone camera | Needs a phone on the same network. The decoded content is checked in B04; the sign-in redirect for a QR link is checked in S02 |
| Load test (NFR01) | Needs the hosting server |
| Screen reader walk-through | Not available. Labels, captions, `aria-live` and keyboard focus for charts are in place but were not checked with assistive technology |
| Firefox and Safari | Only Chromium-based Edge was available |

## Known limitations

- Equipment on loan under an active record blocks new requests for any later date until it is returned, because a return cannot be guaranteed in advance. The catalogue says "May be free later. Choose your dates to check."
- Physical deletion is limited to the owner's cancelled, never-collected requests and is recorded in the audit log. All other records can only be cancelled or closed.
- The browser checks need Node.js tools that are not project dependencies. They are installed separately, as shown above.
