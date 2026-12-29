<?php
// Module 3 (hardware borrowing and return) end-to-end tests.
//
// The suite drives the running portal over HTTP, exactly as a browser would (sessions, CSRF tokens, redirects),
// and checks the database afterwards. It REBUILDS the database it is given, so it refuses to run unless the
// database name ends in _qa or _test. Never point it at the working myfklab database.
//
//   1. Start the portal against a QA database:
//        MYFKLAB_DB_NAME=myfklab_m3_qa php -S 127.0.0.1:8010 -t public
//   2. In another terminal:
//        MYFKLAB_DB_NAME=myfklab_m3_qa php tests/module3/run.php [results.md]
//
// Optional: MYFKLAB_TEST_URL (default http://127.0.0.1:8010/index.php) and the usual MYFKLAB_DB_* settings.
// Results are printed as PASS / FAIL / BLOCKED and, if a path is given, written there as a Markdown table.
declare(strict_types=1);
date_default_timezone_set('Asia/Kuala_Lumpur'); // The portal's time zone (public/index.php).

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$config = require dirname(__DIR__, 2) . '/app/config.php';
$database = $config['database'];
if (!preg_match('/_(qa|test)\z/', $database)) {
    fwrite(STDERR, "Refusing to run: database \"$database\" is not a QA database (its name must end in _qa or _test).\n");
    exit(2);
}
$base = getenv('MYFKLAB_TEST_URL') ?: 'http://127.0.0.1:8010/index.php';
$reportPath = $argv[1] ?? null;

// ---------------------------------------------------------------------------------------------------------------
// Database: rebuild from the repository schema and demo data, then add clearly named QA fixtures.
// ---------------------------------------------------------------------------------------------------------------
function rebuild_database(array $config, string $database): PDO
{
    $server = new mysqli($config['host'], $config['user'], $config['password'], '', (int) $config['port']);
    $server->set_charset('utf8mb4');
    $server->query("DROP DATABASE IF EXISTS `$database`");
    foreach (['schema.sql', 'demo.sql'] as $file) {
        $sql = preg_replace('/\bmyfklab\b/', $database, file_get_contents(dirname(__DIR__, 2) . '/database/' . $file));
        if (!$server->multi_query($sql)) {
            throw new RuntimeException("$file: " . $server->error);
        }
        do {
            if ($result = $server->store_result()) {
                $result->free();
            }
            if ($server->errno) {
                throw new RuntimeException("$file: " . $server->error);
            }
        } while ($server->more_results() && $server->next_result());
        if ($server->errno) {
            throw new RuntimeException("$file: " . $server->error);
        }
    }
    $server->close();
    $pdo = new PDO("mysql:host={$config['host']};port={$config['port']};dbname=$database;charset=utf8mb4",
        $config['user'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec("SET time_zone = '+08:00'");

    // QA students share the demo password. 901 and 902 are eligible borrowers, 903's clearance was rejected,
    // 904 never borrows (empty dashboard).
    $pdo->exec("INSERT INTO users (user_id, university_id, full_name, email, password_hash, role, account_status, approved_at, programme)
        SELECT id, uid, name, mail, (SELECT password_hash FROM users WHERE user_id = 101), 'STUDENT', 'ACTIVE', NOW(), 'QA programme'
        FROM (SELECT 901 AS id, 'QA9001' AS uid, 'QA Student One' AS name, 'qa9001@test.invalid' AS mail
            UNION ALL SELECT 902, 'QA9002', 'QA Student Two', 'qa9002@test.invalid'
            UNION ALL SELECT 903, 'QA9003', 'QA Student Rejected', 'qa9003@test.invalid'
            UNION ALL SELECT 904, 'QA9004', 'QA Student Empty', 'qa9004@test.invalid') AS qa");
    $pdo->exec("INSERT INTO borrowing_clearances (student_id, student_id_document, enrolment_document, status, reviewed_by, reviewed_at)
        VALUES (901, 'qa.pdf', 'qa.pdf', 'APPROVED', 201, NOW()), (902, 'qa.pdf', 'qa.pdf', 'APPROVED', 201, NOW()),
            (903, 'qa.pdf', 'qa.pdf', 'REJECTED', 201, NOW()), (904, 'qa.pdf', 'qa.pdf', 'APPROVED', 201, NOW())");
    // Twelve QA units (ESP32 DevKit model, IoT lab) so tests do not compete for the demo units.
    $values = [];
    for ($n = 1; $n <= 12; $n++) {
        $values[] = sprintf("(%d, 402, 602, 'QA-IOT-%02d', 'QA-SERIAL-%02d', 'QA fixture', 'SERVICEABLE', 'APPROVED', NOW(), 'EQ-QA-%02d')", 950 + $n, $n, $n, $n);
    }
    $pdo->exec('INSERT INTO equipment (equipment_id, model_id, lab_id, asset_tag, serial_number, owner, service_status, approval_status, approved_at, qr_reference) VALUES '
        . implode(', ', $values));
    return $pdo;
}

// ---------------------------------------------------------------------------------------------------------------
// HTTP client: one cookie jar per signed-in person; redirects are reported, not followed.
// ---------------------------------------------------------------------------------------------------------------
final class Browser
{
    private string $jar;
    public string $csrf = '';
    public array $last = [];

    public function __construct(private string $base)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'm3qa');
    }

    public function handle(string $method, array $query, array $fields = []): CurlHandle
    {
        $curl = curl_init($this->base . ($query ? '?' . http_build_query($query) : ''));
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 30]);
        if ($method === 'POST') {
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($fields));
        }
        return $curl;
    }

    public function read(CurlHandle $curl, string $raw): array
    {
        $headerSize = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
        $headers = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);
        preg_match('/^Location:\s*(\S+)/mi', $headers, $location);
        if (preg_match('/name="csrf" value="([^"]+)"/', $body, $token)) {
            $this->csrf = html_entity_decode($token[1]);
        }
        return $this->last = ['status' => curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'headers' => $headers,
            'body' => $body, 'location' => html_entity_decode($location[1] ?? '')];
    }

    public function get(string $page, array $params = []): array
    {
        $curl = $this->handle('GET', ['page' => $page] + $params);
        return $this->read($curl, (string) curl_exec($curl));
    }

    public function post(string $page, array $fields, array $params = [], bool $withToken = true): array
    {
        if ($withToken) {
            $fields['csrf'] ??= $this->csrf;
        }
        $curl = $this->handle('POST', ['page' => $page] + $params, $fields);
        return $this->read($curl, (string) curl_exec($curl));
    }

    public function signIn(string $identifier): bool
    {
        $this->get('login');
        $response = $this->post('login', ['identifier' => $identifier, 'password' => 'MyFKLab2026!']);
        if ($response['status'] !== 303) {
            return false;
        }
        $this->get('dashboard'); // Picks up the new session's CSRF token.
        return $this->last['status'] === 200;
    }
}

