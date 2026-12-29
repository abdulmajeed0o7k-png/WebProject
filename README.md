# MyFKLab

MyFKLab is a local prototype for the UMPSA Faculty of Computing laboratory equipment and space reservation system. It uses PHP 8.2, PDO, and the MariaDB server included with XAMPP. The responsive portal uses an original campus illustration and a visual theme inspired by KALAM.

## Run locally with XAMPP

1. Put the complete `WebProject` folder in `C:\xampp\htdocs`. Keep `app`, `database`, `public`, and `scripts` together.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel. Open [phpMyAdmin](http://localhost/phpmyadmin/).
3. Import [database/schema.sql](database/schema.sql). It creates the `myfklab` database and its tables.
4. For the classroom demo, import [database/demo.sql](database/demo.sql) once into the fresh database. It adds fictional accounts and sample lab, equipment, booking, loan, and penalty records.
   For fuller dashboards, import [database/sample_data.sql](database/sample_data.sql) once after it. It removes earlier bookings, borrowings, incidents and penalties, keeps every account, and adds invented students, staff, equipment and four months of activity. Make a backup first.
5. Open [MyFKLab](http://localhost/WebProject/). Apache redirects the project root to `public/`.

The default development connection uses `127.0.0.1:3306`, database `myfklab`, user `root`, and a blank password. If your MySQL port or credentials differ, copy `app/config.local.example.php` to `app/config.local.php` and change the values. You can also set `MYFKLAB_DB_HOST`, `MYFKLAB_DB_PORT`, `MYFKLAB_DB_NAME`, `MYFKLAB_DB_USER`, and `MYFKLAB_DB_PASSWORD`. Local file values override the environment.

If a separate MySQL service already uses port 3306, the XAMPP MySQL instance needs a free port such as 3307. Set the same port in the XAMPP MySQL configuration, phpMyAdmin connection settings, and the MyFKLab connection.

To create an administrator on a fresh database without the demo records, run this command from the project directory and follow the prompts.

```powershell
C:\xampp\php\php.exe scripts/create-admin.php
```

You can also preview the source checkout using the XAMPP PHP executable. Keep MySQL running and open [the local preview](http://127.0.0.1:8000/).

```powershell
C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public
```

## Demo accounts

All demo accounts share the password `MyFKLab2026!`. Sign in using the university ID or the email shown below.

| University ID | Email | Role |
| --- | --- | --- |
| `CB24001` | `ahmad@example.test` | Student |
| `FKFC001` | `faculty@example.test` | Faculty Staff |
| `FKST001` | `technical@example.test` | Lab Technical Staff |
| `FKLAB001` | `labadmin@example.test` | Lab Administrator |
| `FKADM001` | `admin@example.test` | System Administrator |

Use `CB24002`, `CB24003`, and `CB24004` to demonstrate pending, rejected, and deactivated sign-in attempts. To demonstrate the full path, register a new student, sign in as `FKADM001`, open **User accounts**, select the new account, and set its status to **Active (approved)**. Sign out and use the new student's credentials.

## Prototype coverage

| Module | Working pages and behavior |
| --- | --- |
| Login, user management, and equipment registration | Student registration and administrator approval, hashed passwords, ID or email login, session expiry and logout, role-based access, profile editing, changing a password, a forgotten-password request that a System Administrator answers with a one-time reset link, account management, clearance document upload with staff approve, reject, and revoke decisions, equipment model and unit registration by Lab Technical Staff, which approves each unit and creates its QR code at once, with edit, archive and delete rules, QR equipment tags, and service-status and clearance reports |
| Lab venue and slot reservation | Lab, room, and workstation management with an Active or Inactive status, a separate Archive and Restore, and an **Archived** tab, closure scheduling that previews and cancels affected bookings after confirmation, lab and space search by date, time, laboratory and type, a booking summary before confirming, bookings of 30 minutes to 8 hours, changing the time or space of a future booking, cancellation, booking QR pages that the Lab Administrator scans to check people in and out, automatic check-out at the end time, a Missed label, reservation search, and booking, occupancy and borrowed-equipment reports by date and laboratory |
| Hardware borrowing and return | Equipment search, borrowing clearance and restriction checks, multi-unit requests with a review step, purpose editing and cancellation before pickup, automatic cancellation when the student can no longer borrow, staff cancellation of requests that nobody collected, a staff **Borrowing desk** with reference lookup, identity and per-unit collection checks, full or partial return inspection with late, damage, and loss violations, a searchable request history, and a student **Borrowing dashboard** with charts and join reports. Tests are in `tests/module3/` |
| Penalties | Policy-breach incident recording, editing, dismissal and deletion of mistaken manual incidents; a summary page for every incident with its outcome, dismissal reason and history; automatic late-return and damage or loss incidents from return inspection; penalty notices with 10, 15 or 20 demerit points, a due date and a QR receipt (web and PDF); one-click confirmation of a full payment with an automatic receipt number; void and reissue with history kept; restrictions recalculated from Table 3 and enforced on borrowing, collection, booking and check-in; penalty and incident search by keyword, status and violation type; a staff **Penalty enforcement** dashboard (overdue penalties, violation trend, enforcement in force, highest demerit totals) and period **Reports** (collections, fines by violation type and by equipment category). Tests are in `tests/module4/` |

## QR codes and reference lookup

| Module | Display the code | Look up the record |
| --- | --- | --- |
| 1 · Equipment | In **Equipment inventory**, open a unit and show its QR tag. | Choose **Enter an equipment reference** in the inventory and type the equipment reference. |
| 2 · Reservations | In **My bookings**, open a confirmed booking reference. | Enter the reference on the bookings page. During the booked time, the Lab Administrator scans the code and checks the person in and out. |
| 3 · Borrowing | As a student, open **Equipment borrowing**, choose the **My requests** tab, and open a borrowing record. Use **Download QR code** to save it. | As Lab Technical Staff, open **Borrowing desk**, enter the reference, and use the collection or return inspection form. Scanning the code opens the same record after sign-in. |
| 4 · Penalties | In **Penalties**, open a reference under **Penalty history** to show the receipt QR code. | Use the phone's Camera app to open the receipt as the owning student or authorized penalty staff. |

The portal displays QR codes and provides reference fields for looking up records. It does not request camera access.

Clearance documents (PDF, JPG, or PNG, up to 5 MB each) are checked against their real content and stored under random names in `storage/`, outside `public/`. Only the owner and Lab Technical Staff can open them, through the portal. Set `MYFKLAB_STORAGE_PATH` to move this folder outside the web root on a shared host. The demo clearance rows point to placeholder file names, so their documents show as not available.

Closure cancellations are recorded on the booking with the reason, shown in **My bookings**, and announced on the student's or staff member's dashboard. The portal does not send email.

## Project layout and database

```text
app/                  Connection, authentication, accounts, and shared HTTP helpers
  modules/            Reservation, borrowing, and penalty queries and workflows
  views/              PHP page templates, layout, and reusable view elements
database/             Schema and separately importable demo data
public/               Web entry point, stylesheet, browser scripts, QR library, and image
storage/              Private clearance uploads (not served by Apache, ignored by Git)
scripts/              Command-line System Administrator bootstrap
```

The schema maps the proposal's 14 entities to InnoDB tables. The additional `login_throttles` table supports sign-in rate limits. Unique keys protect university IDs, emails, asset tags, references, and receipt numbers. Foreign keys connect shared users and resources to their records. A workstation references a room in the same lab, a loan can contain multiple physical equipment units, and each violation can have one penalty. Interval checks use Malaysia time and allow one booking to start when another ends. Booking and borrowing writes lock the affected room or equipment before checking availability.

The public directory is the web entry point. The project-root redirect and Apache access rules also support XAMPP's standard `htdocs` setup.

## Design references

The portal takes its campus imagery and academic styling cues from the [UMPSA KALAM student guide](https://flexmc.umpsa.edu.my/index.php/internal-umpsa/resources/poster/36-students-guide-to-kalam/file).

[Campus illustration](public/assets/campus.jpg) was created with the built-in ImageGen tool.

<details>
<summary>Image prompt</summary>

> Photorealistic wide editorial website hero photograph for MyFKLab, a Malaysian university faculty laboratory portal. A fictional modern Faculty of Computing campus in tropical Malaysia, low contemporary university academic buildings faced in light sandstone and glass, shaded covered paths, landscaped palm trees and foliage, reflecting water in foreground, golden warm daylight. Three-quarter aerial viewpoint, buildings and warm light concentrated on the right half; naturally darker quiet foliage and shaded water on the left. Refined academic architectural photography with natural neutral colors, subtle warm highlights, exceptionally realistic, sharp, no people, no lettering, no signage, no logos, no overlays or graphic elements. Landscape image.

</details>
