# Module 3 reports: the SQL behind each figure

This document explains every report on the Module 3 dashboards: what it shows, which tables it reads, and the query that produces it. All queries use prepared statements with `?` placeholders. A student only ever sees rows where `borrowings.student_id` is their own user ID.

- **Student dashboard:** the **Borrowing dashboard** page (`index.php?page=borrowing-dashboard`). The queries are in `student_borrowing_report()` in `app/modules/borrowing.php`; the page is `app/views/borrowing_dashboard.php`.
- **Staff reports:** the **Borrowing reports** section of the technical staff **Overview** (`app/views/dashboard.php`).

## Terms used below

| Term | Meaning |
| --- | --- |
| Request | One row in `borrowings`: a student's request for 1 to 10 units for a period. It has one QR reference. |
| Item | One row in `borrowing_items`: one physical unit within a request. Pickup, deadline, return time and inspection are recorded per item. |
| In custody | Item collected (`pickup_at` set) and not yet inspected (`return_condition` is NULL), within an `ACTIVE` request. |
| Overdue | In custody and `expected_return_at` is earlier than now. |
| Reporting period | The **From** and **To** dates on the student dashboard. They default to the first day of the month 11 months ago through today, and may cover up to two years. A request falls in the period when its `created_at` (the time it was made) is on or after **From** 00:00 and before the day after **To**. |

## How borrowing hours are counted

One definition is used everywhere, stored once as the constant `BORROWED_SECONDS` in `app/modules/borrowing.php`:

```sql
CASE WHEN i.pickup_at IS NULL OR i.return_condition = 'MISSING' THEN 0
     WHEN i.returned_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, i.pickup_at, i.returned_at)
     ELSE GREATEST(TIMESTAMPDIFF(SECOND, i.pickup_at, NOW()), 0) END
```

In plain words:

- A returned item counts from pickup to return.
- An item still on loan counts from pickup to now, so the figure grows while the student holds it.
- A missing item counts as zero. It has no return time, and inventing one would be false.
- An item never collected counts as zero.

The sum is divided by 3600 to give hours, shown with two decimals.

## Student dashboard

| # | Report | Kind | Tables | Shown as |
| --- | --- | --- | --- | --- |
| S1 | Requests by status | Single table, `COUNT` | `borrowings` | Bar chart and data table |
| S2 | Requests per month | Single table, `COUNT` | `borrowings` | Line chart and data table |
| K | Period totals: requests, items, items collected, borrowing hours | Join, `COUNT` and `SUM` | `borrowings`, `borrowing_items` | Three stat tiles |
| J1 | Active items and deadlines | Join (5 tables) | `borrowing_items`, `borrowings`, `equipment`, `equipment_models`, `labs` | Table with live countdown, and the "Items in your custody" and "Next deadline" tiles |
| J2 | Overdue items with overdue duration | Join (4 tables) | `borrowing_items`, `borrowings`, `equipment`, `equipment_models` | List with duration badges, the "Overdue items" tile and the red warning |
| J3 | Items and hours by equipment category | Join (4 tables), `COUNT` and `SUM` | `borrowing_items`, `borrowings`, `equipment`, `equipment_models` | Bar chart (hours) and a table (items and hours, with totals) |
| J4 | Recent returns | Join (4 tables) | `borrowing_items`, `borrowings`, `equipment`, `equipment_models` | Table of the latest 10 inspected items |

S1, S2, K, J3 and J4 cover the reporting period. J1 and J2 show the situation right now, whatever period is chosen.

### S1. Requests by status (single table)

How many of the student's requests in the period are confirmed (awaiting pickup), active, closed or cancelled.

```sql
SELECT status, COUNT(*) AS requests FROM borrowings
WHERE student_id = ? AND created_at >= ? AND created_at < ?
GROUP BY status ORDER BY requests DESC, status
```

### S2. Requests per month (single table)

How many requests the student made in each month. PHP first lists every month of the period with 0, so months with no requests still appear on the line.

```sql
SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS requests FROM borrowings
WHERE student_id = ? AND created_at >= ? AND created_at < ?
GROUP BY month
```

