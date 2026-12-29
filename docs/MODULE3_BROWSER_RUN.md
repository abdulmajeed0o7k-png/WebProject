# Module 3 browser checks

- Run at: Tue Dec 29 2026 19:58:06 GMT+0800 (Singapore Standard Time)
- Portal: http://127.0.0.1:8010/index.php
- Browser: Edg/159.0.4402.78 (headless)
- 17 checks: 17 PASS, 0 FAIL

| ID | Check | Result | Evidence |
| --- | --- | --- | --- |
| B01 | Return before pickup is flagged in the browser | **PASS** | The return time must be after the pickup time. |
| B02 | Choosing dates refreshes availability in place and keeps selections | **PASS** | 2 units selected Review request |
| B03 | Review modal lists the request before it is sent; double clicks send one request | **PASS** | 2 units for 19 Mar 2027, 10:00 AM to 19 Mar 2027, 1:00 PM:ESP32 DevKitQA-IOT-03E… → BR-332CF046DEA23EF0 |
| B04 | The QR code decodes to the record address; it can be downloaded | **PASS** | decoded http://127.0.0.1:8010/index.php?page=loans&reference=BR-332CF046DEA23EF0; downloaded BR-332CF046DEA23EF0.png |
| B05 | Cancel asks for confirmation in a modal | **PASS** | "Cancel borrowing request"; Keep request leaves it unchanged |
| B06 | Checkout stays disabled until the student and every unit are verified | **PASS** | 2 of 2 units verified; before ticking: "To record the checkout, tick the student card and 2 more units in step 1." |
| B07 | Changing the deadline requires the agreement checkbox | **PASS** | hidden while unchanged; shown and required when changed |
| B16 | Saving a pickup correction keeps the checkout ticks and revised deadline | **PASS** | Requested pickup time corrected. Ticks, deadline 2027-03-19T14:00 and agreement kept; checkout ready |
| B08 | Checkout confirms in a modal and records the pickup | **PASS** | Equipment checkout recorded. |
| B09 | Inspection form: selection enables fields and damage needs a note | **PASS** | Save inspection for 2 items; note required for damage; hint "Unit goes to maintenance; a damage violation is sent for penalty review."; missing asks where it was last seen |
| B10 | Partial return through the browser | **PASS** | One item inspected. 1 item(s) are still on loan. History: Request submitted → Pickup time corrected by staff → Equipment checked out → Return inspected |
| B11 | Dashboard charts draw and show tooltips on hover and focus | **PASS** | 3 SVG charts; bar tooltip "Confirmed4 requests"; line tooltip "Nov 20260 requests" |
| B12 | Live deadline countdown text | **PASS** | Overdue by 1 d 2 h; Due in 79 d 17 h |
| B13 | Period filter submits on change | **PASS** | page=borrowing-dashboard&from=2026-06-01&to=2026-12-29 |
| B17 | The same three borrowing tabs on every student page show where the student is | **PASS** | current tab on each page: Borrow equipment → My requests → Borrowing dashboard; My requests tab opens the list |
| B14 | Mobile width: Module 3 pages fit without sideways scrolling | **PASS** | QA9001:equipment=0px, QA9001:loans=0px, QA9001:loans=0px, QA9001:borrowing-dashboard=0px, QA9001:dashboard=0px, FKST001:loans=0px, FKST001:loans=0px, FKST001:dashboard=0px |
| B15 | No script errors or security-policy violations on any visited page | **PASS** | none |
