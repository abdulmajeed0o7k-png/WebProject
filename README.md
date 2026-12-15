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
| Login, user management, and equipment registration | Student registration and administrator approval, hashed passwords, ID or email login, session expiry and logout, role-based access, profile editing, account management, clearance document upload with staff approve, reject, and revoke decisions, equipment model and unit registration with approval, archive and delete rules, QR equipment tags, and service-status and clearance reports |
| Lab venue and slot reservation | Lab, room, and workstation management, closure scheduling that previews and cancels affected bookings after confirmation, lab and space search, interval availability, booking creation and same-space rescheduling, cancellation, booking QR references, check-in and check-out, reservation monitoring, and booking and occupancy reports |
| Hardware borrowing and return | Equipment search, borrowing clearance and restriction checks, multi-unit requests, cancellation before pickup, and views of pickup, deadline, overdue, and inspection records |
| Penalties | Personal penalty history and restrictions, authorized incident and receipt views, and reports on fines, collections, and balances |

## QR codes and camera scanning

| Module | Display the code | Look up the record |
| --- | --- | --- |
| 1 · Equipment | In **Equipment inventory**, open an approved unit and show its QR tag. | Choose **Scan or enter a reference** in the inventory and use the camera or type the equipment reference. |
| 2 · Reservations | In **My bookings**, open a confirmed booking reference. | Use the camera or enter the reference on the bookings page. Attendance actions follow the booking's scheduled times and permissions. |
| 3 · Borrowing | As a student, open **Equipment borrowing**, choose **My requests**, and open a borrowing reference. | As Lab Technical Staff, open **Borrowing desk**, then **Borrowing records**. Scan or enter the reference and use the existing checkout or return inspection form. |
| 4 · Penalties | In **Penalties**, open a reference under **Penalty history** to show the receipt QR code. | Use the phone's Camera app to open the receipt as the owning student or authorized penalty staff. |

**Scan with camera** uses the browser's QR detector when it supports QR codes and falls back to the bundled [jsQR decoder](https://www.npmjs.com/package/jsqr/v/1.4.0). It needs camera permission and a secure browser context, such as HTTPS or localhost on the device running the scanner. **Stop camera** closes the preview. The reference field remains available if the camera cannot start.

For a phone demo, use a portal address the phone can reach. On a trusted local network, run `ipconfig` on the XAMPP computer to find its LAN IPv4 address and open the portal on both devices using that address in place of `localhost`. Display the QR code again at that address before scanning it with the phone's Camera app. A code generated at localhost points back to the device scanning it. The portal asks the phone user to sign in if needed and then opens the requested record with the usual access checks. Use HTTPS with a certificate the phone trusts for in-portal camera scanning from another device.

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