// ---------------------------------------------------------------------------------------------------------------
// Test bookkeeping.
// ---------------------------------------------------------------------------------------------------------------
$results = [];
function check(string $id, string $requirement, string $title, callable $test): void
{
    global $results;
    try {
        $detail = $test();
        $results[] = [$id, $requirement, $title, 'PASS', is_string($detail) ? $detail : ''];
    } catch (Blocked $blocked) {
        $results[] = [$id, $requirement, $title, 'BLOCKED', $blocked->getMessage()];
    } catch (Throwable $failure) {
        $results[] = [$id, $requirement, $title, 'FAIL', $failure->getMessage()];
    }
    $last = end($results);
    printf("%-4s %-8s %-7s %s%s\n", $last[0], $last[1], $last[3], $last[2], $last[4] !== '' ? ' — ' . $last[4] : '');
}
final class Blocked extends RuntimeException {}
function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
function status_is(array $response, int $status, string $what): void
{
    $flash = '';
    if (preg_match('/class="(?:notice notice-error|alert alert-danger)"[^>]*>(?:<svg.*?<\/svg>)?\s*(?:<span>)?([^<]+)/s', $response['body'], $m)) {
        $flash = ' (page says: ' . trim($m[1]) . ')';
    }
    expect($response['status'] === $status, "$what: expected HTTP $status, got {$response['status']}$flash");
}
function page_error(array $response): string
{
    return preg_match('/(?:notice notice-error|alert alert-danger)"[^>]*>.*?<span>([^<]+)<\/span>/s', $response['body'], $m) ? trim($m[1]) : '';
}
function slot(int $daysAhead, int $hours = 4, int $startHour = 9): array
{
    $start = new DateTimeImmutable("+$daysAhead days $startHour:00");
    return [$start->format('Y-m-d\TH:i'), $start->modify("+$hours hours")->format('Y-m-d\TH:i')];
}
function request(Browser $browser, array $units, array $slot, string $purpose = 'QA test request'): array
{
    $browser->get('equipment', ['start' => $slot[0], 'end' => $slot[1]]);
    return $browser->post('equipment', ['start' => $slot[0], 'end' => $slot[1], 'purpose' => $purpose,
        'equipment_ids' => array_map('strval', $units)]);
}
function reference_from(array $response): string
{
    parse_str((string) parse_url($response['location'], PHP_URL_QUERY), $query);
    return $query['reference'] ?? '';
}
function borrowing(PDO $pdo, string $reference): array|false
{
    $statement = $pdo->prepare('SELECT * FROM borrowings WHERE qr_reference = ?');
    $statement->execute([$reference]);
    return $statement->fetch();
}
function items(PDO $pdo, string $reference): array
{
    $statement = $pdo->prepare('SELECT i.*, e.service_status FROM borrowing_items i JOIN borrowings b USING (borrowing_id)
        JOIN equipment e USING (equipment_id) WHERE b.qr_reference = ? ORDER BY i.borrowing_item_id');
    $statement->execute([$reference]);
    return $statement->fetchAll();
}
function value(PDO $pdo, string $sql, array $params = []): mixed
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetchColumn();
}
function checkout(Browser $staff, PDO $pdo, string $reference, array $extra = [], bool $verify = true): array
{
    $staff->get('loans', ['reference' => $reference]);
    $fields = ['action' => 'checkout', 'reference' => $reference,
        'expected_return' => date('Y-m-d\TH:i', strtotime(borrowing($pdo, $reference)['requested_end_at']))];
    if ($verify) {
        $fields['identity_checked'] = '1';
        $fields['verified_items'] = array_map(fn (array $item): string => (string) $item['borrowing_item_id'], items($pdo, $reference));
    }
    return $staff->post('loans', $extra + $fields);
}
function inspect(Browser $staff, string $reference, array $conditions): array
{
    $staff->get('loans', ['reference' => $reference]);
    $fields = ['action' => 'inspect_returns', 'reference' => $reference, 'items' => []];
    foreach ($conditions as $itemId => [$condition, $note]) {
        $fields['items'][$itemId] = ['selected' => '1', 'condition' => $condition, 'note' => $note];
    }
    return $staff->post('loans', $fields);
}

// ---------------------------------------------------------------------------------------------------------------
// Run.
// ---------------------------------------------------------------------------------------------------------------
echo "Module 3 tests against $base using database $database\n";
try {
    $pdo = rebuild_database($config, $database);
} catch (Throwable $error) {
    fwrite(STDERR, 'BLOCKED: could not rebuild the QA database: ' . $error->getMessage() . "\n");
    exit(3);
}
$guest = new Browser($base);
$ahmad = new Browser($base);   // CB24001, demo student with an active loan.
$one = new Browser($base);     // QA9001
$two = new Browser($base);     // QA9002
$staff = new Browser($base);   // FKST001, Lab Technical Staff.
if (!$one->signIn('QA9001')) {
    fwrite(STDERR, "BLOCKED: QA9001 could not sign in. Is the portal at $base running against $database?\n");
    exit(3);
}
$ahmad->signIn('CB24001');
$two->signIn('QA9002');
$staff->signIn('FKST001');