### K. Period totals (COUNT and SUM)

`COUNT(DISTINCT b.borrowing_id)` counts requests once even though the join returns one row per item.

```sql
SELECT COUNT(DISTINCT b.borrowing_id) AS requests, COUNT(i.borrowing_item_id) AS items,
       COUNT(CASE WHEN i.pickup_at IS NOT NULL THEN 1 END) AS collected,
       COALESCE(SUM(<BORROWED_SECONDS>), 0) / 3600 AS hours
FROM borrowings b JOIN borrowing_items i ON i.borrowing_id = b.borrowing_id
WHERE b.student_id = ? AND b.created_at >= ? AND b.created_at < ?
```

### J1. Active items and deadlines (join)

Everything the student holds now, soonest deadline first, with the unit's home laboratory (where it goes back) and the minutes left. A negative number of minutes means overdue.

```sql
SELECT b.qr_reference, m.model_name, m.category, e.asset_tag, l.lab_name, i.pickup_at, i.expected_return_at,
       TIMESTAMPDIFF(MINUTE, NOW(), i.expected_return_at) AS minutes_left
FROM borrowing_items i JOIN borrowings b ON b.borrowing_id = i.borrowing_id
JOIN equipment e ON e.equipment_id = i.equipment_id JOIN equipment_models m ON m.model_id = e.model_id
JOIN labs l ON l.lab_id = e.lab_id
WHERE b.student_id = ? AND b.status = 'ACTIVE' AND i.pickup_at IS NOT NULL AND i.return_condition IS NULL
ORDER BY i.expected_return_at, e.asset_tag
```

### J2. Overdue items and how long they are overdue (join)

```sql
SELECT b.qr_reference, m.model_name, e.asset_tag, i.expected_return_at,
       TIMESTAMPDIFF(MINUTE, i.expected_return_at, NOW()) AS minutes_overdue
FROM borrowing_items i JOIN borrowings b ON b.borrowing_id = i.borrowing_id
JOIN equipment e ON e.equipment_id = i.equipment_id JOIN equipment_models m ON m.model_id = e.model_id
WHERE b.student_id = ? AND b.status = 'ACTIVE' AND i.pickup_at IS NOT NULL AND i.return_condition IS NULL
  AND i.expected_return_at < NOW()
ORDER BY minutes_overdue DESC, e.asset_tag
```

`minutes_label()` turns the minutes into text such as "1 d 2 h" or "4 h 10 min". In the browser, `borrowing.js` keeps the "Due in" and "Overdue by" text current without a reload.

### J3. Items and borrowing hours by category (join, COUNT and SUM)

```sql
SELECT m.category, COUNT(*) AS items, ROUND(SUM(<BORROWED_SECONDS>) / 3600, 2) AS hours
FROM borrowing_items i JOIN borrowings b ON b.borrowing_id = i.borrowing_id
JOIN equipment e ON e.equipment_id = i.equipment_id JOIN equipment_models m ON m.model_id = e.model_id
WHERE b.student_id = ? AND b.created_at >= ? AND b.created_at < ?
GROUP BY m.category ORDER BY hours DESC, items DESC, m.category
```

The category rows add up to the period totals (K), so the table's Total row matches the stat tiles. The chart is left out when every category has 0 hours, because an all-zero bar chart says nothing; the table still lists the items.

### J4. Recent returns (join)

The latest 10 inspected items in the period, with condition, hours and whether the return was late.

```sql
SELECT b.qr_reference, m.model_name, e.asset_tag, i.pickup_at, i.returned_at, i.expected_return_at,
       i.return_condition, ROUND((<BORROWED_SECONDS>) / 3600, 2) AS hours,
       (i.returned_at IS NOT NULL AND i.returned_at > i.expected_return_at) AS late
FROM borrowing_items i JOIN borrowings b ON b.borrowing_id = i.borrowing_id
JOIN equipment e ON e.equipment_id = i.equipment_id JOIN equipment_models m ON m.model_id = e.model_id
WHERE b.student_id = ? AND b.created_at >= ? AND b.created_at < ? AND i.return_condition IS NOT NULL
ORDER BY COALESCE(i.returned_at, i.pickup_at) DESC LIMIT 10
```

