# Module 3 requirement traceability: FR301 to FR307

Module 3 is Manage Hardware Borrowing and Return. Each row links a requirement from the Group 6 proposal to the code that implements it and the tests that check it.

- `S`, `F` and `T`-numbered tests are automated HTTP tests in `tests/module3/run.php`. Results are in `docs/MODULE3_TEST_RUN.md`.
- `B` tests are browser checks in `tests/module3/browser-checks.js`.

Unless stated otherwise, the code is in `app/modules/borrowing.php` (server rules) and in the views named in each row.

## FR301: Search, select and request equipment

| Requirement detail | Implementation | Tests |
| --- | --- | --- |
| Search by name or asset tag; filter by category and laboratory | `equipment_rows()`; catalogue form `#catalogue-filters` in `app/views/equipment.php` | F01 |
| Choose pickup and return times; availability for those times | `resource_interval()` (`app/modules/resources.php`), `equipment_available()` interval-overlap query; live refresh in `public/assets/portal.js` | F03, B01, B02 |
| Select several units (1 to 10) | `equipment_ids[]` checkboxes; count and id checks in `create_borrowing()`; 10-unit limit also in `portal.js` | F04, B02 |
| Purpose | Required `purpose` field (500 characters) | F04 |
| Review and confirm before sending | Review modal listing units, times and purpose (`borrowing.js`, `#borrow-form[data-confirm]`) | B03 |
| Block unavailable, damaged, missing, archived or unapproved units, and conflicting periods | Student query returns only `APPROVED` + `SERVICEABLE` units in active labs; the request re-checks each unit under `FOR UPDATE` | F02, F07, F22 |

## FR302: Validate and confirm the request

| Requirement detail | Implementation | Tests |
| --- | --- | --- |
| Active account | `locked_user()` locks and re-reads the user row in the request transaction | S05; sign-in rules shared with Module 1 |
| Approved clearance (Module 1) | `latest_clearance()` must be `APPROVED` | F09 |
| No active borrowing restriction (Module 4) | `has_restriction(..., 'borrowing', $slot)`. A WARNING restriction does not block | F10, F11 |
| Re-check availability on the server | Equipment rows locked in id order (`SELECT … FOR UPDATE`), then the overlap query | F02, F07 |
| Unique QR reference stored in the database | `resource_reference('BR')` gives `BR-` plus 16 hexadecimal characters; `borrowings.qr_reference` is `UNIQUE NOT NULL` | F05 |
| QR code shown to the student; destination page | `qr_code()` draws a code for `index.php?page=loans&reference=…`. Signed-out visitors are sent to sign in and then returned to the record. Other students get 404 | F06, S02, B04 |
| View and cancel uncollected requests | **My borrowing requests** (`app/views/loans.php`); `cancel_borrowing()` | F13 |
| No duplicate or simultaneous conflicting requests | Row locks serialise competing requests; the overlap check rejects the second; double-click protection in `borrowing.js` | F07, F08 (4 parallel rounds), B03 |
| Request recorded in the audit log | `audit(… 'CREATE_REQUEST' …)` | F05 |

## FR303: Checkout at the borrowing desk

| Requirement detail | Implementation | Tests |
| --- | --- | --- |
| Find the record by reference or QR code | **Borrowing desk** lookup form; reference matched exactly and case-insensitively; unknown references give 404 with an explanation; malformed ones are refused | F15, S02 |
| Verify equipment before checkout | Identity checkbox and one checkbox per unit, all required on the server (`identity_checked`, `verified_items[]`); checkout button enabled only when complete (`borrowing.js`) | F16, B06 |
| Re-check eligibility and units at the desk | Account active, clearance approved, no restriction, every unit `APPROVED` + `SERVICEABLE` and free until the deadline (`checkout_borrowing()`); unserviceable units are flagged on the record | F19 |
| Record pickup time and expected return | `pickup_at = NOW()` and `expected_return_at` per item; request becomes `ACTIVE` | F17 |
| Prevent double checkout | Checkout accepted only from `CONFIRMED`, inside a `FOR UPDATE` transaction | F18 |
| The purpose stays under the student's control | Only the owner can change it (`update_borrowing_purpose()`); a staff attempt is refused | F12 |
| A corrected deadline is validated, visible to the student and audited | Must be in the future and not overlap another reservation. A changed deadline needs the "agreed in person" box. The `CHECKOUT` audit entry notes the revision; the student's record shows an alert and the history | F17, B07 |