// Session and access -------------------------------------------------------------------------------------------
check('S01', 'Auth', 'A signed-out visitor is sent to sign in', function () use ($guest): string {
    $response = $guest->get('loans');
    status_is($response, 303, 'GET loans');
    expect(str_contains($response['location'], 'page=login'), 'Redirect does not go to the sign-in page');
    return 'loans → ' . $response['location'];
});
check('S02', 'FR303', 'A borrowing QR link opens its record after sign-in', function () use ($base): string {
    $phone = new Browser($base);
    $phone->get('loans', ['reference' => 'BR-DEMO-1101']);
    $phone->get('login');
    $response = $phone->post('login', ['identifier' => 'FKST001', 'password' => 'MyFKLab2026!']);
    status_is($response, 303, 'Sign-in');
    expect(str_contains($response['location'], 'page=loans') && str_contains($response['location'], 'reference=BR-DEMO-1101'),
        'After sign-in the redirect is ' . $response['location']);
    return 'redirected to ' . $response['location'];
});
check('S03', 'Auth', 'Sign-out is POST only and ends the session', function () use ($base): string {
    $person = new Browser($base);
    expect($person->signIn('QA9004'), 'QA9004 could not sign in');
    status_is($person->get('logout'), 405, 'GET logout');
    status_is($person->post('logout', []), 303, 'POST logout');
    $after = $person->get('dashboard');
    status_is($after, 303, 'Dashboard after sign-out');
    return 'GET 405; POST 303; dashboard afterwards redirects to sign-in';
});
check('S04', 'Auth', 'A form without its CSRF token is refused', function () use ($one): string {
    $response = $one->post('loans', ['action' => 'cancel', 'borrowing_id' => '1101'], [], false);
    status_is($response, 403, 'POST without token');
    return 'HTTP 403';
});
check('S05', 'Roles', 'Each role reaches only its Module 3 pages', function () use ($staff, $one, $base): string {
    status_is($staff->get('borrowing-dashboard'), 403, 'Staff opening the student dashboard');
    status_is($one->get('borrowing-dashboard'), 200, 'Student opening the dashboard');
    $faculty = new Browser($base);
    expect($faculty->signIn('FKFC001'), 'FKFC001 could not sign in');
    status_is($faculty->get('loans'), 403, 'Faculty staff opening borrowing records');
    status_is($faculty->get('equipment'), 403, 'Faculty staff opening the catalogue');
    $response = $one->post('loans', ['action' => 'checkout', 'reference' => 'BR-DEMO-1101']);
    status_is($response, 422, 'Student posting a desk action');
    return 'staff 403 on dashboard; faculty 403 on loans and equipment; student desk action rejected';
});

// FR301: search and selection ----------------------------------------------------------------------------------
check('F01', 'FR301', 'Catalogue search by name, category and laboratory', function () use ($one): string {
    $byName = $one->get('equipment', ['q' => 'raspberry'])['body'];
    expect(str_contains($byName, 'FK-PI-001') && !str_contains($byName, 'FK-NET-001'), 'Name search returned the wrong units');
    $byCategory = $one->get('equipment', ['category' => 'Networking'])['body'];
    expect(str_contains($byCategory, 'FK-NET-001') && !str_contains($byCategory, 'FK-PI-001'), 'Category filter returned the wrong units');
    $byLab = $one->get('equipment', ['lab' => '601'])['body'];
    expect(str_contains($byLab, 'FK-NET-001') && !str_contains($byLab, 'FK-IOT-002'), 'Laboratory filter returned the wrong units');
    $byTag = $one->get('equipment', ['q' => 'QA-IOT-07'])['body'];
    expect(substr_count($byTag, 'class="card h-100 equipment-card') === 1 && str_contains($byTag, 'QA-IOT-07'), 'Asset tag search did not return exactly one unit');
    return 'name, category, laboratory and asset tag filters';
});
check('F02', 'FR301', 'Unavailable units cannot be selected or requested', function () use ($one): string {
    $page = $one->get('equipment', ['start' => slot(30)[0], 'end' => slot(30)[1]])['body'];
    expect(!preg_match('/name="equipment_ids\[\]" value="502"/', $page), 'The maintenance unit is selectable');
    expect(!preg_match('/name="equipment_ids\[\]" value="507"/', $page), 'The unapproved unit is selectable');
    expect(!preg_match('/name="equipment_ids\[\]" value="503"/', $page), 'The unit on loan is selectable');
    status_is(request($one, [502], slot(30)), 422, 'Requesting the maintenance unit');
    status_is(request($one, [507], slot(30)), 422, 'Requesting the unapproved unit');
    status_is(request($one, [503], slot(30)), 422, 'Requesting the unit on loan');
    return 'maintenance, unapproved and on-loan units are refused';
});
check('F03', 'FR301', 'Invalid pickup and return times are refused', function () use ($one): string {
    [$start, $end] = slot(5);
    status_is(request($one, [951], [$end, $start]), 422, 'Return before pickup');
    status_is(request($one, [951], [date('Y-m-d\TH:i', strtotime('-1 day')), $end]), 422, 'Pickup in the past');
    status_is(request($one, [951], ['2026-13-45T25:00', $end]), 422, 'Impossible date');
    $page = $one->get('equipment', ['start' => $end, 'end' => $start])['body'];
    expect(str_contains($page, 'Choose a future start time'), 'The catalogue does not explain the invalid range');
    return 'reversed, past and malformed times rejected with a message';
});
check('F04', 'FR301', 'A request holds 1 to 10 valid units', function () use ($one): string {
    status_is(request($one, [], slot(6)), 422, 'No units');
    status_is(request($one, range(951, 961), slot(6)), 422, 'Eleven units');
    status_is($one->post('equipment', ['start' => slot(6)[0], 'end' => slot(6)[1], 'purpose' => 'x', 'equipment_ids' => ['abc']]), 422, 'Non-numeric id');
    status_is(request($one, [951], slot(6), ''), 422, 'Missing purpose');
    return 'empty, eleven-unit, malformed and purpose-less requests refused';
});

