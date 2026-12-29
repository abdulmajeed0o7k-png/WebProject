<?php
// Module 4 (penalty management) end-to-end tests.
//
// The suite drives the running portal over HTTP as a browser would (sessions, CSRF tokens, redirects) and checks
// the database afterwards. It REBUILDS the database it is given, so it refuses to run unless the database name
// ends in _qa or _test. Never point it at the working myfklab database.
//
//   1. Start the portal against a QA database:
//        MYFKLAB_DB_NAME=myfklab_m4_qa php -S 127.0.0.1:8011 -t public
//   2. In another terminal:
//        MYFKLAB_DB_NAME=myfklab_m4_qa php tests/module4/run.php [results.md]
//
// Optional: MYFKLAB_TEST_URL (default http://127.0.0.1:8011/index.php) and the usual MYFKLAB_DB_* settings.
declare(strict_types=1);
date_default_timezone_set('Asia/Kuala_Lumpur');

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
$base = getenv('MYFKLAB_TEST_URL') ?: 'http://127.0.0.1:8011/index.php';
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

    // QA students share the demo password. 941 is the threshold student, 942 the integration student,
    // 943 the CRUD student, 944 the payment student, 945 is deactivated and 946 the accounting student.
    $pdo->exec("INSERT INTO users (user_id, university_id, full_name, email, password_hash, role, account_status, approved_at, programme)
        SELECT id, uid, name, mail, (SELECT password_hash FROM users WHERE user_id = 101), 'STUDENT', state, NOW(), 'QA programme'
        FROM (SELECT 941 AS id, 'QA4001' AS uid, 'QA Threshold Student' AS name, 'qa4001@test.invalid' AS mail, 'ACTIVE' AS state
            UNION ALL SELECT 942, 'QA4002', 'QA Integration Student', 'qa4002@test.invalid', 'ACTIVE'
            UNION ALL SELECT 943, 'QA4003', 'QA Incident Student', 'qa4003@test.invalid', 'ACTIVE'
            UNION ALL SELECT 944, 'QA4004', 'QA Payment Student 50%_', 'qa4004@test.invalid', 'ACTIVE'
            UNION ALL SELECT 945, 'QA4005', 'QA Deactivated Student', 'qa4005@test.invalid', 'DEACTIVATED'
            UNION ALL SELECT 946, 'QA4006', 'QA Accounting Student', 'qa4006@test.invalid', 'ACTIVE') AS qa");
    $pdo->exec("INSERT INTO borrowing_clearances (student_id, student_id_document, enrolment_document, status, reviewed_by, reviewed_at)
        VALUES (941, 'qa.pdf', 'qa.pdf', 'APPROVED', 201, NOW()), (942, 'qa.pdf', 'qa.pdf', 'APPROVED', 201, NOW())");
    $values = [];
    for ($n = 1; $n <= 6; $n++) {
        $values[] = sprintf("(%d, 402, 602, 'QA4-IOT-%02d', 'QA4-SERIAL-%02d', 'QA fixture', 'SERVICEABLE', 'APPROVED', NOW(), 'EQ-QA4-%02d')", 970 + $n, $n, $n, $n);
    }
    $values[] = "(977, 401, 604, 'QA4-VR-01', 'QA4-SERIAL-VR', 'QA fixture', 'SERVICEABLE', 'APPROVED', NOW(), 'EQ-QA4-VR')";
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
        $this->jar = tempnam(sys_get_temp_dir(), 'm4qa');
    }

    public function request(string $method, array $query, array $fields = []): array
    {
        $curl = curl_init($this->base . ($query ? '?' . http_build_query($query) : ''));
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEJAR => $this->jar, CURLOPT_COOKIEFILE => $this->jar, CURLOPT_TIMEOUT => 60]);
        if ($method === 'POST') {
            curl_setopt($curl, CURLOPT_POST, true);
            curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($fields));
        }
        $raw = (string) curl_exec($curl);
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
        return $this->request('GET', ['page' => $page] + $params);
    }

    public function post(string $page, array $fields, array $params = [], bool $withToken = true): array
    {
        if ($withToken) {
            $fields['csrf'] ??= $this->csrf;
        }
        return $this->request('POST', ['page' => $page] + $params, $fields);
    }

    public function signIn(string $identifier): array
    {
        $this->get('login');
        $response = $this->post('login', ['identifier' => $identifier, 'password' => 'MyFKLab2026!']);
        $this->get('dashboard');
        return $response;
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
    } catch (Throwable $failure) {
        $results[] = [$id, $requirement, $title, 'FAIL', $failure->getMessage() . ' (line ' . $failure->getLine() . ')'];
    }
    $last = end($results);
    printf("%-4s %-8s %-5s %s%s\n", $last[0], $last[1], $last[3], $last[2], $last[4] !== '' ? ' — ' . $last[4] : '');
}
function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
function page_error(array $response): string
{
    return preg_match('/(?:notice notice-error|alert alert-danger)"[^>]*>.*?<span>([^<]+)<\/span>/s', $response['body'], $m) ? trim(html_entity_decode($m[1])) : '';
}
function status_is(array $response, int $status, string $what): void
{
    $said = page_error($response);
    expect($response['status'] === $status, "$what: expected HTTP $status, got {$response['status']}" . ($said ? " (page says: $said)" : ''));
}
function value(PDO $pdo, string $sql, array $params = []): mixed
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetchColumn();
}
function row(PDO $pdo, string $sql, array $params = []): array|false
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetch();
}
function rows(PDO $pdo, string $sql, array $params = []): array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    return $statement->fetchAll();
}
// An OPEN incident inserted directly, standing in for one that Module 3 or a staff member recorded.
function fixture_incident(PDO $pdo, int $student, string $type, string $note): int
{
    $pdo->prepare("INSERT INTO violations (user_id, violation_type, occurred_at, description, source_reference) VALUES (?,?,NOW() - INTERVAL 1 HOUR,?,?)")
        ->execute([$student, $type, $note, 'QA4-' . bin2hex(random_bytes(6))]);
    return (int) $pdo->lastInsertId();
}
function issue(Browser $staff, int $violation, string $fine = '25.00', ?string $due = null): array
{
    $staff->get('penalties', ['view' => 'review']);
    return $staff->post('penalties', ['action' => 'issue_penalty', 'id' => (string) $violation, 'fine_amount' => $fine,
        'due_date' => $due ?? date('Y-m-d', strtotime('+14 days'))], ['view' => 'review']);
}
function penalty_for(PDO $pdo, int $violation): array|false
{
    return row($pdo, "SELECT * FROM penalties WHERE violation_id = ? ORDER BY penalty_id DESC LIMIT 1", [$violation]);
}
// Effective restriction types for a student, most severe last, as the enforcement code reads them.
function active_types(PDO $pdo, int $student): array
{
    $types = array_column(rows($pdo, "SELECT restriction_type FROM restrictions WHERE user_id = ? AND status = 'ACTIVE'
        AND start_date <= CURDATE() AND (end_date IS NULL OR end_date >= CURDATE()) ORDER BY restriction_type", [$student]), 'restriction_type');
    sort($types);
    return $types;
}
function future_slot(int $days, int $hour = 9, int $hours = 2): array
{
    $start = new DateTimeImmutable("+$days days $hour:00");
    return [$start->format('Y-m-d\TH:i'), $start->modify("+$hours hours")->format('Y-m-d\TH:i')];
}
function try_borrow(Browser $student, int $unit, array $slot): array
{
    $student->get('equipment', ['start' => $slot[0], 'end' => $slot[1]]);
    return $student->post('equipment', ['start' => $slot[0], 'end' => $slot[1], 'purpose' => 'QA Module 4 restriction test',
        'equipment_ids' => [(string) $unit]]);
}
function try_book(Browser $student, int $space, array $slot): array
{
    $student->get('spaces');
    return $student->post('spaces', ['space_id' => (string) $space, 'start' => $slot[0], 'end' => $slot[1], 'purpose' => 'QA Module 4 restriction test']);
}
function stat_value(string $body, string $label): string
{
    return preg_match('/<h[23](?: class="[^"]*")?>' . preg_quote($label, '/') . '<\/h[23]><strong>([^<]*)<\/strong>/', $body, $m) ? html_entity_decode($m[1]) : '';
}
function money_text(float|string $amount): string
{
    return 'RM ' . number_format((float) $amount, 2);
}

// ---------------------------------------------------------------------------------------------------------------
// Run.
// ---------------------------------------------------------------------------------------------------------------
echo "Module 4 tests against $base using database $database\n";
try {
    $pdo = rebuild_database($config, $database);
} catch (Throwable $error) {
    fwrite(STDERR, 'BLOCKED: could not rebuild the QA database: ' . $error->getMessage() . "\n");
    exit(3);
}
$staff = new Browser($base);     // FKST001, Lab Technical Staff
$admin = new Browser($base);     // FKADM001, System Administrator
$labAdmin = new Browser($base);  // FKLAB001, Lab Administrator (reports only)
$threshold = new Browser($base); // QA4001
$integration = new Browser($base); // QA4002
$ahmad = new Browser($base);     // CB24001, demo student
foreach ([[$staff, 'FKST001'], [$admin, 'FKADM001'], [$labAdmin, 'FKLAB001'], [$threshold, 'QA4001'], [$integration, 'QA4002'], [$ahmad, 'CB24001']] as [$browser, $id]) {
    if ($browser->signIn($id)['status'] !== 303) {
        fwrite(STDERR, "BLOCKED: $id could not sign in. Is the portal at $base running against $database?\n");
        exit(3);
    }
}

// Access ---------------------------------------------------------------------------------------------------------
check('A01', 'NFR', 'A penalty QR link opens its receipt after sign-in', function () use ($base): string {
    $visitor = new Browser($base);
    $first = $visitor->get('penalty-pdf', ['reference' => 'PEN-DEMO-1401']);
    expect($first['status'] === 302 || $first['status'] === 303, 'A signed-out visitor was not redirected');
    expect(str_contains($first['location'], 'page=login'), 'Not sent to sign in: ' . $first['location']);
    $login = $visitor->signIn('CB24001');
    expect(str_contains($login['location'], 'page=penalty-pdf') && str_contains($login['location'], 'PEN-DEMO-1401'),
        'Sign-in did not return to the scanned receipt: ' . $login['location']);
    return 'redirected to ' . $login['location'];
});
check('A02', 'Roles', 'Only penalty staff can change penalty records', function () use ($base, $ahmad, $labAdmin, $pdo): string {
    $before = (int) value($pdo, 'SELECT COUNT(*) FROM violations');
    $fields = ['action' => 'create_incident', 'user_id' => '943', 'occurred_at' => date('Y-m-d\TH:i', strtotime('-1 hour')), 'description' => 'QA unauthorised'];
    $ahmad->get('penalties');
    $student = $ahmad->post('penalties', $fields);
    $labAdmin->get('penalties');
    $lab = $labAdmin->post('penalties', $fields);
    $faculty = new Browser($base);
    $faculty->signIn('FKFC001');
    $facultyView = $faculty->get('penalties');
    expect($student['status'] === 403 && $lab['status'] === 403, "Student {$student['status']}, lab administrator {$lab['status']}");
    expect($facultyView['status'] === 403, "Faculty staff opened penalties: {$facultyView['status']}");
    expect((int) value($pdo, 'SELECT COUNT(*) FROM violations') === $before, 'An unauthorised incident was stored');
    $labPage = $labAdmin->get('penalties')['body'];
    expect(str_contains($labPage, 'Penalty collection statistics') && !str_contains($labPage, 'Record payment'), 'The lab administrator does not see a reports-only page');
    return 'student 403, lab administrator 403 (reports only), faculty 403';
});
check('A03', 'NFR', 'A penalty form without its CSRF token is refused', function () use ($staff, $pdo): string {
    $before = (int) value($pdo, 'SELECT COUNT(*) FROM violations');
    $response = $staff->post('penalties', ['action' => 'create_incident', 'user_id' => '943', 'occurred_at' => date('Y-m-d\TH:i'),
        'description' => 'QA no token'], [], false);
    expect($response['status'] === 403, "Expected 403, got {$response['status']}");
    expect((int) value($pdo, 'SELECT COUNT(*) FROM violations') === $before, 'The incident was stored');
    return 'HTTP 403, nothing stored';
});

check('A04', 'Roles', 'Every penalty section opens for each role that may use it', function () use ($staff, $admin, $labAdmin, $ahmad): string {
    foreach ([['technical staff', $staff], ['system administrator', $admin]] as [$name, $browser]) {
        foreach (['record', 'review', 'history', 'reports'] as $view) {
            $page = $browser->get('penalties', ['view' => $view]);
            expect($page['status'] === 200 && str_contains($page['body'], 'aria-current="page"'), "$name could not open $view ({$page['status']})");
            expect(!preg_match('/(Warning|Notice|Deprecated|Fatal error)<\/b>:/', $page['body']), "$name $view shows a PHP message");
        }
    }
    $lab = $labAdmin->get('penalties', ['view' => 'history']);
    expect($lab['status'] === 200 && str_contains($lab['body'], 'Penalty collection statistics') && !str_contains($lab['body'], 'Penalties and payments'), 'The lab administrator reached the history section');
    $student = $ahmad->get('penalties');
    expect($student['status'] === 200 && str_contains($student['body'], 'Current restrictions') && !str_contains($student['body'], 'Penalties and Payments'), 'The student page is wrong');
    return 'staff and administrator: 4 sections each; lab administrator: reports only; student: own page';
});

// Create, read, update, delete ---------------------------------------------------------------------------------------
$manualId = 0;
check('C01', 'FR401', 'Staff record a policy-breach incident', function () use ($staff, $pdo, &$manualId): string {
    $staff->get('penalties', ['view' => 'record']);
    $response = $staff->post('penalties', ['action' => 'create_incident', 'user_id' => '943',
        'occurred_at' => date('Y-m-d\TH:i', strtotime('-2 hours')), 'description' => 'QA: mobile phone charging at the lab bench.'], ['view' => 'record']);
    status_is($response, 303, 'Create incident');
    $incident = row($pdo, "SELECT * FROM violations WHERE user_id = 943 ORDER BY violation_id DESC LIMIT 1");
    expect($incident && $incident['violation_type'] === 'POLICY_BREACH' && $incident['status'] === 'OPEN', 'No open policy-breach incident stored');
    expect(str_starts_with((string) $incident['source_reference'], 'IN-'), 'No incident reference');
    $manualId = (int) $incident['violation_id'];
    expect((int) value($pdo, "SELECT COUNT(*) FROM audit_logs WHERE table_name = 'violations' AND record_id = ? AND action = 'CREATE_INCIDENT'", [$manualId]) === 1, 'Not audited');
    $review = $staff->get('penalties', ['view' => 'review'])['body'];
    expect(str_contains($review, 'mobile phone charging'), 'The incident is not listed under Review and Issue');
    return "violation $manualId ({$incident['source_reference']}), audited, listed for review";
});
check('C02', 'FR401', 'Invalid incidents are refused with a message', function () use ($staff, $pdo): string {
    $before = (int) value($pdo, 'SELECT COUNT(*) FROM violations');
    $cases = [
        'future time' => ['user_id' => '943', 'occurred_at' => date('Y-m-d\TH:i', strtotime('+1 day')), 'description' => 'QA'],
        'malformed time' => ['user_id' => '943', 'occurred_at' => '2026-13-45T99:00', 'description' => 'QA'],
        'deactivated student' => ['user_id' => '945', 'occurred_at' => date('Y-m-d\TH:i', strtotime('-1 hour')), 'description' => 'QA'],
        'staff account' => ['user_id' => '201', 'occurred_at' => date('Y-m-d\TH:i', strtotime('-1 hour')), 'description' => 'QA'],
        'no description' => ['user_id' => '943', 'occurred_at' => date('Y-m-d\TH:i', strtotime('-1 hour')), 'description' => '  '],
        'meaningless description' => ['user_id' => '943', 'occurred_at' => date('Y-m-d\TH:i', strtotime('-1 hour')), 'description' => 'vythkgfvasdf'],
    ];
    $said = [];
    foreach ($cases as $name => $fields) {
        $staff->get('penalties', ['view' => 'record']);
        $response = $staff->post('penalties', ['action' => 'create_incident'] + $fields, ['view' => 'record']);
        status_is($response, 422, ucfirst($name));
        $said[] = $name;
    }
    expect((int) value($pdo, 'SELECT COUNT(*) FROM violations') === $before, 'An invalid incident was stored');
    return 'refused: ' . implode(', ', $said);
});
check('C03', 'FR401', 'Staff correct an open incident; the old details stay in the audit log', function () use ($staff, $pdo, &$manualId): string {
    $time = date('Y-m-d\TH:i', strtotime('-3 hours'));
    $response = $staff->post('penalties', ['action' => 'update_incident', 'id' => (string) $manualId, 'occurred_at' => $time,
        'description' => 'QA: mobile phone charging from a lab workstation socket.'], ['view' => 'review']);
    status_is($response, 303, 'Update incident');
    $incident = row($pdo, 'SELECT * FROM violations WHERE violation_id = ?', [$manualId]);
    expect(str_contains($incident['description'], 'workstation socket') && substr($incident['occurred_at'], 0, 16) === str_replace('T', ' ', $time), 'Not updated');
    $log = (string) value($pdo, "SELECT description FROM audit_logs WHERE record_id = ? AND action = 'UPDATE_INCIDENT'", [$manualId]);
    expect(str_contains($log, 'charging at the lab bench'), 'The previous description is not in the audit log');
    // An equipment incident keeps its inspection time.
    $equipment = fixture_incident($pdo, 943, 'LATE_RETURN', 'QA late return');
    $pdo->exec("UPDATE violations SET borrowing_item_id = 1201 WHERE violation_id = $equipment");
    $original = value($pdo, 'SELECT occurred_at FROM violations WHERE violation_id = ?', [$equipment]);
    $staff->post('penalties', ['action' => 'update_incident', 'id' => (string) $equipment, 'occurred_at' => $time, 'description' => 'QA late return, corrected'], ['view' => 'review']);
    expect(value($pdo, 'SELECT occurred_at FROM violations WHERE violation_id = ?', [$equipment]) === $original, 'An equipment incident time was changed');
    $pdo->exec("DELETE FROM violations WHERE violation_id = $equipment");
    return 'description and time updated; audit keeps the previous text; inspection time unchanged';
});
check('C04', 'FR401', 'Only a manual, unissued incident can be deleted', function () use ($staff, $pdo): string {
    $mistake = fixture_incident($pdo, 943, 'POLICY_BREACH', 'QA recorded by mistake');
    $pdo->exec("UPDATE violations SET source_reference = 'IN-QA4-DELETE' WHERE violation_id = $mistake");
    $occurred = value($pdo, 'SELECT occurred_at FROM violations WHERE violation_id = ?', [$mistake]);
    $response = $staff->post('penalties', ['action' => 'delete_incident', 'id' => (string) $mistake], ['view' => 'review']);
    status_is($response, 303, 'Delete');
    expect(!value($pdo, 'SELECT 1 FROM violations WHERE violation_id = ?', [$mistake]), 'Not deleted');
    $log = rows($pdo, "SELECT description FROM audit_logs WHERE record_id = ? AND action = 'DELETE_INCIDENT'", [$mistake]);
    expect(count($log) === 1, 'Deletion not audited');
    expect(str_contains($log[0]['description'], 'QA recorded by mistake') && str_contains($log[0]['description'], $occurred), 'The audit entry lacks the time or description: ' . $log[0]['description']);
    // Equipment incidents (from Module 3) and penalised incidents are kept.
    $damage = fixture_incident($pdo, 943, 'DAMAGE_LOSS', 'QA damage');
    $refused = $staff->post('penalties', ['action' => 'delete_incident', 'id' => (string) $damage], ['view' => 'review']);
    status_is($refused, 422, 'Delete an equipment incident');
    $demo = $staff->post('penalties', ['action' => 'delete_incident', 'id' => '1301'], ['view' => 'review']);
    status_is($demo, 422, 'Delete a penalised incident');
    $pdo->exec("DELETE FROM violations WHERE violation_id = $damage");
    return 'manual incident deleted, its time and description audited; damage and penalised incidents refused';
});
check('C05', 'FR401', 'A dismissed incident is kept and cannot be penalised', function () use ($staff, $pdo): string {
    $id = fixture_incident($pdo, 943, 'POLICY_BREACH', 'QA to dismiss');
    $staff->get('penalties', ['view' => 'review']);
    status_is($staff->post('penalties', ['action' => 'dismiss_incident', 'id' => (string) $id, 'reason' => 'QA: CCTV shows another student.'], ['view' => 'review']), 303, 'Dismiss');
    expect(value($pdo, 'SELECT status FROM violations WHERE violation_id = ?', [$id]) === 'DISMISSED', 'Not dismissed');
    status_is(issue($staff, $id), 422, 'Issue on a dismissed incident');
    expect(!penalty_for($pdo, $id), 'A penalty was issued');
    $summary = $staff->get('penalties', ['incident' => (string) $id])['body'];
    expect(str_contains($summary, 'QA: CCTV shows another student.') && str_contains($summary, 'Dismissed by'), 'The summary does not show the reason');
    expect(str_contains($staff->get('penalties', ['view' => 'record'])['body'], 'Reason: QA: CCTV shows another student.'), 'The list does not show the reason');
    return 'DISMISSED, kept, reason audited and shown; issue refused';
});

// Penalty notices and receipts -------------------------------------------------------------------------------------
$noticeRef = '';
check('P01', 'FR402', 'Issuing a penalty stores the fine, points, due date and a unique QR reference', function () use ($staff, $pdo, &$manualId, &$noticeRef): string {
    $due = date('Y-m-d', strtotime('+10 days'));
    $response = issue($staff, $manualId, '30.50', $due);
    status_is($response, 303, 'Issue');
    $penalty = penalty_for($pdo, $manualId);
    expect(str_contains($response['location'], 'reference=' . $penalty['qr_reference']), 'Issuing did not open the QR receipt: ' . $response['location']);
    expect($penalty && $penalty['status'] === 'ISSUED' && (float) $penalty['fine_amount'] === 30.5, 'Fine not stored');
    expect((int) $penalty['demerit_points'] === 15 && $penalty['due_date'] === $due, 'Points or due date wrong');
    expect((bool) preg_match('/\APN-[0-9A-F]{16}\z/', $penalty['qr_reference']), 'Unexpected reference ' . $penalty['qr_reference']);
    expect(value($pdo, 'SELECT status FROM violations WHERE violation_id = ?', [$manualId]) === 'PENALIZED', 'Incident not marked penalised');
    expect((int) value($pdo, "SELECT COUNT(*) FROM audit_logs WHERE table_name = 'penalties' AND record_id = ? AND action = 'ISSUE_PENALTY'", [$penalty['penalty_id']]) === 1, 'Not audited');
    $noticeRef = $penalty['qr_reference'];
    return "$noticeRef: RM 30.50, 15 points, due $due";
});
check('P02', 'FR402', 'Invalid penalty values are refused', function () use ($staff, $pdo, &$manualId): string {
    $id = fixture_incident($pdo, 943, 'POLICY_BREACH', 'QA invalid values');
    foreach ([['-5', 'negative fine'], ['12.345', 'three decimals'], ['abc', 'text'], ['50000.01', 'mistyped fine']] as [$fine, $name]) {
        status_is(issue($staff, $id, $fine), 422, ucfirst($name));
    }
    status_is(issue($staff, $id, '10', date('Y-m-d', strtotime('-1 day'))), 422, 'Past due date');
    status_is(issue($staff, $manualId), 422, 'Second active penalty');
    expect(!penalty_for($pdo, $id), 'An invalid penalty was stored');
    $pdo->exec("DELETE FROM violations WHERE violation_id = $id");
    return 'negative, 3-decimal, text and mistyped fines, a past due date and a second penalty refused';
});
check('P03', 'FR402', 'The receipt shows the notice and a QR code that opens the PDF', function () use ($staff, $base, &$noticeRef): string {
    $page = $staff->get('penalties', ['reference' => $noticeRef]);
    status_is($page, 200, 'Receipt page');
    expect(str_contains($page['body'], 'QA Incident Student') && str_contains($page['body'], 'RM 30.50') && str_contains($page['body'], 'Lab policy breach'), 'Receipt details missing');
    expect((bool) preg_match('/data-qr="[^"]*page=penalty-pdf&amp;reference=' . preg_quote($noticeRef, '/') . '"/', $page['body']), 'QR code does not point to the PDF');
    $inline = $staff->get('penalty-pdf', ['reference' => $noticeRef]);
    expect($inline['status'] === 200 && str_starts_with($inline['body'], '%PDF-'), 'Not a PDF');
    expect(str_contains($inline['headers'], 'application/pdf') && str_contains($inline['headers'], 'inline;'), 'Not served inline');
    $download = $staff->get('penalty-pdf', ['reference' => $noticeRef, 'download' => '1']);
    expect(str_contains($download['headers'], 'attachment; filename="MyFKLab-' . $noticeRef . '.pdf"'), 'Download name wrong');
    return 'receipt, QR target and PDF (' . strlen($inline['body']) . ' bytes, inline and attachment)';
});
check('P04', 'FR402', 'Students see only their own receipts', function () use ($ahmad, $base, &$noticeRef): string {
    expect($ahmad->get('penalties', ['reference' => $noticeRef])['status'] === 404, "Another student's receipt opened");
    expect($ahmad->get('penalty-pdf', ['reference' => $noticeRef])['status'] === 404, "Another student's PDF opened");
    $owner = new Browser($base);
    $owner->signIn('QA4003');
    $own = $owner->get('penalties');
    expect(str_contains($own['body'], $noticeRef) && stat_value($own['body'], 'Demerit points') === '15', 'The owner does not see the penalty and 15 points');
    expect($owner->get('penalty-pdf', ['reference' => $noticeRef])['status'] === 200, 'The owner cannot open the PDF');
    return 'other student 404 (page and PDF); owner sees 15 points and the PDF';
});
check('P05', 'FR405', 'Recording a verified payment', function () use ($staff, $pdo, &$manualId, &$noticeRef): string {
    $penalty = penalty_for($pdo, $manualId);
    $id = (string) $penalty['penalty_id'];
    $staff->get('penalties', ['view' => 'history']);
    status_is($staff->post('penalties', ['action' => 'record_payment', 'id' => $id, 'payment_receipt' => strtolower($noticeRef), 'paid_amount' => '30.50'], ['view' => 'history']), 422, 'Penalty reference as receipt');
    status_is($staff->post('penalties', ['action' => 'record_payment', 'id' => $id, 'payment_receipt' => 'REC-DEMO-1401', 'paid_amount' => '30.50'], ['view' => 'history']), 422, 'Duplicate receipt');
    foreach (['10.00' => 'Partial payment', '30.51' => 'Excessive payment', '' => 'Missing amount'] as $amount => $case) {
        status_is($staff->post('penalties', ['action' => 'record_payment', 'id' => $id, 'payment_receipt' => 'BURSARY-QA4-0001', 'paid_amount' => (string) $amount], ['view' => 'history']), 422, $case);
    }
    status_is($staff->post('penalties', ['action' => 'record_payment', 'id' => $id, 'payment_receipt' => 'bursary-qa4-0001', 'paid_amount' => '30.50'], ['view' => 'history']), 303, 'Payment');
    $paid = penalty_for($pdo, $manualId);
    expect($paid['status'] === 'PAID' && $paid['payment_receipt'] === 'BURSARY-QA4-0001' && $paid['paid_amount'] === $paid['fine_amount'] && $paid['paid_at'], 'Payment not stored');
    status_is($staff->post('penalties', ['action' => 'record_payment', 'id' => $id, 'payment_receipt' => 'BURSARY-QA4-0002', 'paid_amount' => '30.50'], ['view' => 'history']), 422, 'Second payment');
    expect((int) $paid['demerit_points'] === 15, 'Paying changed the points');
    return 'PAID with BURSARY-QA4-0001 (RM 30.50); own reference, duplicate, partial, excessive and second payment refused';
});

// Demerit thresholds (Table 3) -----------------------------------------------------------------------------------
check('D01', 'FR403', 'Threshold rules at every boundary', function (): string {
    require_once dirname(__DIR__, 2) . '/app/modules/penalties.php';
    $expected = [0 => [], 1 => ['WARNING'], 15 => ['WARNING'], 19 => ['WARNING'], 20 => ['BORROWING'], 49 => ['BORROWING'],
        50 => ['BORROWING_AND_BOOKING'], 79 => ['BORROWING_AND_BOOKING'], 80 => ['BORROWING_AND_BOOKING', 'FACULTY_REVIEW'],
        81 => ['ALL_LAB'], 200 => ['ALL_LAB']];
    $lengths = ['BORROWING' => '+3 months', 'BORROWING_AND_BOOKING' => '+6 months'];
    foreach ($expected as $points => $types) {
        $rules = demerit_rules($points);
        expect(array_column($rules, 0) === $types, "$points points gave " . implode(',', array_column($rules, 0)));
        foreach ($rules as [$type, $length]) {
            expect($length === ($lengths[$type] ?? null), "$type at $points points has length " . var_export($length, true));
        }
    }
    expect(penalty_points('LATE_RETURN') === 10 && penalty_points('POLICY_BREACH') === 15 && penalty_points('DAMAGE_LOSS') === 20, 'Point values differ from the brief');
    return '0, 1, 15, 19, 20, 49, 50, 79, 80, 81 and 200 points; 10/15/20 points per type';
});

$thresholdPenalties = [];
$step = function (string $type, array $expect, string $note) use ($staff, $pdo, &$thresholdPenalties): string {
    $id = fixture_incident($pdo, 941, $type, "QA threshold: $note");
    status_is(issue($staff, $id, '5.00'), 303, "Issue $note");
    $thresholdPenalties[] = (int) penalty_for($pdo, $id)['penalty_id'];
    $points = (int) value($pdo, "SELECT SUM(p.demerit_points) FROM penalties p JOIN violations v USING (violation_id) WHERE v.user_id = 941 AND p.status <> 'VOID'");
    $types = active_types($pdo, 941);
    $wanted = $expect;
    sort($wanted);
    expect($types === $wanted, "At $points points the restrictions are [" . implode(', ', $types) . '], expected [' . implode(', ', $wanted) . ']');
    return "$points: " . implode('+', $types);
};
check('D02', 'FR404', 'Restrictions follow the accumulated points', function () use ($step, $pdo): string {
    $trail = [];
    $trail[] = $step('LATE_RETURN', ['WARNING'], 'late 1');
    $trail[] = $step('LATE_RETURN', ['BORROWING'], 'late 2');
    $trail[] = $step('POLICY_BREACH', ['BORROWING'], 'policy 1');
    $restriction = row($pdo, "SELECT restriction_id, end_date FROM restrictions WHERE user_id = 941 AND status = 'ACTIVE' AND restriction_type = 'BORROWING'");
    $trail[] = $step('POLICY_BREACH', ['BORROWING_AND_BOOKING'], 'policy 2');
    expect($restriction['end_date'] === date('Y-m-d', strtotime('+3 months')), 'One semester is not three months');
    expect(value($pdo, 'SELECT status FROM restrictions WHERE restriction_id = ?', [$restriction['restriction_id']]) === 'LIFTED', 'The lower restriction was not replaced');
    return implode(' → ', $trail) . ' (the warning is lifted when borrowing is revoked)';
});
check('D03', 'FR404', 'Borrowing and booking are blocked at 50 points, including at the desk', function () use ($threshold, $staff, $pdo): string {
    status_is(try_borrow($threshold, 971, future_slot(5)), 422, 'Borrowing request at 50 points');
    $booking = try_book($threshold, 702, future_slot(6));
    status_is($booking, 422, 'Room booking at 50 points');
    expect(page_error($booking) === 'A laboratory restriction prevents this reservation.', 'Unexpected message: ' . page_error($booking));
    // A request made before the restriction is cancelled, so it no longer holds the equipment and cannot be collected.
    $pdo->exec("INSERT INTO borrowings (borrowing_id, student_id, requested_start_at, requested_end_at, purpose, qr_reference)
        VALUES (9410, 941, NOW() - INTERVAL 1 HOUR, NOW() + INTERVAL 1 DAY, 'QA made before restriction', 'BR-QA4-9410')");
    $pdo->exec("INSERT INTO borrowing_items (borrowing_item_id, borrowing_id, equipment_id) VALUES (94100, 9410, 972)");
    $record = $staff->get('loans', ['reference' => 'BR-QA4-9410'])['body'];
    expect(value($pdo, 'SELECT status FROM borrowings WHERE borrowing_id = 9410') === 'CANCELLED' && str_contains($record, 'the student has a borrowing restriction'), 'The request was not cancelled');
    $checkout = $staff->post('loans', ['action' => 'checkout', 'reference' => 'BR-QA4-9410', 'expected_return' => date('Y-m-d\TH:i', strtotime((string) value($pdo, 'SELECT requested_end_at FROM borrowings WHERE borrowing_id = 9410'))),
        'identity_checked' => '1', 'verified_items' => ['94100']]);
    status_is($checkout, 422, 'Checkout at 50 points');
    expect(str_contains(page_error($checkout), 'Only a confirmed, uncollected request'), 'Unexpected message: ' . page_error($checkout));
    return 'borrowing request and room booking refused; the earlier request is cancelled';
});
check('D04', 'FR404', 'Exactly 80 points keeps the suspension and asks for faculty review', function () use ($step): string {
    $trail = [$step('DAMAGE_LOSS', ['BORROWING_AND_BOOKING'], 'damage 1')];
    $trail[] = $step('LATE_RETURN', ['BORROWING_AND_BOOKING', 'FACULTY_REVIEW'], 'late 3');
    return implode(' → ', $trail);
});
check('D05', 'FR404', 'Above 80 points revokes all laboratory privileges for the study duration', function () use ($step, $threshold, $labAdmin, $pdo): string {
    $trail = $step('POLICY_BREACH', ['ALL_LAB'], 'policy 3');
    expect(value($pdo, "SELECT end_date FROM restrictions WHERE user_id = 941 AND status = 'ACTIVE' AND restriction_type = 'ALL_LAB'") === null, 'ALL_LAB has an end date');
    // The Lab Administrator cannot check this student in either.
    $pdo->exec("INSERT INTO lab_bookings (booking_id, user_id, space_id, start_at, end_at, purpose, qr_reference)
        VALUES (9411, 941, 709, NOW() - INTERVAL 10 MINUTE, NOW() + INTERVAL 1 HOUR, 'QA made before restriction', 'BK-QA4-9411')");
    $labAdmin->get('bookings');
    $checkIn = $labAdmin->post('bookings', ['action' => 'check_in', 'booking_id' => '9411']);
    status_is($checkIn, 422, 'Check-in at 95 points');
    $page = $threshold->get('penalties')['body'];
    expect(str_contains($page, 'All lab privileges restricted') && stat_value($page, 'Demerit points') === '95', 'The student page does not show the revocation and 95 points');
    return "$trail; no end date; check-in refused; shown to the student";
});
check('D06', 'FR406', 'Voiding a penalty recalculates the restrictions without leaving a wrong one', function () use ($staff, $pdo, &$thresholdPenalties): string {
    $last = (string) end($thresholdPenalties);
    $staff->get('penalties', ['view' => 'history']);
    status_is($staff->post('penalties', ['action' => 'void_penalty', 'id' => $last, 'void_reason' => 'QA: wrong student identified.'], ['view' => 'history']), 303, 'Void');
    expect(active_types($pdo, 941) === ['BORROWING_AND_BOOKING', 'FACULTY_REVIEW'], 'After voiding to 80: ' . implode(', ', active_types($pdo, 941)));
    foreach (array_slice(array_reverse($thresholdPenalties), 1, 4) as $id) {
        status_is($staff->post('penalties', ['action' => 'void_penalty', 'id' => (string) $id, 'void_reason' => 'QA: bulk correction.'], ['view' => 'history']), 303, "Void $id");
    }
    // 10 + 10 points remain.
    expect(active_types($pdo, 941) === ['BORROWING'], 'At 20 points: ' . implode(', ', active_types($pdo, 941)));
    expect((int) value($pdo, "SELECT COUNT(*) FROM restrictions WHERE user_id = 941 AND status = 'ACTIVE' AND restriction_type IN ('ALL_LAB', 'FACULTY_REVIEW', 'BORROWING_AND_BOOKING')") === 0, 'A higher restriction is still active');
    $voided = penalty_for($pdo, (int) value($pdo, 'SELECT violation_id FROM penalties WHERE penalty_id = ?', [$last]));
    expect($voided['status'] === 'VOID' && $voided['void_reason'] && $voided['voided_at'], 'Void not recorded');
    return '95 → 80 (review again) → 20 points (borrowing only); voided rows kept with reason';
});
check('D07', 'FR406', 'A voided incident reopens and its replacement penalty is linked', function () use ($staff, $pdo, &$thresholdPenalties): string {
    $last = (int) end($thresholdPenalties);
    $violation = (int) value($pdo, 'SELECT violation_id FROM penalties WHERE penalty_id = ?', [$last]);
    expect(value($pdo, 'SELECT status FROM violations WHERE violation_id = ?', [$violation]) === 'OPEN', 'The incident did not reopen');
    $review = $staff->get('penalties', ['view' => 'review'])['body'];
    expect(str_contains($review, 'was voided'), 'Review does not mention the voided penalty');
    status_is(issue($staff, $violation, '7.00'), 303, 'Replacement');
    expect((int) value($pdo, "SELECT COUNT(*) FROM penalties WHERE violation_id = ? AND status = 'VOID'", [$violation]) === 1
        && (int) value($pdo, "SELECT COUNT(*) FROM penalties WHERE violation_id = ? AND status = 'ISSUED'", [$violation]) === 1, 'History and replacement not both kept');
    $log = (string) value($pdo, "SELECT description FROM audit_logs WHERE action = 'ISSUE_PENALTY' ORDER BY audit_id DESC LIMIT 1");
    expect(str_contains($log, 'Replaces voided penalty'), 'The replacement is not linked in the audit log');
    expect(active_types($pdo, 941) === ['BORROWING'], 'At 35 points: ' . implode(', ', active_types($pdo, 941)));
    return 'reopened, replacement issued, voided record kept, audit links them; 35 points → borrowing';
});

check('D08', 'FR404', 'A new penalty restricts again after a served suspension; a void does not', function () use ($staff, $pdo): string {
    $first = fixture_incident($pdo, 944, 'DAMAGE_LOSS', 'QA served suspension 1');
    status_is(issue($staff, $first, '5.00'), 303, 'First');
    $pdo->exec("UPDATE restrictions SET start_date = CURDATE() - INTERVAL 100 DAY, end_date = CURDATE() - INTERVAL 5 DAY WHERE user_id = 944");
    expect(active_types($pdo, 944) === [], 'The suspension has not ended');
    $second = fixture_incident($pdo, 944, 'LATE_RETURN', 'QA served suspension 2');
    status_is(issue($staff, $second, '5.00'), 303, 'Second');
    expect(active_types($pdo, 944) === ['BORROWING'], 'No restriction after a new penalty: ' . implode(', ', active_types($pdo, 944)));
    expect((int) value($pdo, "SELECT COUNT(*) FROM restrictions WHERE user_id = 944 AND status = 'EXPIRED'") === 1, 'The served restriction is not marked expired');
    $pdo->exec("UPDATE restrictions SET start_date = CURDATE() - INTERVAL 100 DAY, end_date = CURDATE() - INTERVAL 1 DAY WHERE user_id = 944 AND status = 'ACTIVE'");
    foreach ([$second, $first] as $incident) {
        status_is($staff->post('penalties', ['action' => 'void_penalty', 'id' => (string) penalty_for($pdo, $incident)['penalty_id'], 'void_reason' => 'QA: correction.'], ['view' => 'history']), 303, 'Void');
        expect(active_types($pdo, 944) === [], 'Voiding brought back a served suspension');
    }
    $pdo->exec("DELETE FROM penalties WHERE violation_id IN ($first, $second)");
    $pdo->exec("DELETE FROM violations WHERE violation_id IN ($first, $second)");
    $pdo->exec('DELETE FROM restrictions WHERE user_id = 944');
    return '20 points served, then 30 points: borrowing revoked again; voiding afterwards adds nothing';
});
$correct = function (int $incident) use ($staff, $pdo): void {
    status_is($staff->post('penalties', ['action' => 'void_penalty', 'id' => (string) penalty_for($pdo, $incident)['penalty_id'], 'void_reason' => 'QA: correction.'], ['view' => 'history']), 303, 'Void');
};
// Moves a student's active generated suspension, and the penalty that started it, to other dates.
$backdate = function (int $student, int $incident, int $startedDaysAgo, int $endsInDays) use ($pdo): array {
    $pdo->exec("UPDATE penalties SET issued_at = NOW() - INTERVAL $startedDaysAgo DAY WHERE violation_id = $incident AND status <> 'VOID'");
    $pdo->exec("UPDATE restrictions SET start_date = CURDATE() - INTERVAL $startedDaysAgo DAY, end_date = CURDATE() + INTERVAL $endsInDays DAY
        WHERE user_id = $student AND status = 'ACTIVE' AND reason LIKE 'Demerit point total:%'");
    return row($pdo, "SELECT restriction_id, restriction_type, start_date, end_date FROM restrictions WHERE user_id = ? AND status = 'ACTIVE'
        AND reason LIKE 'Demerit point total:%'", [$student]);
};
$inForce = fn (int $student): array => rows($pdo, "SELECT restriction_id, restriction_type, start_date, end_date FROM restrictions
    WHERE user_id = ? AND status = 'ACTIVE' AND reason LIKE 'Demerit point total:%'", [$student]);
$clearStudent = function (int $student) use ($pdo): void {
    $pdo->exec("DELETE p FROM penalties p JOIN violations v USING (violation_id) WHERE v.user_id = $student");
    $pdo->exec("DELETE FROM violations WHERE user_id = $student");
    $pdo->exec("DELETE FROM restrictions WHERE user_id = $student");
};
check('D10', 'FR406', 'A void and a replacement keep the original suspension dates', function () use ($staff, $pdo, $correct, $backdate, $inForce, $clearStudent): string {
    $pdo->exec("INSERT INTO restrictions (user_id, restriction_type, start_date, reason) VALUES (944, 'WARNING', CURDATE(), 'QA manual restriction')");
    $first = fixture_incident($pdo, 944, 'DAMAGE_LOSS', 'QA original suspension');
    status_is(issue($staff, $first, '5.00'), 303, 'First');
    $borrowing = $backdate(944, $first, 80, 10);
    foreach (['QA second', 'QA mistake'] as $note) {
        $mistake = fixture_incident($pdo, 944, 'POLICY_BREACH', $note);
        status_is(issue($staff, $mistake, '5.00'), 303, $note);
    }
    $both = $backdate(944, $mistake, 3, 100);
    expect($borrowing['restriction_type'] === 'BORROWING' && $both['restriction_type'] === 'BORROWING_AND_BOOKING', 'Setup: ' . json_encode([$borrowing, $both]));
    $correct($mistake);
    expect($inForce(944) === [$borrowing], 'After the void: ' . json_encode($inForce(944)));
    status_is(issue($staff, $mistake, '5.00'), 303, 'Replacement');
    expect($inForce(944) === [$both], 'After the replacement: ' . json_encode($inForce(944)));
    $reason = value($pdo, 'SELECT reason FROM restrictions WHERE restriction_id = ?', [$both['restriction_id']]);
    expect(str_starts_with($reason, 'Demerit point total: 50.'), "Reason: $reason");
    expect((int) value($pdo, "SELECT COUNT(*) FROM restrictions WHERE user_id = 944 AND reason = 'QA manual restriction' AND status = 'ACTIVE'") === 1, 'A manual restriction was changed');
    $clearStudent(944);
    return '50 → 35 → 50 points: the same two restrictions return with their own dates; manual restriction untouched';
});
check('D11', 'FR406', 'A suspension started by a voided penalty is lifted after an earlier one was served', function () use ($staff, $pdo, $correct, $backdate, $inForce, $clearStudent): string {
    $served = fixture_incident($pdo, 944, 'DAMAGE_LOSS', 'QA served');
    status_is(issue($staff, $served, '5.00'), 303, 'First');
    $backdate(944, $served, 100, -5);
    $mistake = fixture_incident($pdo, 944, 'LATE_RETURN', 'QA mistake after serving');
    status_is(issue($staff, $mistake, '5.00'), 303, 'Second');
    $started = $inForce(944);
    expect(count($started) === 1 && $started[0]['start_date'] === date('Y-m-d'), 'The new penalty did not start a suspension');
    $correct($mistake);
    expect($inForce(944) === [], 'Still suspended: ' . json_encode($inForce(944)));
    status_is(issue($staff, $mistake, '5.00'), 303, 'Replacement');
    expect($inForce(944) === $started, 'The replacement did not restore the suspension: ' . json_encode($inForce(944)));
    $clearStudent(944);
    return 'served, new suspension, void lifts it, replacement restores it with the same dates';
});
check('D12', 'FR406', 'Replacing a penalty never repeats a served suspension, but applies one that was never served', function () use ($staff, $pdo, $correct, $backdate, $inForce, $clearStudent): string {
    $incident = fixture_incident($pdo, 944, 'DAMAGE_LOSS', 'QA replace after serving');
    status_is(issue($staff, $incident, '5.00'), 303, 'First');
    $backdate(944, $incident, 100, -5);
    $correct($incident);
    status_is(issue($staff, $incident, '5.00'), 303, 'Replacement');
    expect($inForce(944) === [], 'A served suspension was repeated: ' . json_encode($inForce(944)));
    $clearStudent(944);
    $incident = fixture_incident($pdo, 944, 'DAMAGE_LOSS', 'QA lifted before it was served');
    status_is(issue($staff, $incident, '5.00'), 303, 'First, second case');
    $correct($incident);
    $pdo->exec("UPDATE restrictions SET start_date = CURDATE() - INTERVAL 100 DAY, end_date = CURDATE() - INTERVAL 5 DAY WHERE user_id = 944");
    status_is(issue($staff, $incident, '5.00'), 303, 'Replacement, second case');
    $now = $inForce(944);
    expect(count($now) === 1 && $now[0]['start_date'] === date('Y-m-d') && $now[0]['end_date'] === date('Y-m-d', strtotime('+3 months')), 'No new suspension: ' . json_encode($now));
    $clearStudent(944);
    return 'EXPIRED: nothing added; LIFTED and past its end date: a new three-month suspension';
});
check('D09', 'UC08', 'Review shows the return inspection evidence', function () use ($staff): string {
    $page = $staff->get('penalties', ['view' => 'review'])['body'];
    expect(str_contains($page, 'Controller casing scratched.') && str_contains($page, 'FK-VR-002') && str_contains($page, 'BR-DEMO-1102'), 'Evidence missing');
    return 'asset tag, borrowing reference, condition and inspection note';
});

// Integration with Module 3 ----------------------------------------------------------------------------------------
$lateDamage = [];
check('I01', 'FR305', 'A late, damaged return creates late-return and damage incidents', function () use ($staff, $pdo, &$lateDamage): string {
    // An active loan collected two days ago that was due yesterday.
    $pdo->exec("INSERT INTO borrowings (borrowing_id, student_id, requested_start_at, requested_end_at, purpose, status, qr_reference)
        VALUES (9420, 942, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 1 DAY, 'QA overdue loan', 'ACTIVE', 'BR-QA4-9420')");
    $pdo->exec("INSERT INTO borrowing_items (borrowing_item_id, borrowing_id, equipment_id, pickup_at, expected_return_at)
        VALUES (94200, 9420, 977, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 1 DAY), (94201, 9420, 973, NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 1 DAY)");
    $staff->get('loans', ['reference' => 'BR-QA4-9420']);
    $response = $staff->post('loans', ['action' => 'inspect_returns', 'reference' => 'BR-QA4-9420', 'items' => [
        '94200' => ['selected' => '1', 'condition' => 'MINOR_DAMAGE', 'note' => 'QA cracked lens'],
        '94201' => ['selected' => '1', 'condition' => 'MISSING', 'note' => 'QA not returned']]]);
    status_is($response, 303, 'Return inspection');
    $found = rows($pdo, 'SELECT violation_id, borrowing_item_id, violation_type, status FROM violations WHERE user_id = 942 ORDER BY borrowing_item_id, CAST(violation_type AS CHAR)');
    $summary = array_map(fn (array $v): string => $v['borrowing_item_id'] . ':' . $v['violation_type'], $found);
    expect($summary === ['94200:DAMAGE_LOSS', '94200:LATE_RETURN', '94201:DAMAGE_LOSS'], 'Incidents: ' . implode(', ', $summary));
    expect(count(array_filter($found, fn (array $v): bool => $v['status'] === 'OPEN')) === 3, 'Incidents are not open for review');
    $lateDamage = array_column($found, 'violation_id');
    return 'damaged and late item → damage + late return; missing item → damage only (no late return)';
});
check('I02', 'FR403', 'Penalties for Module 3 incidents carry 10 and 20 points and restrict borrowing', function () use ($staff, $integration, $pdo, &$lateDamage): string {
    foreach ($lateDamage as $id) {
        status_is(issue($staff, (int) $id, '40.00'), 303, "Issue for incident $id");
    }
    $points = array_column(rows($pdo, 'SELECT p.demerit_points FROM penalties p JOIN violations v USING (violation_id) WHERE v.user_id = 942 ORDER BY v.borrowing_item_id, CAST(v.violation_type AS CHAR)'), 'demerit_points');
    expect(array_map('intval', $points) === [20, 10, 20], 'Points: ' . implode(', ', $points));
    expect(active_types($pdo, 942) === ['BORROWING_AND_BOOKING'], 'At 50 points: ' . implode(', ', active_types($pdo, 942)));
    return 'damage 20, late 10, missing 20 = 50 points: borrowing and booking revoked';
})
;
check('I03', 'FR404', 'The restriction is visible when the student borrows', function () use ($integration, $pdo): string {
    // 50 points is BORROWING_AND_BOOKING: the catalogue explains it and the request is refused.
    $types = active_types($pdo, 942);
    $response = try_borrow($integration, 974, future_slot(4));
    status_is($response, 422, 'Borrowing request');
    return 'restrictions [' . implode(', ', $types) . ']; request refused: ' . page_error($response);
});

// Payment accounting --------------------------------------------------------------------------------------------
check('M01', 'FR405', 'Voiding a paid penalty keeps its payment in collections only', function () use ($staff, $pdo): string {
    $id = fixture_incident($pdo, 944, 'POLICY_BREACH', 'QA payment accounting');
    status_is(issue($staff, $id, '20.00'), 303, 'Issue');
    $penalty = penalty_for($pdo, $id);
    status_is($staff->post('penalties', ['action' => 'record_payment', 'id' => (string) $penalty['penalty_id'], 'payment_receipt' => 'BURSARY-QA4-0100', 'paid_amount' => '20.00'], ['view' => 'history']), 303, 'Pay');
    status_is($staff->post('penalties', ['action' => 'void_penalty', 'id' => (string) $penalty['penalty_id'], 'void_reason' => 'QA: issued to the wrong account.'], ['view' => 'history']), 303, 'Void');
    $void = penalty_for($pdo, $id);
    expect($void['status'] === 'VOID' && (float) $void['paid_amount'] === 20.0 && $void['payment_receipt'] === 'BURSARY-QA4-0100', 'Payment not kept on the voided record');
    $sql = row($pdo, "SELECT SUM(CASE WHEN status <> 'VOID' THEN fine_amount ELSE 0 END) AS fines, SUM(paid_amount) AS paid,
        SUM(CASE WHEN status <> 'VOID' THEN fine_amount - paid_amount ELSE 0 END) AS balance FROM penalties");
    $page = $staff->get('penalties', ['view' => 'reports'])['body'];
    expect(stat_value($page, 'Issued fines') === money_text($sql['fines']), 'Issued fines ' . stat_value($page, 'Issued fines') . ' vs ' . money_text($sql['fines']));
    $rate = round(($sql['fines'] - $sql['balance']) / $sql['fines'] * 100) . '%';
    expect(stat_value($page, 'Collection rate') === $rate, 'Collection rate ' . stat_value($page, 'Collection rate') . " vs $rate");
    expect(stat_value($page, 'Verified payments') === '', 'Verified payments is repeated on Reports');
    $dashboard = $staff->get('dashboard')['body'];
    expect(stat_value($dashboard, 'Verified payments') === money_text($sql['paid']), 'Verified payments ' . stat_value($dashboard, 'Verified payments') . ' vs ' . money_text($sql['paid']));
    expect(stat_value($page, 'Outstanding balance') === money_text($sql['balance']), 'Outstanding ' . stat_value($page, 'Outstanding balance') . ' vs ' . money_text($sql['balance']));
    expect(str_contains($dashboard, 'paid on voided penalties'), 'The voided payment is not explained');
    expect(active_types($pdo, 944) === [], 'A restriction remains after the only penalty was voided');
    return sprintf('fines %s, payments %s (includes RM 20.00 voided), balance %s; no restriction left',
        money_text($sql['fines']), money_text($sql['paid']), money_text($sql['balance']));
});

check('M02', 'FR405', 'A penalty without a fine is never overdue or unpaid', function () use ($staff, $labAdmin, $base, $pdo, $clearStudent): string {
    $clearStudent(946);
    $unpaid = fn (): string => preg_match('/(\d+) unpaid penalt/', $staff->get('penalties', ['view' => 'reports'])['body'], $m) ? $m[1] : '';
    $overdueCard = fn (): string => stat_value($staff->get('dashboard')['body'], 'Overdue penalties');
    [$unpaidBefore, $overdueBefore] = [$unpaid(), $overdueCard()];
    $id = fixture_incident($pdo, 946, 'POLICY_BREACH', 'QA no fine');
    status_is(issue($staff, $id, '0'), 303, 'Issue RM 0');
    $pdo->exec("UPDATE penalties SET issued_at = NOW() - INTERVAL 20 DAY, due_date = CURDATE() - INTERVAL 3 DAY WHERE violation_id = $id");
    $penalty = penalty_for($pdo, $id);
    $search = $staff->get('penalties', ['view' => 'history', 'status' => 'OVERDUE'])['body'];
    expect(!str_contains($search, $penalty['qr_reference']), 'Listed by the overdue filter');
    $history = $staff->get('penalties', ['view' => 'history', 'q' => $penalty['qr_reference']])['body'];
    $receipt = $staff->get('penalties', ['reference' => $penalty['qr_reference']])['body'];
    foreach (['history' => $history, 'receipt' => $receipt] as $name => $body) {
        expect(str_contains($body, $penalty['qr_reference']) && !str_contains($body, '>Overdue</span>') && !str_contains($body, 'record_payment-' . $penalty['penalty_id']), "Overdue or payable on the $name");
    }
    status_is($staff->post('penalties', ['action' => 'record_payment', 'id' => (string) $penalty['penalty_id'], 'payment_receipt' => 'BURSARY-QA4-ZERO', 'paid_amount' => '0'], ['view' => 'history']), 422, 'Payment for RM 0');
    expect(penalty_for($pdo, $id)['status'] === 'ISSUED', 'A payment was stored');
    $student = new Browser($base);
    $student->signIn('QA4006');
    $page = $student->get('penalties')['body'];
    expect(str_contains($page, $penalty['qr_reference']) && !str_contains($page, 'past the due date') && !str_contains($page, '>Overdue</span>'), 'The student page calls it overdue');
    expect($unpaid() === $unpaidBefore && $overdueCard() === $overdueBefore, 'Counted on the reports or dashboard');
    // The same penalty with a fine is overdue, so the checks above can fail.
    $pdo->exec("UPDATE penalties SET fine_amount = 1 WHERE violation_id = $id");
    expect(str_contains($student->get('penalties')['body'], 'past the due date') && $overdueCard() === (string) ((int) $overdueBefore + 1), 'A real overdue fine is not reported');
    $clearStudent(946);
    return 'search, history, receipt, student page, dashboard and reports; payment refused; the same penalty with RM 1 is overdue';
});
check('M03', 'UC09', 'Payments received follow the payment date and include voided penalties', function () use ($staff, $pdo, $clearStudent): string {
    foreach ([['QA paid in period', '11.00'], ['QA paid then voided', '7.00']] as $n => [$note, $fine]) {
        $id = fixture_incident($pdo, 946, 'LATE_RETURN', $note);
        status_is(issue($staff, $id, $fine), 303, 'Issue');
        $penalty = (string) penalty_for($pdo, $id)['penalty_id'];
        status_is($staff->post('penalties', ['action' => 'record_payment', 'id' => $penalty, 'payment_receipt' => "BURSARY-QA4-020$n", 'paid_amount' => $fine], ['view' => 'history']), 303, 'Pay');
        // Issued in January and paid on 28 February 2024, late in the day.
        $pdo->exec("UPDATE penalties SET issued_at = '2024-01-10 09:00:00', paid_at = '2024-02-28 23:30:00' WHERE penalty_id = $penalty");
    }
    status_is($staff->post('penalties', ['action' => 'void_penalty', 'id' => $penalty, 'void_reason' => 'QA: void after payment.'], ['view' => 'history']), 303, 'Void');
    $report = fn (string $from, string $to): string => $staff->get('penalties', ['view' => 'reports', 'from' => $from, 'to' => $to])['body'];
    $paidPeriod = $report('2024-02-01', '2024-02-28');
    $issuePeriod = $report('2024-01-01', '2024-01-31');
    expect(stat_value($paidPeriod, 'Payments received') === 'RM 18.00' && str_contains($paidPeriod, 'includes RM 7.00 on penalties voided later'), 'February: ' . stat_value($paidPeriod, 'Payments received'));
    expect(stat_value($paidPeriod, 'Issued fines') === 'RM 0.00', 'February fines: ' . stat_value($paidPeriod, 'Issued fines'));
    expect(stat_value($issuePeriod, 'Payments received') === 'RM 0.00' && stat_value($issuePeriod, 'Issued fines') === 'RM 11.00', 'January: ' . stat_value($issuePeriod, 'Payments received'));
    $all = $staff->get('penalties', ['view' => 'reports'])['body'];
    expect(stat_value($all, 'Payments received') === money_text(value($pdo, 'SELECT SUM(paid_amount) FROM penalties')), 'All records differ from SQL');
    $clearStudent(946);
    return 'issue month RM 0.00, payment month RM 18.00 (RM 7.00 voided), all records match SQL';
});

// Search ------------------------------------------------------------------------------------------------------------
check('S01', 'FR401', 'Penalty search by keyword, status and type', function () use ($staff, $pdo, &$noticeRef): string {
    $byId = $staff->get('penalties', ['view' => 'history', 'q' => 'QA4002'])['body'];
    expect(str_contains($byId, '3 matching penalties'), 'Search by university ID');
    $byRef = $staff->get('penalties', ['view' => 'history', 'q' => strtolower(substr($noticeRef, 3, 8))])['body'];
    expect(str_contains($byRef, $noticeRef) && str_contains($byRef, '1 matching penalty'), 'Search by part of a reference');
    $byReceipt = $staff->get('penalties', ['view' => 'history', 'q' => 'BURSARY-QA4-0001'])['body'];
    expect(str_contains($byReceipt, $noticeRef), 'Search by payment receipt');
    $void = $staff->get('penalties', ['view' => 'history', 'status' => 'VOID'])['body'];
    $voidCount = (int) value($pdo, "SELECT COUNT(*) FROM penalties WHERE status = 'VOID'");
    expect(str_contains($void, "$voidCount matching penalties"), "VOID filter (expected $voidCount)");
    $pdo->exec("UPDATE penalties SET issued_at = NOW() - INTERVAL 20 DAY, due_date = CURDATE() - INTERVAL 3 DAY WHERE penalty_id = (SELECT id FROM (SELECT MIN(penalty_id) AS id FROM penalties p JOIN violations v USING (violation_id) WHERE v.user_id = 942) AS x)");
    $overdue = $staff->get('penalties', ['view' => 'history', 'status' => 'OVERDUE'])['body'];
    expect(str_contains($overdue, '1 matching penalty') && str_contains($overdue, 'QA Integration Student'), 'OVERDUE filter');
    $late = $staff->get('penalties', ['view' => 'history', 'type' => 'LATE_RETURN', 'q' => 'QA4002'])['body'];
    expect(str_contains($late, '1 matching penalty'), 'Type and keyword combined');
    $bad = $staff->get('penalties', ['view' => 'history', 'status' => 'DROP TABLE']);
    expect($bad['status'] === 200 && str_contains($bad['body'], 'Choose a status from the list.'), 'An invalid status is not reported');
    $literal = $staff->get('penalties', ['view' => 'history', 'q' => '50%_'])['body'];
    $wild = $staff->get('penalties', ['view' => 'history', 'q' => 'QA4%1'])['body'];
    expect(str_contains($literal, 'QA Payment Student 50%_') && str_contains($wild, 'No penalties match'), 'LIKE wildcards are not literal');
    return 'university ID, reference fragment, payment receipt, VOID and OVERDUE status, type + keyword; invalid status reported; % and _ literal';
});
check('S02', 'FR401', 'Incident register search', function () use ($staff, $pdo): string {
    $open = (int) value($pdo, "SELECT COUNT(*) FROM violations WHERE status = 'OPEN'");
    $page = $staff->get('penalties', ['view' => 'record', 'status' => 'OPEN'])['body'];
    expect(str_contains($page, "$open matching incident"), "OPEN filter (expected $open)");
    $dismissed = $staff->get('penalties', ['view' => 'record', 'q' => 'QA4003', 'status' => 'DISMISSED'])['body'];
    expect(str_contains($dismissed, '1 matching incident') && str_contains($dismissed, 'QA to dismiss'), 'Keyword and status');
    $damage = $staff->get('penalties', ['view' => 'record', 'type' => 'DAMAGE_LOSS', 'q' => 'QA cracked'])['body'];
    expect(str_contains($damage, 'matching incident'), 'Type and description');
    // The register belongs to the Incidents section only.
    $history = $staff->get('penalties', ['view' => 'history'])['body'];
    expect(str_contains($page, '>All incidents</h2>') && !str_contains($history, '>All incidents</h2>') && !str_contains($history, 'incident-search'), 'The register is in the wrong section');
    return "OPEN ($open), student + DISMISSED, type + description; shown under Incidents only";
});

// Reports and dashboard -------------------------------------------------------------------------------------------
check('R01', 'FR407', 'Reports use SQL totals, a period filter and drawn charts', function () use ($staff, $pdo): string {
    $page = $staff->get('penalties', ['view' => 'reports'])['body'];
    foreach (['Incidents by violation type', 'Issued fines by violation type', 'Damage and loss fines by equipment category', 'Collected and outstanding by month'] as $chart) {
        expect(str_contains($page, $chart), "Missing chart $chart");
    }
    expect(substr_count($page, 'class="chart-canvas"') >= 3 && str_contains($page, 'class="bar-collected"') && str_contains($page, 'class="bar-outstanding"'), 'Fewer than four drawn charts');
    $categories = rows($pdo, "SELECT m.category, SUM(p.fine_amount) AS fines FROM penalties p JOIN violations v ON v.violation_id = p.violation_id
        JOIN borrowing_items i ON i.borrowing_item_id = v.borrowing_item_id JOIN equipment e ON e.equipment_id = i.equipment_id
        JOIN equipment_models m ON m.model_id = e.model_id WHERE p.status <> 'VOID' AND v.violation_type = 'DAMAGE_LOSS' GROUP BY m.category");
    foreach ($categories as $category) {
        expect(str_contains($page, '<span>' . $category['category'] . '</span><strong>' . money_text($category['fines'])), 'Category ' . $category['category'] . ' value');
    }
    $future = $staff->get('penalties', ['view' => 'reports', 'from' => date('Y-m-d', strtotime('+1 year'))])['body'];
    expect(stat_value($future, 'Issued fines') === 'RM 0.00', 'A future period still shows fines');
    $bad = $staff->get('penalties', ['view' => 'reports', 'from' => '2027-02-01', 'to' => '2027-01-01'])['body'];
    expect(str_contains($bad, 'Choose a valid reporting period'), 'A reversed period is not reported');
    $month = row($pdo, "SELECT COUNT(*) AS cases, SUM(fine_amount) AS fines, SUM(paid_amount) AS collected, SUM(fine_amount - paid_amount) AS outstanding
        FROM penalties WHERE status <> 'VOID' AND DATE_FORMAT(issued_at, '%Y-%m') = '" . date('Y-m') . "'");
    expect((bool) preg_match('/<td>' . $month['cases'] . '<\/td><td>' . preg_quote(money_text($month['fines']), '/') . '<\/td>\s*<td>' . preg_quote(money_text($month['collected']), '/')
        . '<\/td><td>' . preg_quote(money_text($month['outstanding']), '/') . '<\/td>/', $page), 'The monthly table differs from SQL');
    return count($categories) . ' damage categories match SQL; future period RM 0.00; reversed period reported';
});
check('R02', 'FR407', 'The staff dashboard shows enforcement figures from SQL', function () use ($staff, $labAdmin, $pdo): string {
    $pdo->exec('UPDATE users SET programme = NULL WHERE user_id = 943');
    $page = $staff->get('dashboard')['body'];
    $overdue = (int) value($pdo, "SELECT COUNT(*) FROM penalties WHERE status = 'ISSUED' AND fine_amount > 0 AND due_date < CURDATE()");
    $open = (int) value($pdo, "SELECT COUNT(*) FROM violations WHERE status = 'OPEN'");
    $restricted = (int) value($pdo, "SELECT COUNT(DISTINCT user_id) FROM restrictions WHERE status = 'ACTIVE' AND start_date <= CURDATE()
        AND (end_date IS NULL OR end_date >= CURDATE()) AND restriction_type <> 'WARNING'");
    expect(stat_value($page, 'Overdue penalties') === (string) $overdue, 'Overdue ' . stat_value($page, 'Overdue penalties') . " vs $overdue");
    expect(stat_value($page, 'Incidents awaiting review') === (string) $open, 'Awaiting ' . stat_value($page, 'Incidents awaiting review') . " vs $open");
    expect(stat_value($page, 'Students restricted') === (string) $restricted, 'Restricted ' . stat_value($page, 'Students restricted') . " vs $restricted");
    $top = row($pdo, "SELECT u.full_name, SUM(p.demerit_points) AS points FROM penalties p JOIN violations v USING (violation_id) JOIN users u ON u.user_id = v.user_id
        WHERE p.status <> 'VOID' GROUP BY u.user_id, u.full_name ORDER BY points DESC, SUM(p.fine_amount - p.paid_amount) DESC, u.full_name LIMIT 1");
    expect((bool) preg_match('/Highest demerit totals.*?' . preg_quote($top['full_name'], '/') . '.*?<strong>' . $top['points'] . '<\/strong>/s', $page), 'Top student is not ' . $top['full_name']);
    expect(str_contains($page, 'data-chart="line" data-title="Violation trend"') && str_contains($page, 'data-chart="bar" data-title="Enforcement in force"'), 'Charts missing');
    $programmes = rows($pdo, "SELECT IFNULL(u.programme, 'Programme not recorded') AS name, COUNT(*) AS total FROM penalties p
        JOIN violations v USING (violation_id) JOIN users u ON u.user_id = v.user_id WHERE p.status <> 'VOID' GROUP BY u.programme");
    expect(in_array('Programme not recorded', array_column($programmes, 'name'), true), 'No penalty without a programme to test');
    foreach ($programmes as $programme) {
        expect((bool) preg_match('/<h3>Penalties by programme<\/h3>.*?<span>' . preg_quote($programme['name'], '/') . '<\/span><strong>' . $programme['total'] . '<\/strong>/s', $page), 'Programme ' . $programme['name'] . ' differs from SQL');
    }
    $lab = $labAdmin->get('dashboard')['body'];
    expect(str_contains($lab, 'Penalty enforcement') && str_contains($lab, 'Highest demerit totals'), 'The lab administrator dashboard lacks the section');
    return "overdue $overdue, awaiting $open, restricted $restricted; top {$top['full_name']} ({$top['points']}); " . count($programmes) . ' programmes match SQL; line and bar charts; lab administrator too';
});

// ---------------------------------------------------------------------------------------------------------------
$counts = array_count_values(array_column($results, 3));
printf("\n%d tests: %d PASS, %d FAIL\n", count($results), $counts['PASS'] ?? 0, $counts['FAIL'] ?? 0);
if ($reportPath) {
    $lines = ['# Module 4 automated test run', '', '- Run at: ' . date('Y-m-d H:i:s T'), "- Portal: $base", "- Database: $database (rebuilt for the run)",
        '- PHP ' . PHP_VERSION, sprintf('- %d tests: %d PASS, %d FAIL', count($results), $counts['PASS'] ?? 0, $counts['FAIL'] ?? 0), '',
        '| ID | Requirement | Test | Result | Evidence |', '| --- | --- | --- | --- | --- |'];
    foreach ($results as [$id, $requirement, $title, $result, $detail]) {
        $lines[] = "| $id | $requirement | $title | **$result** | " . str_replace('|', '\\|', $detail) . ' |';
    }
    file_put_contents($reportPath, implode("\n", $lines) . "\n");
}
exit(($counts['FAIL'] ?? 0) > 0 ? 1 : 0);
