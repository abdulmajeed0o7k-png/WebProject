# Module 3 presentation demo guide

A script for demonstrating Manage Hardware Borrowing and Return in about 12 minutes, followed by the deployment readiness checklist. Every step uses the demo accounts. All passwords are `MyFKLab2026!`.

| Account | Role | Use in the demo |
| --- | --- | --- |
| `CB24001` Ahmad Rahman | Student, approved clearance | Requests, QR code, dashboard |
| `FKST001` Nur Aisyah | Lab Technical Staff | Borrowing desk: checkout and returns |
| `CB24002` | Student, pending registration | Optional: cannot sign in |

## Before the presentation

1. Import a fresh copy of the demo data: `database/schema.sql` then `database/demo.sql`, into the demo database only. The demo data contains one active loan (`BR-DEMO-1101`) and one closed loan with minor damage (`BR-DEMO-1102`).
2. Open two browser windows, one normal and one private, so the student and the staff member can stay signed in side by side.
3. Optional: to scan the QR code with a phone, open the portal at the computer's LAN address on both devices (see the README section on QR codes). A code generated at `localhost` points the phone back to itself.
4. Optional, to show the tests: run `tests/module3/run.php` against a QA database before the session and keep `docs/MODULE3_TEST_RUN.md` open.

## Demo script

### 1. Sign in and the student's view (criteria 2, 12)

1. Sign in as **CB24001**. The **Overview** shows the borrowing summary: total hours and overdue items.
2. Open **Borrowing dashboard**.
   - **Right now:** the item in custody, with its deadline counting down.
   - **Borrowing history:** change **From**, and the page reloads by itself.
   - **Charts:** hover a bar or a point on the line to see its tooltip, and open **Data table** under a chart.
   - Point out the explanation of how hours are counted.

> Talking point: every figure is a query on the database. `docs/MODULE3_SQL_REPORTS.md` lists them. Single-table reports: S1 and S2. Joins: J1 to J4. COUNT and SUM: the totals and the category table.

### 2. Search and request (FR301, FR302; criteria 3, 4, 5, 13)

1. Open **Equipment borrowing**. Type `esp` in the search box: the list filters as you type. Try **Category** and **Laboratory**.
2. Choose a **Pickup** time tomorrow and a **Return** time a few hours later. The catalogue refreshes in place.
   - The Meta Quest under maintenance is listed as unavailable and cannot be selected.
   - Set the return time before the pickup time to show the browser message, then fix it.
3. Select two units. The dark bar at the bottom counts them.
4. Enter a purpose and choose **Review request**. The review modal lists the units, the times and the purpose. Choose **Confirm request**.
5. The record page opens with the **QR code** and reference. Choose **Download QR code**.

> Talking point: the browser only explains the rules. The server re-checks the account, the Module 1 clearance, any Module 4 restriction and availability, with the unit rows locked. Test F08 sends two requests at the same instant: exactly one wins.

### 3. Manage the request (FR306)

1. On the record, open **Edit purpose**, change it and save. **Record history** shows the request and the edit.
2. Open **My borrowing requests** and search by keyword, status or dates.

### 4. The QR code at the desk (FR303; criteria 7, 8)

1. In the staff window, sign in as **FKST001**. **Borrowing desk** is in the sidebar.
2. Type the new reference into **Find a borrowing record**, or scan the QR code with the phone and sign in there. Either way the same record opens.
3. Show that **Record checkout** stays disabled. Tick the student card check and choose **Mark all units verified**.
4. Optional: change the **Return deadline**. The agreement box appears and becomes required.
5. Choose **Record checkout** and confirm in the modal. The record is **Active**, with the pickup time and deadline.

> Talking point: staff cannot change the student's purpose. A revised deadline is only accepted with the student's agreement. It is written to the history, and the student sees an alert on the record.

### 5. Returns and violations (FR304, FR305; criterion 14)

1. On the active record, in **Return and inspect equipment**, select one item as **Good** and save. The record stays **Active**: this is a partial return.
2. Select the other item as **Minor damage**. The note becomes required and the hint explains the consequence. Add a note and save. The record is **Closed**.
3. Open **Penalties** as staff. The damage violation is waiting for Module 4's review.
4. In the student window, reload the record: the history shows checkout and inspections.

> Talking point: a missing item is recorded without a return time, because a false time would distort the hours. Damaged units go to maintenance; missing ones are marked missing. A late, damaged return creates two separate violations (test F23), never duplicates (F24).

### 6. Cancel and delete (FR306)

1. As the student, request one more unit, then choose **Cancel request**. Confirm in the modal. The record stays in the history as **Cancelled**, and the unit is free again.
2. On the cancelled record, choose **Delete permanently** and confirm. Only cancelled, never-collected requests can be deleted, and the deletion is kept in the audit log.

### 7. Staff reports and sign-out

1. As staff, open **Overview**: items on loan, overdue items and hours, the two charts, and **Overdue items to follow up**.
2. **Sign out**. Opening a record address afterwards asks for sign-in again.

### Questions you may be asked

| Question | Answer |
| --- | --- |
| Why can't a unit on loan be requested for next month? | A return is not guaranteed, so the system does not promise the unit until it is back. The catalogue explains this. |
| What stops two students booking the same unit? | Equipment rows are locked (`SELECT … FOR UPDATE`) in a fixed order inside a transaction, then availability is re-checked. Test F08. |
| Why cancel instead of delete? | Cancellation keeps the history and audit trail. Physical deletion is limited to cancelled, uncollected requests. |
| Where are the penalties calculated? | In Module 4. Module 3 records the facts (late, damaged or missing) as open violations. |
| How was it tested? | 35 automated HTTP tests on an isolated QA database and 15 browser checks. See `docs/MODULE3_TEST_REPORT.md`. |

## Deployment readiness

The owner deploys, as agreed. These steps were prepared but **not run**: nothing has been pushed or uploaded.

### What changed for deployment

- **Code only.** No database change: the schema is the same as on the server since commit `3de4bc4`, and the Module 3 tables were checked column by column against the working database.
- **New static files:** `public/assets/vendor/bootstrap/` (Bootstrap 5.3.3, served locally, no CDN), `public/assets/borrowing.js` and `public/assets/charts.js`.
- **New route:** `index.php?page=borrowing-dashboard` (students).
- The Content Security Policy now includes `img-src 'self' data:`. It is set in `public/index.php`, so no server configuration is needed.
- **PHP 8.1 or later** (the project already requires it). MariaDB 10.4 or MySQL 8.0.16 or later.

### Checklist

1. On the development computer: `git status` is clean, and `git log` shows the Module 3 commits on `main`.
2. Run the tests against a QA database: 35 PASS (see "How to repeat the tests" in the test report).
3. Push `main` to GitHub: `git push origin main`. Review the commits first if teammates have pushed since.
4. On the host, update the files from `main` (git pull, or upload the changed files). `tests/` and `docs/` are optional on the host. `tests/` is denied to web requests and only runs from the command line.
5. Do **not** upload `app/config.local.php` from a development machine. The host keeps its own copy with the hosted database settings.
6. Do **not** import `schema.sql` or `demo.sql` over the hosted database: no database change is needed.
7. Smoke test on the host:
   - Sign in as a student and open **Borrowing dashboard**.
   - Request a unit and open its QR code. Scan it with a phone and sign in as staff.
   - Check the request out, return it, then sign out.
   - Check the browser console for errors.

### Rollback

The tag `pre-module3-final` marks `main` before this work (commit `3de4bc4`). To undo on the host, check out that tag's files, or `git revert` the Module 3 commits. Neither step touches the database.