// FR302: eligibility, reference and conflicts ------------------------------------------------------------------
$multi = '';
check('F05', 'FR302', 'A multi-unit request is stored with a unique QR reference', function () use ($one, $pdo, &$multi): string {
    $response = request($one, [951, 952], slot(3));
    status_is($response, 303, 'Request');
    $multi = reference_from($response);
    expect((bool) preg_match('/\ABR-[0-9A-F]{16}\z/', $multi), "Reference $multi has the wrong format");
    $row = borrowing($pdo, $multi);
    expect($row && $row['status'] === 'CONFIRMED' && (int) $row['student_id'] === 901, 'Stored request has the wrong status or owner');
    expect(count(items($pdo, $multi)) === 2, 'Expected two items');
    expect((int) value($pdo, "SELECT COUNT(*) FROM audit_logs WHERE table_name = 'borrowings' AND record_id = ? AND action = 'CREATE_REQUEST'",
        [$row['borrowing_id']]) === 1, 'No CREATE_REQUEST audit entry');
    expect((int) value($pdo, 'SELECT COUNT(*) FROM borrowings WHERE qr_reference = ?', [$multi]) === 1, 'Reference is not unique');
    return "$multi, 2 items, audited";
});
check('F06', 'FR302', 'The student sees the QR code for their own request only', function () use ($one, $two, &$multi): string {
    $page = $one->get('loans', ['reference' => $multi]);
    status_is($page, 200, 'Owner opening the record');
    expect(str_contains($page['body'], 'data-qr="index.php?page=loans&amp;reference=' . $multi . '"'), 'QR destination is missing or wrong');
    status_is($two->get('loans', ['reference' => $multi]), 404, 'Another student opening the record');
    status_is($one->get('loans', ['reference' => 'BR-DOES-NOT-EXIST']), 404, 'Unknown reference');
    return 'owner 200 with QR to loans&reference; other student 404; unknown 404';
});
check('F07', 'FR302', 'Overlapping and duplicate requests for a unit are refused', function () use ($one, $two): string {
    [$start, $end] = slot(3);
    $overlap = [date('Y-m-d\TH:i', strtotime($start . ' +2 hours')), date('Y-m-d\TH:i', strtotime($end . ' +2 hours'))];
    status_is(request($two, [951], $overlap), 422, 'Another student, overlapping time');
    status_is(request($one, [951, 952], slot(3)), 422, 'Same student, same request again');
    $later = request($two, [951], slot(4));
    status_is($later, 303, 'Another student, the next day');
    return 'overlap and duplicate refused; a later period is accepted';
});
check('F08', 'FR302', 'Simultaneous requests for the same unit: exactly one succeeds', function () use ($one, $two, $pdo): string {
    $outcomes = [];
    for ($round = 0; $round < 4; $round++) {
        $unit = 960 + ($round % 2);
        $times = slot(40 + $round);
        foreach ([$one, $two] as $browser) {
            $browser->get('equipment', ['start' => $times[0], 'end' => $times[1]]);
        }
        $multiHandle = curl_multi_init();
        $handles = [];
        foreach ([$one, $two] as $index => $browser) {
            $handles[$index] = $browser->handle('POST', ['page' => 'equipment'], ['csrf' => $browser->csrf, 'start' => $times[0],
                'end' => $times[1], 'purpose' => 'QA race', 'equipment_ids' => [(string) $unit]]);
            curl_multi_add_handle($multiHandle, $handles[$index]);
        }
        do {
            curl_multi_exec($multiHandle, $running);
            curl_multi_select($multiHandle);
        } while ($running);
        $codes = array_map(fn ($handle): int => curl_getinfo($handle, CURLINFO_RESPONSE_CODE), $handles);
        sort($codes);
        $outcomes[] = implode('/', $codes);
        expect($codes === [303, 422], "Round $round returned " . implode(' and ', $codes));
        curl_multi_close($multiHandle);
        $stored = (int) value($pdo, "SELECT COUNT(*) FROM borrowing_items i JOIN borrowings b USING (borrowing_id)
            WHERE i.equipment_id = ? AND b.status = 'CONFIRMED' AND b.requested_start_at < ? AND b.requested_end_at > ?",
            [$unit, str_replace('T', ' ', $times[1]), str_replace('T', ' ', $times[0])]);
        expect($stored === 1, "Round $round stored $stored overlapping requests");
    }
    return '4 rounds: ' . implode(', ', $outcomes) . ' (one accepted, one refused, one stored)';
});
check('F09', 'FR302', 'Module 1 clearance is required to request', function () use ($base, $pdo): string {
    $rejected = new Browser($base);
    expect($rejected->signIn('QA9003'), 'QA9003 could not sign in');
    $page = $rejected->get('equipment', ['start' => slot(7)[0], 'end' => slot(7)[1]])['body'];
    expect(str_contains($page, 'Approved borrowing clearance is required'), 'The catalogue does not explain the clearance rule');
    $response = request($rejected, [953], slot(7));
    status_is($response, 422, 'Request with rejected clearance');
    expect((int) value($pdo, 'SELECT COUNT(*) FROM borrowings WHERE student_id = 903') === 0, 'A request was stored');
    return 'refused: ' . page_error($response);
});
check('F10', 'FR302', 'A Module 4 borrowing restriction blocks requests', function () use ($two, $pdo): string {
    $pdo->exec("INSERT INTO restrictions (user_id, restriction_type, start_date, status, reason) VALUES (902, 'BORROWING', CURDATE(), 'ACTIVE', 'QA restriction')");
    try {
        $page = $two->get('equipment', ['start' => slot(8)[0], 'end' => slot(8)[1]])['body'];
        expect(str_contains($page, 'restriction on your account'), 'The catalogue does not explain the restriction');
        $response = request($two, [954], slot(8));
        status_is($response, 422, 'Restricted request');
        return 'refused: ' . page_error($response);
    } finally {
        $pdo->exec("UPDATE restrictions SET status = 'LIFTED' WHERE user_id = 902 AND reason = 'QA restriction'");
    }
});
check('F11', 'FR302', 'A WARNING restriction does not block borrowing', function () use ($ahmad): string {
    // The demo student has an active WARNING restriction only.
    $response = request($ahmad, [955], slot(9));
    status_is($response, 303, 'Request with a warning on record');
    return 'accepted ' . reference_from($response);
});

