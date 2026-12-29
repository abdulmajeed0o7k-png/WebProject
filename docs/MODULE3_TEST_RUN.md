# Module 3 automated test run

- Run at: 2026-12-29 19:57:36 +08
- Portal: http://127.0.0.1:8010/index.php
- Database: myfklab_m3_qa (rebuilt for the run)
- PHP 8.2.12
- 35 tests: 35 PASS, 0 FAIL, 0 BLOCKED

| ID | Requirement | Test | Result | Evidence |
| --- | --- | --- | --- | --- |
| S01 | Auth | A signed-out visitor is sent to sign in | **PASS** | loans → index.php?page=login |
| S02 | FR303 | A borrowing QR link opens its record after sign-in | **PASS** | redirected to index.php?page=loans&reference=BR-DEMO-1101 |
| S03 | Auth | Sign-out is POST only and ends the session | **PASS** | GET 405; POST 303; dashboard afterwards redirects to sign-in |
| S04 | Auth | A form without its CSRF token is refused | **PASS** | HTTP 403 |
| S05 | Roles | Each role reaches only its Module 3 pages | **PASS** | staff 403 on dashboard; faculty 403 on loans and equipment; student desk action rejected |
| F01 | FR301 | Catalogue search by name, category and laboratory | **PASS** | name, category, laboratory and asset tag filters |
| F02 | FR301 | Unavailable units cannot be selected or requested | **PASS** | maintenance, unapproved and on-loan units are refused |
| F03 | FR301 | Invalid pickup and return times are refused | **PASS** | reversed, past and malformed times rejected with a message |
| F04 | FR301 | A request holds 1 to 10 valid units | **PASS** | empty, eleven-unit, malformed and purpose-less requests refused |
| F05 | FR302 | A multi-unit request is stored with a unique QR reference | **PASS** | BR-EFF43322B31CE277, 2 items, audited |
| F06 | FR302 | The student sees the QR code for their own request only | **PASS** | owner 200 with QR to loans&reference; other student 404; unknown 404 |
| F07 | FR302 | Overlapping and duplicate requests for a unit are refused | **PASS** | overlap and duplicate refused; a later period is accepted |
| F08 | FR302 | Simultaneous requests for the same unit: exactly one succeeds | **PASS** | 4 rounds: 303/422, 303/422, 303/422, 303/422 (one accepted, one refused, one stored) |
| F09 | FR302 | Module 1 clearance is required to request | **PASS** | refused: Approved borrowing clearance is required. |
| F10 | FR302 | A Module 4 borrowing restriction blocks requests | **PASS** | refused: A laboratory restriction prevents this borrowing request. |
| F11 | FR302 | A WARNING restriction does not block borrowing | **PASS** | accepted BR-E1096F786E134B69 |
| F12 | FR306 | The student edits the purpose before pickup; staff cannot | **PASS** | saved and audited; staff action refused |
| F13 | FR306 | Cancellation is a logical delete that frees the units | **PASS** | BR-55431F4C01A4EBD5 kept as CANCELLED with its item; unit re-requested |
| F14 | FR306 | Only a cancelled request can be permanently deleted | **PASS** | confirmed request kept; cancelled one deleted and audited |
| F15 | FR303 | Staff find a record by reference; bad references are reported | **PASS** | found case-insensitively; unknown → 404 with message; malformed → message |
| F16 | FR303 | Checkout requires identity and per-unit verification | **PASS** | refused: Verify every unit against its asset tag before checkout. QA-IOT-02 is not verified. |
| F17 | FR303 | A revised deadline needs the student's agreement and is shown to them | **PASS** | deadline clashing with a later reservation refused (QA-IOT-01 is reserved by another request from 02 Jan 2027, 9:00 AM. Choose an expected return time before then.); checked out with revised deadline 2027-01-01T15:00; visible to the student |
| F18 | FR303 | A record cannot be checked out twice | **PASS** | refused; pickup time unchanged |
| F19 | FR303 | Checkout re-checks the unit and the student at the desk | **PASS** | maintenance and restriction block checkout; allowed once cleared |
| F20 | FR304 | Returns are only accepted for checked-out items | **PASS** | refused for BR-9123B5E797E35DBA |
| F21 | FR304 | A partial return keeps the record active; the last item closes it | **PASS** | ACTIVE after 1 of 2; CLOSED after 2 of 2; damaged unit to maintenance with one violation |
| F22 | FR304 | A missing item gets no return time and becomes unavailable | **PASS** | returned_at NULL; unit MISSING; one violation; unit no longer requestable |
| F23 | FR305 | A late, damaged return creates two separate violations | **PASS** | DAMAGE_LOSS and LATE_RETURN, one each |
| F24 | FR305 | Re-submitting an inspection creates no duplicate violation | **PASS** | refused; no duplicates (unique item + type) |
| F25 | FR305 | Module 3 violations reach the Module 4 penalty queue | **PASS** | 4 open QA violations listed for penalty review |
| F26 | FR306 | Cancelling after pickup is refused | **PASS** | refused; still ACTIVE |
| F27 | FR306 | Borrowing history search: keyword, status, dates and literal wildcards | **PASS** | status, keyword, %/_ literal, date range, validation, staff by student ID, student isolation |
| F28 | FR307 | Dashboard figures equal independent calculations | **PASS** | requests 6, hours 0.00 h, statuses {"CONFIRMED":4,"CLOSED":2} |
| F29 | FR307 | An empty dashboard shows empty states without errors | **PASS** | all five empty states; invalid period explained |
| F30 | FR307 | Staff desk reports and overdue follow-up list | **PASS** | BR-F145BE2C449B0A0B listed as overdue by 1 d 2 h |
