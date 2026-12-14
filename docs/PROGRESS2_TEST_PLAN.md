# Progress 2 test plan and results: Modules 1 and 2

These tests were run on 15 Dec 2026 against branch `main` (working tree, not yet committed). They used an isolated MariaDB copy built from `database/schema.sql` and `database/demo.sql`. The XAMPP demonstration database was not used. Tests ran over HTTP with the demo accounts (password `MyFKLab2026!`) and in a browser.

Status: **Pass** means the test was run and gave the expected result. **Other branch** means it belongs to a module whose code is not on `main`. **Not run** means it was not run.

| Test | Requirement | What was done | Result | Status |
| --- | --- | --- | --- | --- |
| T01 | FR101 | Registered `CB24020`; tried a protected page and sign-in | PENDING STUDENT with hashed password; protected page redirects to sign-in; sign-in says approval is pending | Pass |
| T02 | FR101 | Registered again with the same ID, then with the same email in upper case | Both rejected; one account remains | Pass |
| T03 | FR102 | Signed in by email, checked dashboard, signed out, reused old cookie | Name and role shown; old session redirected to sign-in | Pass |
| T04 | FR102 | Wrong password; pending, rejected and deactivated accounts; 31-minute idle session | Safe error each time; expired session redirected to sign-in | Pass |
| T05 | FR103 | Student posted `role=SYSTEM_ADMIN` to profile and to account management | Role unchanged; account management returned 403 | Pass |
| T06 | FR104 | Uploaded PDF and PNG; staff approved; student requested equipment | Clearance APPROVED with reviewer and time; borrowing request accepted | Pass |
| T07 | FR104 | Executable renamed `.pdf`, 6 MB PDF, PNG renamed `.pdf`, `.php` file, missing file, another student's document, other roles, direct Apache URL | All rejected (422, 404, 403); no file kept; `storage/` returns 403 from Apache | Pass |
| T08 | FR105, FR106 | Registered model and unit, rejected, edited, resubmitted, approved, opened QR page twice as two roles | One unit, one `EQ-` reference; second approval refused; name, specifications, owner, lab, service condition, approval and availability shown | Pass |
| T09 | FR201 | Created lab with its room, added workstations, edited, archived, tried to delete referenced records | Saved and audited; second room, nested workstation and duplicate names refused; referenced lab or space cannot be deleted; workstation forged into another lab blocked by the foreign key | Pass |
| T10 | FR202 | Whole-room closure over a workstation booking and a room booking | Preview lists both; stale confirmation re-previews; on confirm, both cancelled with reason in one transaction and shown to their owners | Pass |
| T11 | FR203, FR205 | 10:00–11:00 then 10:30–11:30 on the same workstation | Second booking rejected | Pass |
| T12 | FR205 | Adjacent 11:00–12:00 | Accepted | Pass |
| T13 | FR205 | Room over a booked workstation, and the reverse | Both rejected | Pass |
| T14 | FR205 | Six rounds of two users booking the same slot at the same moment | Exactly one booking per slot | Pass |
| T15 | FR204 | Edited a booking into a conflict; cancelled twice | Original times kept; second cancel changes nothing | Pass |
| T16 | FR206 | Opened own booking by reference, checked in, checked out | One check-in; actual times stored; status COMPLETED | Pass |
| T17 | FR206 | Another user's reference and check-in; cancelled booking; second check-in | Reference returns 404; check-in refused; no extra session | Pass |
| T18–T24 | FR301–FR306 | Module 3 | Implemented and tested on local branch `module3-borrowing-return`, not merged into `main` | Other branch |
| T25–T29 | FR401–FR406 | Module 4 | Teammate's branch `origin/module-4`; not part of this work | Other branch |
| T30 | FR107, FR207 | Compared dashboard charts with SQL; empty and invalid ranges | Service counts, approved-by-programme, bookings per day and occupancy hours match SQL; empty states and range error shown. FR307 and FR407 are on the other branches | Pass (M1, M2) |
| T31 | NFR01 | 50-user load test on target host | Needs the agreed host | Not run |
| T32 | NFR03, NFR04 | New pages and documents without a session; wrong roles; POST without CSRF token | Redirect to sign-in; 403 or 404 for wrong roles; 403 without token | Pass |
| T33 | NFR05 | New pages at 360 px and desktop | No horizontal overflow; labelled fields | Pass (layout); full keyboard walk-through not run |
| T34 | NFR07 | Restore database and private files into staging | Needs a staging host | Not run |
| T35 | NFR06 | Forced error during return inspection | Module 3 branch | Other branch |
| T36 | NFR08 | Typed booking and equipment references without a camera | Manual lookup works with the same checks | Pass |

## Additional checks

- **Concurrency.** Five rounds of a booking racing a closure left no booking overlapping an active closure. Three parallel clearance submissions created one record, and the files from the refused ones were deleted.
- **Inventory rules.** A unit on loan or held by a confirmed request cannot be archived or have its service condition changed. A model can be deleted only when it has no units. Archiving a model archives its free units. Archived units leave the borrowing catalogue.
- **Closures.** A checked-in session blocks a closure. A workstation closure affects only that workstation and whole-room bookings. Started and cancelled closures cannot be edited. A closure can be cancelled with a reason until it ends.
- **Regression.** The 45 role and page combinations that existed before were compared with a baseline from commit `385c832`. The only differences are the new menu items, the renamed Technical Staff link (**Borrowing desk**), the booking lookup form, the **Manage closures** link and the new clearance workflow.
- **Database.** The schema dump equals the Progress 1 baseline: all 15 tables kept, with no change to the schema.
- **QR codes.** They render in the browser and contain the portal link. They were not decoded with a phone camera in this run.