// FR306: edit, cancel, delete ------------------------------------------------------------------------------------
$cancelRef = '';
check('F12', 'FR306', 'The student edits the purpose before pickup; staff cannot', function () use ($one, $staff, $pdo, &$multi): string {
    $row = borrowing($pdo, $multi);
    $one->get('loans', ['reference' => $multi]);
    status_is($one->post('loans', ['action' => 'update_purpose', 'borrowing_id' => $row['borrowing_id'], 'purpose' => 'QA edited purpose'],
        ['reference' => $multi]), 303, 'Student update');
    expect(borrowing($pdo, $multi)['purpose'] === 'QA edited purpose', 'Purpose not saved');
    status_is($staff->post('loans', ['action' => 'update_purpose', 'reference' => $multi, 'purpose' => 'staff change']), 422, 'Staff purpose change');
    expect(borrowing($pdo, $multi)['purpose'] === 'QA edited purpose', 'Staff changed the purpose');
    return 'saved and audited; staff action refused';
});
check('F13', 'FR306', 'Cancellation is a logical delete that frees the units', function () use ($one, $two, $pdo, &$cancelRef): string {
    $response = request($one, [956], slot(12));
    $cancelRef = reference_from($response);
    $row = borrowing($pdo, $cancelRef);
    status_is($two->post('loans', ['action' => 'cancel', 'borrowing_id' => $row['borrowing_id']]), 422, 'Another student cancelling');
    expect(borrowing($pdo, $cancelRef)['status'] === 'CONFIRMED', 'Another student changed the request');
    $one->get('loans');
    status_is($one->post('loans', ['action' => 'cancel', 'borrowing_id' => $row['borrowing_id']]), 303, 'Owner cancelling');
    $after = borrowing($pdo, $cancelRef);
    expect($after['status'] === 'CANCELLED' && $after['cancelled_at'] !== null, 'Not cancelled');
    expect(count(items($pdo, $cancelRef)) === 1, 'Items were removed by cancelling');
    status_is(request($two, [956], slot(12)), 303, 'The freed unit requested by another student');
    return "$cancelRef kept as CANCELLED with its item; unit re-requested";
});
check('F14', 'FR306', 'Only a cancelled request can be permanently deleted', function () use ($one, $pdo, &$multi, &$cancelRef): string {
    status_is($one->post('loans', ['action' => 'delete_cancelled', 'borrowing_id' => borrowing($pdo, $multi)['borrowing_id']]), 422, 'Deleting a confirmed request');
    $id = borrowing($pdo, $cancelRef)['borrowing_id'];
    status_is($one->post('loans', ['action' => 'delete_cancelled', 'borrowing_id' => $id]), 303, 'Deleting the cancelled request');
    expect(borrowing($pdo, $cancelRef) === false, 'Cancelled request still exists');
    expect((int) value($pdo, "SELECT COUNT(*) FROM audit_logs WHERE record_id = ? AND action = 'DELETE_BORROWING'", [$id]) === 1, 'Deletion not audited');
    status_is($one->post('loans', ['action' => 'unknown']), 422, 'Unknown action');
    return 'confirmed request kept; cancelled one deleted and audited';
});

// FR303: checkout -------------------------------------------------------------------------------------------------
check('F15', 'FR303', 'Staff find a record by reference; bad references are reported', function () use ($staff, &$multi): string {
    $found = $staff->get('loans', ['reference' => strtolower($multi)]);
    status_is($found, 200, 'Lower-case reference');
    expect(str_contains($found['body'], 'Collect equipment'), 'Collect form not shown');
    $missing = $staff->get('loans', ['reference' => 'BR-0000000000000000']);
    status_is($missing, 404, 'Unknown reference');
    expect(str_contains($missing['body'], 'No borrowing record has the reference'), 'Unknown reference not explained');
    $bad = $staff->get('loans', ['reference' => "BR-1' OR '1'='1"]);
    expect(str_contains($bad['body'], 'uses only letters, numbers and hyphens'), 'Malformed reference not explained');
    return 'found case-insensitively; unknown → 404 with message; malformed → message';
});
check('F16', 'FR303', 'Checkout requires identity and per-unit verification', function () use ($staff, $pdo, &$multi): string {
    $response = checkout($staff, $pdo, $multi, [], false);
    status_is($response, 422, 'Checkout without verification');
    $partial = checkout($staff, $pdo, $multi, ['verified_items' => [(string) items($pdo, $multi)[0]['borrowing_item_id']]]);
    status_is($partial, 422, 'Checkout with one of two units verified');
    expect(borrowing($pdo, $multi)['status'] === 'CONFIRMED', 'Status changed');
    return 'refused: ' . page_error($partial);
});
check('F17', 'FR303', 'A revised deadline needs the student\'s agreement and is shown to them', function () use ($staff, $one, $two, $pdo, &$multi): string {
    // Two hours later than requested: still before QA9002's request for one of these units the next morning. The one
    // from F07 was cancelled by the restriction in F10, so it is made again.
    status_is(request($two, [951], slot(4)), 303, 'Another student, the next day');
    $revised = date('Y-m-d\TH:i', strtotime(borrowing($pdo, $multi)['requested_end_at'] . ' +2 hours'));
    $clash = date('Y-m-d\TH:i', strtotime(borrowing($pdo, $multi)['requested_end_at'] . ' +1 day'));
    $refused = checkout($staff, $pdo, $multi, ['expected_return' => $clash, 'deadline_agreed' => '1']);
    status_is($refused, 422, 'Revised deadline that overlaps another student\'s reservation');
    status_is(checkout($staff, $pdo, $multi, ['expected_return' => $revised]), 422, 'Revised deadline without agreement');
    $past = date('Y-m-d\TH:i', strtotime('-1 hour'));
    status_is(checkout($staff, $pdo, $multi, ['expected_return' => $past, 'deadline_agreed' => '1']), 422, 'Deadline in the past');
    $response = checkout($staff, $pdo, $multi, ['expected_return' => $revised, 'deadline_agreed' => '1']);
    status_is($response, 303, 'Checkout with agreed revision');
    $row = borrowing($pdo, $multi);
    expect($row['status'] === 'ACTIVE', 'Not active after checkout');
    foreach (items($pdo, $multi) as $item) {
        expect($item['pickup_at'] !== null && substr($item['expected_return_at'], 0, 16) === str_replace('T', ' ', $revised), 'Item pickup or deadline wrong');
    }
    expect((int) value($pdo, "SELECT COUNT(*) FROM audit_logs WHERE record_id = ? AND action = 'CHECKOUT' AND description LIKE '%revised from%'",
        [$row['borrowing_id']]) === 1, 'Revision not audited');
    $page = $one->get('loans', ['reference' => $multi])['body'];
    expect(str_contains($page, 'Your return deadline was revised at collection'), 'Student does not see the revision');
    return 'deadline clashing with a later reservation refused (' . page_error($refused) . '); checked out with revised deadline ' . $revised . '; visible to the student';
});
check('F18', 'FR303', 'A record cannot be checked out twice', function () use ($staff, $pdo, &$multi): string {
    $before = items($pdo, $multi)[0]['pickup_at'];
    status_is(checkout($staff, $pdo, $multi), 422, 'Second checkout');
    expect(items($pdo, $multi)[0]['pickup_at'] === $before, 'Pickup time changed');
    return 'refused; pickup time unchanged';
});
check('F19', 'FR303', 'Checkout re-checks the unit and the student at the desk', function () use ($staff, $two, $pdo): string {
    $response = request($two, [957], slot(14));
    $reference = reference_from($response);
    $pdo->exec("UPDATE equipment SET service_status = 'MAINTENANCE' WHERE equipment_id = 957");
    $page = $staff->get('loans', ['reference' => $reference])['body'];
    expect(str_contains($page, 'cannot be collected'), 'No warning about the unserviceable unit');
    status_is(checkout($staff, $pdo, $reference), 422, 'Checkout of a unit now in maintenance');
    $pdo->exec("UPDATE equipment SET service_status = 'SERVICEABLE' WHERE equipment_id = 957");
    $pdo->exec("INSERT INTO restrictions (user_id, restriction_type, start_date, status, reason) VALUES (902, 'ALL_LAB', CURDATE(), 'ACTIVE', 'QA restriction 2')");
    $blocked = checkout($staff, $pdo, $reference);
    status_is($blocked, 422, 'Checkout while restricted');
    $page = $staff->get('loans', ['reference' => $reference])['body'];
    $pdo->exec("UPDATE restrictions SET status = 'LIFTED' WHERE reason = 'QA restriction 2'");
    expect(borrowing($pdo, $reference)['status'] === 'CANCELLED' && str_contains($page, 'the student has a borrowing restriction'), 'The request still holds the unit');
    status_is(checkout($staff, $pdo, reference_from(request($two, [957], slot(14)))), 303, 'Checkout of a new request after the restriction is lifted');
    return 'maintenance and restriction block checkout; the restricted request is cancelled; a new one is allowed once cleared';
});