The full history, with search, is on **My borrowing requests** (see the search section below).

## Technical staff reports (Overview page)

| # | Report | Kind | Tables |
| --- | --- | --- | --- |
| T1 | Items on loan, overdue items, borrowing hours of returned items | Single table, `COUNT` and `SUM` | `borrowing_items` |
| T2 | Borrowing requests by status (bar chart) | Single table, `COUNT` | `borrowings` |
| T3 | Most borrowed equipment models (bar chart) | Join, `COUNT` | `borrowing_items`, `equipment`, `equipment_models` |
| T4 | Overdue items to follow up | Join (5 tables) | `borrowing_items`, `borrowings`, `users`, `equipment`, `equipment_models` |

```sql
-- T1
SELECT COUNT(CASE WHEN pickup_at IS NOT NULL AND return_condition IS NULL THEN 1 END) AS on_loan,
       COUNT(CASE WHEN pickup_at IS NOT NULL AND return_condition IS NULL AND expected_return_at < NOW() THEN 1 END) AS overdue,
       COALESCE(SUM(CASE WHEN returned_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, pickup_at, returned_at) END), 0) / 3600 AS hours
FROM borrowing_items;

-- T2
SELECT status, COUNT(*) AS total FROM borrowings GROUP BY status ORDER BY total DESC, status;

-- T3
SELECT m.model_name, COUNT(*) AS items FROM borrowing_items i
JOIN equipment e USING (equipment_id) JOIN equipment_models m USING (model_id)
GROUP BY m.model_id, m.model_name ORDER BY items DESC, m.model_name LIMIT 6;

-- T4
SELECT b.qr_reference, u.full_name, u.university_id, e.asset_tag, m.model_name, i.expected_return_at,
       TIMESTAMPDIFF(MINUTE, i.expected_return_at, NOW()) AS minutes_overdue
FROM borrowing_items i JOIN borrowings b USING (borrowing_id) JOIN users u ON u.user_id = b.student_id
JOIN equipment e USING (equipment_id) JOIN equipment_models m USING (model_id)
WHERE b.status = 'ACTIVE' AND i.pickup_at IS NOT NULL AND i.return_condition IS NULL AND i.expected_return_at < NOW()
ORDER BY minutes_overdue DESC LIMIT 10;
```

T1's hours count only returned items. It measures completed desk work, not the student's current custody time.

## Search functions

| # | Search | Where | How it filters |
| --- | --- | --- | --- |
| Q1 | Equipment catalogue: name or asset tag, category, laboratory, pickup and return times | **Equipment borrowing** | `equipment_rows()`: `LIKE` on model name and asset tag; equality on category and lab; availability by interval overlap |
| Q2 | Borrowing history: keyword, status (including Overdue), date range | **My borrowing requests** (own records) and **Borrowing desk** (all records) | `borrowing_rows()` with `borrowing_filters()`. The keyword matches reference, purpose, model, asset tag and category, plus student name and ID for staff. A request is listed in full if any of its items matches. |
| Q3 | Reference lookup, exact | **Borrowing desk** (typed, or opened from the QR code) | `WHERE b.qr_reference = ?` |
| Q4 | Reporting period | **Borrowing dashboard** | `report_period()`: two valid dates, at most two years |

Keyword searches escape the `LIKE` wildcards with `like_pattern()`, so a search for `%` or `_` matches those characters literally instead of everything. Automated test F27 checks this.

## How the figures were verified

Test F28 in `tests/module3/run.php` recalculates the student's borrowing hours in PHP from the raw `borrowing_items` rows, using the definition above. It compares the result with the dashboard tile, and does the same for the request count, every row of the status table and the category total. F29 checks the empty states for a student with no records, and F30 checks the staff overdue list and its duration. The latest results are in `docs/MODULE3_TEST_RUN.md`.