## FR304: Return and inspection

| Requirement detail | Implementation | Tests |
| --- | --- | --- |
| Full or partial return | One form lists the unreturned items. Staff select some or all; the selected items are saved in one transaction (`inspect_borrowing_items()`) | F21, B10 |
| Per-item condition GOOD, MINOR_DAMAGE, SEVERE_DAMAGE or MISSING, with notes | `record_item_inspection()`; a note is required unless the condition is GOOD (server and browser) | F21, B09 |
| Damaged or missing units become unavailable | Damage sets the unit to `MAINTENANCE`; missing sets it to `MISSING`. Neither can be requested afterwards | F21, F22 |
| No false return time for missing items | `MISSING` leaves `returned_at` NULL, also enforced by a schema `CHECK` | F22 |
| Close only when every item is returned or missing | The request becomes `CLOSED` when no item has a NULL `return_condition` | F21, F22 |
| Only checked-out items can be inspected | Inspection requires an `ACTIVE` request and a collected, uninspected item | F20, F24 |

## FR305: Violations for Module 4

| Requirement detail | Implementation | Tests |
| --- | --- | --- |
| Separate violations for late return, damage and loss | `create_equipment_violation()`: `LATE_RETURN` when returned after the deadline; `DAMAGE_LOSS` for damage or missing | F21, F22, F23 |
| Late and damaged gives two violations | Both are created for the same item | F23 |
| No duplicates | `violations` is unique on (`borrowing_item_id`, `violation_type`) and on `source_reference` (`BI-<item>-<type>`); an item cannot be inspected twice | F24 |
| Module 4 decides penalties | Violations are created `OPEN` and appear in the Module 4 penalty queue; Module 3 sets no fine or points | F25 |

## FR306: Manage borrowing records (CRUD)

| Operation | Implementation | Tests |
| --- | --- | --- |
| Create | `create_borrowing()` | F05 |
| Read and search | `borrowing_rows()` with keyword, status (including Overdue) and date filters. Students see only their own records; staff see all and can search by student name or ID. Each record shows its history from `audit_logs` (`borrowing_history()`) | F27, F06 |
| Update | Student: purpose before pickup. Staff: pickup-time correction before pickup, checkout, return inspection. All audited. Saving a pickup correction keeps what was already entered in the checkout form | F12, F17, F21, B16 |
| Delete (logical) | Cancellation sets `CANCELLED` and `cancelled_at`; the record and items stay as history and the units are freed. Not possible after pickup | F13, F26 |
| Delete (physical, limited) | Only the owner's `CANCELLED`, never-collected requests; confirmed in a modal; recorded as `DELETE_BORROWING` in the audit log. Active and closed records cannot be deleted | F14, B05 |

## FR307: Student borrowing dashboard

| Requirement detail | Implementation | Tests |
| --- | --- | --- |
| Active items and deadlines | Report J1, live countdown | F23, B12 |
| Overdue items | Report J2 with overdue duration; red warning | F23, F30 |
| History | Recent returns (J4); full searchable history on **My borrowing requests** | F27, F28 |
| Total hours | Stat tile from K, using the documented hours definition | F28 |
| Category summary | J3: items and hours per category | F28 |
| Charts from database data | Requests by status (bar), requests per month (line), hours by category (bar); every chart has a data table | F28, B11 |
| Reporting period | From and To dates, validated, submitted on change | F29, B13 |

See `docs/MODULE3_SQL_REPORTS.md` for every query.

## Security and integration rows

| Concern | Implementation | Tests |
| --- | --- | --- |
| Sign-in required; session expiry; POST-only sign-out | Shared session code (`app/auth.php`) | S01, S03 |
| CSRF on every form | `csrf_field()` and `verify_csrf()` | S04 |
| Role checks | Route roles in `public/index.php` plus `require_role()` in desk actions | S05 |
| Another student's records | 404 for references; searches limited to the student's own records | F06, F13, F27 |
| Content Security Policy | No inline script or style; Bootstrap images allowed through `img-src 'self' data:` | B15 |
| Module 1 integration | Clearance gate; inventory status and approval used for availability | F09, F02 |
| Module 4 integration | Restrictions block requests and checkout; violations feed the penalty queue | F10, F19, F25 |