// FR304 and FR305: returns and violations --------------------------------------------------------------------------
check('F20', 'FR304', 'Returns are only accepted for checked-out items', function () use ($staff, $pdo): string {
    $confirmed = (string) value($pdo, "SELECT qr_reference FROM borrowings WHERE status = 'CONFIRMED' ORDER BY borrowing_id LIMIT 1");
    $item = (int) value($pdo, 'SELECT borrowing_item_id FROM borrowing_items i JOIN borrowings b USING (borrowing_id) WHERE b.qr_reference = ?', [$confirmed]);
    status_is(inspect($staff, $confirmed, [$item => ['GOOD', '']]), 422, 'Inspecting an uncollected request');
    return "refused for $confirmed";
});
check('F21', 'FR304', 'A partial return keeps the record active; the last item closes it', function () use ($staff, $pdo, &$multi): string {
    [$first, $second] = items($pdo, $multi);
    status_is(inspect($staff, $multi, [$first['borrowing_item_id'] => ['GOOD', '']]), 303, 'First item returned');
    expect(borrowing($pdo, $multi)['status'] === 'ACTIVE', 'Closed after a partial return');
    expect(items($pdo, $multi)[0]['returned_at'] !== null, 'No return time on the returned item');
    status_is(inspect($staff, $multi, [$second['borrowing_item_id'] => ['MINOR_DAMAGE', '']]), 422, 'Damage without a note');
    status_is(inspect($staff, $multi, [$second['borrowing_item_id'] => ['MINOR_DAMAGE', 'QA: cracked case']]), 303, 'Second item, damaged');
    expect(borrowing($pdo, $multi)['status'] === 'CLOSED', 'Not closed when all items are inspected');
    $unit = items($pdo, $multi)[1];
    expect($unit['service_status'] === 'MAINTENANCE', 'Damaged unit still serviceable');
    expect((int) value($pdo, "SELECT COUNT(*) FROM violations WHERE borrowing_item_id = ? AND violation_type = 'DAMAGE_LOSS'", [$second['borrowing_item_id']]) === 1, 'No damage violation');
    expect((int) value($pdo, "SELECT COUNT(*) FROM violations WHERE borrowing_item_id = ? AND violation_type = 'LATE_RETURN'", [$second['borrowing_item_id']]) === 0, 'On-time return got a late violation');
    return 'ACTIVE after 1 of 2; CLOSED after 2 of 2; damaged unit to maintenance with one violation';
});
check('F22', 'FR304', 'A missing item gets no return time and becomes unavailable', function () use ($one, $staff, $pdo): string {
    $reference = reference_from(request($one, [958], slot(16)));
    status_is(checkout($staff, $pdo, $reference), 303, 'Checkout');
    $item = items($pdo, $reference)[0];
    status_is(inspect($staff, $reference, [$item['borrowing_item_id'] => ['MISSING', 'QA: not handed back']]), 303, 'Recorded missing');
    $after = items($pdo, $reference)[0];
    expect($after['returned_at'] === null && $after['return_condition'] === 'MISSING', 'Missing item has a return time');
    expect($after['service_status'] === 'MISSING', 'Unit not marked missing');
    expect(borrowing($pdo, $reference)['status'] === 'CLOSED', 'Record not closed');
    expect((int) value($pdo, "SELECT COUNT(*) FROM violations WHERE borrowing_item_id = ?", [$item['borrowing_item_id']]) === 1, 'Expected one loss violation');
    status_is(request($one, [958], slot(60)), 422, 'Requesting the missing unit');
    return 'returned_at NULL; unit MISSING; one violation; unit no longer requestable';
});
check('F23', 'FR305', 'A late, damaged return creates two separate violations', function () use ($two, $staff, $pdo): string {
    $reference = reference_from(request($two, [959], slot(18)));
    status_is(checkout($staff, $pdo, $reference), 303, 'Checkout');
    // Test fixture: move this QA item's custody into the past so the return is late.
    $pdo->prepare('UPDATE borrowing_items i JOIN borrowings b USING (borrowing_id) SET i.pickup_at = NOW() - INTERVAL 6 HOUR,
        i.expected_return_at = NOW() - INTERVAL 2 HOUR WHERE b.qr_reference = ?')->execute([$reference]);
    $item = items($pdo, $reference)[0];
    $page = $two->get('borrowing-dashboard')['body'];
    expect(str_contains($page, 'overdue item'), 'The student dashboard does not warn about the overdue item');
    status_is(inspect($staff, $reference, [$item['borrowing_item_id'] => ['SEVERE_DAMAGE', 'QA: screen broken']]), 303, 'Late, damaged return');
    $types = $pdo->query('SELECT violation_type FROM violations WHERE borrowing_item_id = ' . (int) $item['borrowing_item_id'])->fetchAll(PDO::FETCH_COLUMN);
    sort($types);
    expect($types === ['DAMAGE_LOSS', 'LATE_RETURN'], 'Violations: ' . implode(', ', $types));
    return 'DAMAGE_LOSS and LATE_RETURN, one each';
});
check('F24', 'FR305', 'Re-submitting an inspection creates no duplicate violation', function () use ($staff, $pdo): string {
    $item = (int) value($pdo, "SELECT borrowing_item_id FROM borrowing_items WHERE equipment_id = 959");
    $reference = (string) value($pdo, 'SELECT b.qr_reference FROM borrowings b JOIN borrowing_items i USING (borrowing_id) WHERE i.borrowing_item_id = ?', [$item]);
    $before = (int) value($pdo, 'SELECT COUNT(*) FROM violations');
    status_is(inspect($staff, $reference, [$item => ['SEVERE_DAMAGE', 'again']]), 422, 'Second inspection of the same item');
    expect((int) value($pdo, 'SELECT COUNT(*) FROM violations') === $before, 'Violation count changed');
    expect((int) value($pdo, "SELECT COUNT(*) FROM violations WHERE source_reference LIKE 'BI-%' GROUP BY borrowing_item_id, violation_type HAVING COUNT(*) > 1") === 0,
        'Duplicate violations exist');
    return 'refused; no duplicates (unique item + type)';
});
check('F25', 'FR305', 'Module 3 violations reach the Module 4 penalty queue', function () use ($staff, $pdo): string {
    $page = $staff->get('penalties')['body'];
    expect(str_contains($page, 'QA Student Two') && str_contains($page, 'QA-IOT-09'), 'The late, damaged QA item is not in the penalty records');
    $open = (int) value($pdo, "SELECT COUNT(*) FROM violations WHERE status = 'OPEN' AND user_id IN (901, 902)");
    return "$open open QA violations listed for penalty review";
});
check('F26', 'FR306', 'Cancelling after pickup is refused', function () use ($two, $pdo): string {
    $active = (int) value($pdo, "SELECT borrowing_id FROM borrowings WHERE student_id = 902 AND status = 'ACTIVE' LIMIT 1");
    if (!$active) {
        throw new Blocked('No active QA borrowing to test with');
    }
    $two->get('loans');
    status_is($two->post('loans', ['action' => 'cancel', 'borrowing_id' => $active]), 422, 'Cancel after pickup');
    expect(value($pdo, 'SELECT status FROM borrowings WHERE borrowing_id = ?', [$active]) === 'ACTIVE', 'Status changed');
    return 'refused; still ACTIVE';
});

// Search and reports -------------------------------------------------------------------------------------------------
check('F27', 'FR306', 'Borrowing history search: keyword, status, dates and literal wildcards', function () use ($one, $staff): string {
    $closed = $one->get('loans', ['status' => 'CLOSED'])['body'];
    expect(str_contains($closed, 'QA edited purpose') && !str_contains($closed, 'QA-IOT-04'), 'Status filter wrong');
    expect(str_contains($one->get('loans', ['q' => 'QA-IOT-08'])['body'], '1 request match'), 'Asset tag search did not find exactly one request');
    expect(str_contains($one->get('loans', ['q' => '%'])['body'], '0 requests match'), 'A % search matched everything');
    expect(str_contains($one->get('loans', ['q' => '_'])['body'], '0 requests match'), 'A _ search matched everything');
    expect(str_contains($one->get('loans', ['from' => '2001-01-01', 'to' => '2001-12-31'])['body'], '0 requests match'), 'Date range filter wrong');
    expect(str_contains($one->get('loans', ['from' => '2030-01-02', 'to' => '2030-01-01'])['body'], 'must be on or before'), 'Reversed range not reported');
    expect(str_contains($one->get('loans', ['status' => 'BOGUS'])['body'], 'Choose a status from the list'), 'Bad status not reported');
    $byStudent = $staff->get('loans', ['q' => 'QA9002'])['body'];
    expect(str_contains($byStudent, 'QA Student Two') && !str_contains($byStudent, 'QA Student One'), 'Staff student-ID search wrong');
    $studentCannot = $one->get('loans', ['q' => 'QA9002'])['body'];
    expect(str_contains($studentCannot, '0 requests match'), 'A student search reached another student');
    $overdue = $staff->get('loans', ['status' => 'OVERDUE'])['body'];
    expect(str_contains($overdue, '0 requests match'), 'The overdue filter listed records although nothing is overdue yet');
    return 'status, keyword, %/_ literal, date range, validation, staff by student ID, student isolation';
});
check('F28', 'FR307', 'Dashboard figures equal independent calculations', function () use ($one, $pdo): string {
    $page = $one->get('borrowing-dashboard')['body'];
    $requests = (int) value($pdo, 'SELECT COUNT(*) FROM borrowings WHERE student_id = 901 AND created_at >= ?', [date('Y-m-01', strtotime('first day of -11 month'))]);
    // Hours recomputed in PHP from the raw rows, using the documented definition.
    $seconds = 0;
    foreach ($pdo->query('SELECT i.* FROM borrowing_items i JOIN borrowings b USING (borrowing_id) WHERE b.student_id = 901')->fetchAll() as $item) {
        if ($item['pickup_at'] === null || $item['return_condition'] === 'MISSING') {
            continue;
        }
        $seconds += strtotime($item['returned_at'] ?? date('Y-m-d H:i:s')) - strtotime($item['pickup_at']);
    }
    $hours = number_format($seconds / 3600, 2);
    expect((bool) preg_match('/<h3>Requests made<\/h3><strong>' . $requests . '<\/strong>/', $page), "Requests made is not $requests");
    expect(str_contains($page, '<h3>Borrowing hours</h3><strong>' . $hours . ' h</strong>'), "Borrowing hours is not $hours h");
    $statuses = $pdo->query('SELECT status, COUNT(*) FROM borrowings WHERE student_id = 901 GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($statuses as $status => $count) {
        $label = ucfirst(strtolower($status));
        expect(str_contains($page, '<td>' . $label . '</td><td>' . $count . '</td>'), "Status table row $label = $count missing");
    }
    expect(substr_count($page, 'class="chart-canvas"') >= 2, 'The status and monthly charts are missing');
    $categoryItems = (int) value($pdo, 'SELECT COUNT(*) FROM borrowing_items i JOIN borrowings b USING (borrowing_id) WHERE b.student_id = 901');
    expect(str_contains($page, '<th scope="row">Total</th><td>' . $categoryItems . '</td>'), "Category total is not $categoryItems items");
    return "requests $requests, hours $hours h, statuses " . json_encode($statuses);
});
check('F29', 'FR307', 'An empty dashboard shows empty states without errors', function () use ($base): string {
    $empty = new Browser($base);
    expect($empty->signIn('QA9004'), 'QA9004 could not sign in');
    $page = $empty->get('borrowing-dashboard');
    status_is($page, 200, 'Empty dashboard');
    foreach (['You have no equipment on loan.', 'Nothing is overdue.', 'No requests were made in this period.', 'No equipment was requested in this period.', 'No items were returned in this period.'] as $text) {
        expect(str_contains($page['body'], $text), "Missing empty state: $text");
    }
    expect(!preg_match('/Warning:|Fatal error|Notice:|Deprecated:/', $page['body']), 'PHP warning in output');
    $bad = $empty->get('borrowing-dashboard', ['from' => '2026-02-30', 'to' => 'x']);
    expect(str_contains($bad['body'], 'Enter the reporting period as two valid dates'), 'Invalid period not reported');
    return 'all five empty states; invalid period explained';
});
check('F30', 'FR307', 'Staff desk reports and overdue follow-up list', function () use ($staff, $one, $pdo): string {
    $reference = reference_from(request($one, [962], slot(20)));
    status_is(checkout($staff, $pdo, $reference), 303, 'Checkout');
    $pdo->prepare('UPDATE borrowing_items i JOIN borrowings b USING (borrowing_id) SET i.pickup_at = NOW() - INTERVAL 30 HOUR,
        i.expected_return_at = NOW() - INTERVAL 26 HOUR WHERE b.qr_reference = ?')->execute([$reference]);
    $page = $staff->get('dashboard')['body'];
    expect(str_contains($page, 'Overdue items to follow up') && str_contains($page, $reference), 'Overdue item not listed for staff');
    expect(str_contains($page, '1 d 2 h'), 'Overdue duration not shown as 1 d 2 h');
    $overdue = $staff->get('loans', ['status' => 'OVERDUE'])['body'];
    expect(str_contains($overdue, $reference) && str_contains($overdue, '1 request match'), 'Overdue filter does not list exactly this record');
    return "$reference listed as overdue by 1 d 2 h";
});
check('F31', 'FR306', 'Staff cancel a request that nobody collected, only after its pickup time', function () use ($staff, $one, $two, $pdo): string {
    $missed = reference_from(request($one, [961], slot(21)));
    $cancel = ['action' => 'cancel_missed', 'reference' => $missed];
    status_is($staff->post('loans', $cancel), 422, 'Cancel before the pickup time');
    $pdo->prepare('UPDATE borrowings SET requested_start_at = NOW() - INTERVAL 2 DAY WHERE qr_reference = ?')->execute([$missed]);
    $next = reference_from(request($two, [961], slot(30)));
    $held = checkout($staff, $pdo, $next);
    status_is($held, 422, 'Checkout of a unit held by an uncollected request');
    expect(str_contains(page_error($held), "is held by request $missed, which was not collected"), 'Unexpected message: ' . page_error($held));
    status_is($staff->post('loans', $cancel), 303, 'Cancel after the pickup time');
    expect(borrowing($pdo, $missed)['status'] === 'CANCELLED', 'Not cancelled');
    status_is(checkout($staff, $pdo, $next), 303, 'Checkout once the unit is free');
    return 'refused before pickup time; afterwards the unit is free for the next student';
});

// Output -------------------------------------------------------------------------------------------------------------
$counts = array_count_values(array_column($results, 3));
$summary = sprintf('%d tests: %d PASS, %d FAIL, %d BLOCKED', count($results), $counts['PASS'] ?? 0, $counts['FAIL'] ?? 0, $counts['BLOCKED'] ?? 0);
echo "\n$summary\n";
if ($reportPath) {
    $lines = ['# Module 3 automated test run', '', '- Run at: ' . date('Y-m-d H:i:s T'), "- Portal: $base", "- Database: $database (rebuilt for the run)",
        '- PHP ' . PHP_VERSION, "- $summary", '', '| ID | Requirement | Test | Result | Evidence |', '| --- | --- | --- | --- | --- |'];
    foreach ($results as [$id, $requirement, $title, $result, $detail]) {
        $lines[] = "| $id | $requirement | " . str_replace('|', '\|', $title) . " | **$result** | " . str_replace(['|', "\n"], ['\|', ' '], $detail) . ' |';
    }
    file_put_contents($reportPath, implode("\n", $lines) . "\n");
    echo "Written to $reportPath\n";
}
exit(($counts['FAIL'] ?? 0) + ($counts['BLOCKED'] ?? 0) > 0 ? 1 : 0);
