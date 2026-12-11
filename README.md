# MyFKLab

MyFKLab is a local prototype for the UMPSA Faculty of Computing laboratory equipment and space reservation system. It uses PHP 8.2, PDO, and the MariaDB server included with XAMPP. The responsive portal uses an original campus illustration and a visual theme inspired by KALAM.

## Run locally with XAMPP

1. Put the complete `WebProject` folder in `C:\xampp\htdocs`. Keep `app`, `database`, `public`, and `scripts` together.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel. Open [phpMyAdmin](http://localhost/phpmyadmin/).
3. Import [database/schema.sql](database/schema.sql). It creates the `myfklab` database and its tables.
4. For the classroom demo, import [database/demo.sql](database/demo.sql) once into the fresh database. It adds fictional accounts and sample lab, equipment, booking, loan, and penalty records.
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
| Login, user management, and equipment registration | Student registration and administrator approval, hashed passwords, ID or email login, session expiry and logout, role-based access, profile editing, account management, clearance records, and equipment inventory |
| Lab venue and slot reservation | Lab and space search, interval availability, booking creation and same-space rescheduling, cancellation, check-in and check-out, reservation monitoring, and scheduled closures |
| Hardware borrowing and return | Equipment search, borrowing clearance and restriction checks, multi-unit requests, cancellation before pickup, and views of pickup, deadline, overdue, and inspection records |
| Penalties | Incident recording and dismissal, penalty issuance and voiding, verified full payments, automatic restrictions, private QR receipts, and report charts |

Clearance document uploads and staff reviews, inventory and closure management, and equipment checkout and inspection remain for later milestones.

## Demo Module 4

1. Open [the Module 4 checkout in XAMPP](http://localhost/WebProject-Module4/) with the demo database imported. Sign in as `FKST001` and open **Penalties**.
2. Choose **Record incident** and enter `CB24001`. Record a **Late return** with a brief description. The demo student starts with 15 points, so choosing **Issue penalty** for this incident adds 10 points and blocks equipment borrowing. Enter a fine and a due date. Record another incident and use **Dismiss incident** to show its retained reason in the register.
3. Sign in as `CB24001` and check **My penalties**, the fine, points, and current restriction. Open the penalty reference to see its QR and receipt. For a phone demo, open the portal on the computer through a hostname or LAN address that the phone can also reach. Sign in on the phone before scanning or scan again after signing in.
4. Sign back in as `FKST001`. In **Penalty history**, use **Record payment**, verify the full fine, and enter a new receipt reference. Open the student page again to see the lower balance and the same points. Use **Void penalty** to demonstrate that the reason and past payment remain on the receipt while the voided fine and points leave the active totals.
5. As `FKST001`, open the **Penalty reports** tab. As `FKLAB001`, open **Penalty reports** from the sidebar. Incident charts include dismissed records. Financial charts and totals use issued and paid penalties.

### Semester and study dates

Add a `penalties` key inside the array returned by your ignored `app/config.local.php` to supply approved semester date pairs and any known study end dates by university ID. The following dates are fictional examples.

```php
'penalties' => [
    'semester_dates' => [
        ['2026-10-01', '2027-02-28'],
        ['2027-04-01', '2027-08-31'],
        ['2027-10-01', '2028-02-29'],
    ],
    'study_end_dates' => ['CB24001' => '2029-08-31'],
],
```

Restrictions take effect immediately. The first semester counted is the current one, or the next one if the date falls between semesters. Keep at least two current or upcoming approved semesters in the configuration. When no approved semester dates are configured, the demo uses January–June and July–December and labels those restrictions **Demo semester dates**. Active semester restrictions keep their original dates while the student stays in the same tier. Exactly 80 points displays **Pending faculty confirmation** without an automatic block. Above 80 points the restriction runs through the configured study end date, or stays open-ended until a study end date is available or the student drops below that tier. Changes to a study end date take effect the next time a penalty is issued or voided for the student.

### Equipment-return handoff

The Incident Register displays the equipment tag and source reference when an incident is linked to a borrowing item. The Module 3 return writer should save an `OPEN` violation with the borrowing student as `user_id`, the returned unit as `borrowing_item_id`, the inspection or return time, and a description. Use `LATE_RETURN` after the return deadline and `DAMAGE_LOSS` for damage or a missing item. The existing unique key on borrowing item and violation type supports retry-safe writes and allows one late incident and one damage-or-loss incident for the same unit. Use a stable, distinct source reference for each incident type. The demo already contains one linked damage incident. To demonstrate late or missing cases before the live handoff is available, use **Record incident** with the matching category.

The receipt QR is generated locally using the vendored [QR Code Generator 2.0.4](https://www.npmjs.com/package/qrcode-generator/v/2.0.4).

## Project layout and database

```text
app/                  Connection, authentication, accounts, and shared HTTP helpers
  modules/            Reservation, borrowing, and penalty queries and workflows
  views/              PHP page templates, layout, and reusable view elements
database/             Schema and separately importable demo data
public/               Web entry point, stylesheet, browser script, and image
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
