<?php
// Module 4 browser checks: JavaScript behaviour, drawn charts, QR canvas, console and CSP errors, mobile layout.
//
// Run AFTER tests/module4/run.php, against the same QA portal (it uses that run's records). It drives an installed
// Chrome or Edge through the DevTools protocol, so it needs no Node.js packages:
//     MYFKLAB_DB_NAME=myfklab_m4_qa php tests/module4/browser-checks.php [screenshot-folder] [results.md]
// Environment: MYFKLAB_TEST_URL (default http://127.0.0.1:8011/index.php) and BROWSER_PATH (Chrome or Edge).
declare(strict_types=1);
date_default_timezone_set('Asia/Kuala_Lumpur');

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$base = getenv('MYFKLAB_TEST_URL') ?: 'http://127.0.0.1:8011/index.php';
$out = $argv[1] ?? sys_get_temp_dir() . '/module4-browser-output';
@mkdir($out, 0777, true);
$browserPath = getenv('BROWSER_PATH') ?: (is_file('C:/Program Files/Google/Chrome/Application/chrome.exe')
    ? 'C:/Program Files/Google/Chrome/Application/chrome.exe' : 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe');

// A minimal WebSocket client for one DevTools page target.
final class DevTools
{
    private $socket;
    private int $id = 0;
    public array $events = [];

    public function __construct(string $url)
    {
        $parts = parse_url($url);
        $this->socket = stream_socket_client("tcp://{$parts['host']}:{$parts['port']}", $errno, $error, 10);
        if (!$this->socket) {
            throw new RuntimeException("DevTools connection failed: $error");
        }
        $key = base64_encode(random_bytes(16));
        fwrite($this->socket, "GET {$parts['path']} HTTP/1.1\r\nHost: {$parts['host']}:{$parts['port']}\r\nUpgrade: websocket\r\n"
            . "Connection: Upgrade\r\nSec-WebSocket-Key: $key\r\nSec-WebSocket-Version: 13\r\n\r\n");
        $response = '';
        while (!str_contains($response, "\r\n\r\n")) {
            $response .= fread($this->socket, 1);
        }
        if (!str_contains($response, ' 101 ')) {
            throw new RuntimeException('DevTools handshake failed');
        }
        stream_set_timeout($this->socket, 30);
    }

    private function send(string $text): void
    {
        $length = strlen($text);
        $header = chr(0x81) . match (true) {
            $length < 126 => chr(0x80 | $length),
            $length < 65536 => chr(0x80 | 126) . pack('n', $length),
            default => chr(0x80 | 127) . pack('J', $length),
        };
        $mask = random_bytes(4);
        $masked = '';
        for ($i = 0; $i < $length; $i++) {
            $masked .= $text[$i] ^ $mask[$i % 4];
        }
        fwrite($this->socket, $header . $mask . $masked);
    }

    private function exact(int $bytes): string
    {
        $data = '';
        while (strlen($data) < $bytes) {
            $chunk = fread($this->socket, $bytes - strlen($data));
            if ($chunk === '' || $chunk === false) {
                throw new RuntimeException('DevTools connection closed or timed out');
            }
            $data .= $chunk;
        }
        return $data;
    }

    private function receive(): array
    {
        $message = '';
        do {
            [$first, $second] = array_values(unpack('C2', $this->exact(2)));
            $length = $second & 0x7F;
            if ($length === 126) {
                $length = unpack('n', $this->exact(2))[1];
            } elseif ($length === 127) {
                $length = unpack('J', $this->exact(8))[1];
            }
            $message .= $length ? $this->exact($length) : '';
        } while (!($first & 0x80));
        return json_decode($message, true) ?? [];
    }

    public function call(string $method, array $params = []): array
    {
        $id = ++$this->id;
        $this->send(json_encode(['id' => $id, 'method' => $method, 'params' => (object) $params]));
        while (true) {
            $message = $this->receive();
            if (($message['id'] ?? null) === $id) {
                if (isset($message['error'])) {
                    throw new RuntimeException("$method: " . $message['error']['message']);
                }
                return $message['result'] ?? [];
            }
            if (isset($message['method'])) {
                $this->events[] = $message;
            }
        }
    }

    // Runs JavaScript in the page and returns its (JSON-compatible) value; promises are awaited.
    public function js(string $expression): mixed
    {
        $result = $this->call('Runtime.evaluate', ['expression' => $expression, 'awaitPromise' => true, 'returnByValue' => true]);
        if (isset($result['exceptionDetails'])) {
            throw new RuntimeException('Script error: ' . ($result['exceptionDetails']['exception']['description'] ?? $result['exceptionDetails']['text']));
        }
        return $result['result']['value'] ?? null;
    }

    public function wait(string $condition, float $seconds = 10): void
    {
        $until = microtime(true) + $seconds;
        while (microtime(true) < $until) {
            if ($this->js("Boolean($condition)")) {
                return;
            }
            usleep(150000);
        }
        throw new RuntimeException("Timed out waiting for: $condition");
    }

    public function open(string $url): void
    {
        $this->call('Page.navigate', ['url' => $url]);
        usleep(300000);
        $this->wait("document.readyState === 'complete' && location.href !== 'about:blank'");
        usleep(400000); // Deferred scripts and chart drawing.
    }

    public function screenshot(string $path): void
    {
        file_put_contents($path, base64_decode($this->call('Page.captureScreenshot', ['format' => 'png', 'captureBeyondViewport' => false])['data']));
    }

    // Console errors, uncaught exceptions and CSP reports collected since the last call.
    public function problems(): array
    {
        $this->js('1'); // Flushes pending events.
        $found = [];
        foreach ($this->events as $event) {
            $found[] = match ($event['method']) {
                'Runtime.exceptionThrown' => 'exception: ' . ($event['params']['exceptionDetails']['exception']['description'] ?? $event['params']['exceptionDetails']['text']),
                'Runtime.consoleAPICalled' => $event['params']['type'] === 'error' ? 'console: ' . json_encode(array_column($event['params']['args'], 'value')) : null,
                'Log.entryAdded' => $event['params']['entry']['level'] === 'error' && !str_contains($event['params']['entry']['url'] ?? '', 'favicon')
                    ? 'log: ' . $event['params']['entry']['text'] : null,
                default => null,
            };
        }
        $this->events = [];
        return array_values(array_filter($found));
    }
}

$results = [];
function check(string $id, string $title, callable $test): void
{
    global $results;
    try {
        $detail = $test();
        $results[] = [$id, $title, 'PASS', is_string($detail) ? $detail : ''];
    } catch (Throwable $failure) {
        $results[] = [$id, $title, 'FAIL', $failure->getMessage()];
    }
    $last = end($results);
    printf("%-4s %-5s %s%s\n", $last[0], $last[2], $last[1], $last[3] !== '' ? ' — ' . $last[3] : '');
}
function expect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Start the browser with a throwaway profile.
$profile = sys_get_temp_dir() . '/m4-browser-' . bin2hex(random_bytes(4));
$port = 9333;
$process = proc_open([$browserPath, '--headless=new', "--remote-debugging-port=$port", "--user-data-dir=$profile", '--no-first-run',
    '--no-default-browser-check', '--disable-gpu', '--window-size=1366,900', 'about:blank'], [['pipe', 'r'], ['file', 'NUL', 'w'], ['file', 'NUL', 'w']], $pipes);
$targets = null;
for ($i = 0; $i < 50 && !$targets; $i++) {
    usleep(200000);
    $targets = json_decode((string) @file_get_contents("http://127.0.0.1:$port/json/list"), true);
}
$page = null;
foreach ($targets ?? [] as $target) {
    if ($target['type'] === 'page') {
        $page = $target['webSocketDebuggerUrl'];
        break;
    }
}
if (!$page) {
    fwrite(STDERR, "BLOCKED: the browser did not start ($browserPath).\n");
    exit(3);
}
$tab = new DevTools($page);
foreach (['Page.enable', 'Runtime.enable', 'Log.enable'] as $domain) {
    $tab->call($domain);
}
$signIn = function (string $id) use ($tab, $base): void {
    $tab->call('Network.clearBrowserCookies');
    $tab->open($base . '?page=login');
    $tab->js("document.querySelector('#identifier').value = " . json_encode($id) . "; document.querySelector('#password').value = 'MyFKLab2026!';
        document.querySelector('.auth-submit').click(); true");
    $tab->wait("location.search.includes('page=dashboard') && document.readyState === 'complete'");
    usleep(400000);
};
$tab->call('Network.enable');
echo "Module 4 browser checks against $base with $browserPath\n";

check('B01', 'Staff dashboard draws the enforcement charts without errors', function () use ($tab, $signIn, $out): string {
    $signIn('FKST001');
    $tab->problems();
    $tab->open($GLOBALS['base'] . '?page=dashboard');
    $drawn = $tab->js("[...document.querySelectorAll('#penalty-reports-heading ~ * .chart-canvas, .chart-canvas')].filter(c => c.closest('section[aria-labelledby=\"penalty-reports-heading\"]')).map(c => c.dataset.chart + ':' + Boolean(c.querySelector('svg')))");
    expect($drawn === ['line:true', 'bar:true'], 'Charts: ' . json_encode($drawn));
    $rows = $tab->js("document.querySelectorAll('section[aria-labelledby=\"penalty-reports-heading\"] .card.mt-3 tbody tr').length");
    expect($rows > 0, 'The demerit table is empty');
    $tab->js("document.querySelector('#penalty-reports-heading').scrollIntoView(); true");
    $tab->screenshot("$out/b01-dashboard-enforcement.png");
    $problems = $tab->problems();
    expect(!$problems, implode('; ', $problems));
    return "line and bar charts drawn as SVG, $rows students listed, no console or CSP errors";
});
check('B02', 'Reports tab draws four charts and checks the period', function () use ($tab, $out): string {
    $tab->open($GLOBALS['base'] . '?page=penalties&view=reports');
    $charts = $tab->js("[...document.querySelectorAll('.chart-canvas, .month-chart')].map(c => (c.dataset.chart ?? 'months') + ':' + Boolean(c.querySelector('svg')))");
    expect(count($charts) === 4 && !in_array(false, array_map(fn ($c) => str_ends_with($c, 'true'), $charts), true), 'Charts: ' . json_encode($charts));
    $hiddenLists = $tab->js("[...document.querySelectorAll('.report-chart > ul')].every(list => list.hidden)");
    expect($hiddenLists === true, 'The no-script meter lists are still visible');
    $message = $tab->js("const from = document.querySelector('#report-from'), to = document.querySelector('#report-to');
        from.value = '2027-02-01'; to.value = '2027-01-01'; to.dispatchEvent(new Event('input', {bubbles: true})); to.validationMessage");
    expect(str_contains((string) $message, 'on or after'), 'No period message: ' . $message);
    $tab->screenshot("$out/b02-reports.png");
    $problems = $tab->problems();
    expect(!$problems, implode('; ', $problems));
    return 'charts ' . implode(', ', $charts) . '; reversed period refused before submit';
});
check('B03', 'Issue dialog: points preview, fine formatting and due-date hint', function () use ($tab, $out): string {
    $tab->open($GLOBALS['base'] . '?page=penalties&view=review');
    $opened = $tab->js("const button = document.querySelector('[data-dialog^=\"issue_penalty-\"]'); button.click();
        const dialog = document.getElementById(button.dataset.dialog); dialog.open");
    expect($opened === true, 'The issue dialog did not open');
    $preview = $tab->js("document.querySelector('dialog[open] .points-line').textContent.replace(/\\s+/g, ' ').trim()");
    expect(str_contains($preview, 'goes from'), 'No points preview: ' . $preview);
    $fine = $tab->js("const fine = document.querySelector('dialog[open] [data-money]'); fine.value = '12.5'; fine.dispatchEvent(new Event('blur')); fine.value");
    expect($fine === '12.50', "Fine shown as $fine");
    $bad = $tab->js("const fine2 = document.querySelector('dialog[open] [data-money]'); fine2.value = '1.234'; fine2.dispatchEvent(new Event('blur')); fine2.validationMessage");
    expect(str_contains((string) $bad, 'two decimal'), 'Three decimals accepted');
    $hint = $tab->js("document.querySelector('dialog[open] [id^=\"due-hint-\"]').textContent");
    expect(str_contains((string) $hint, 'in 14 days'), 'Due hint: ' . $hint);
    $past = $tab->js("const due = document.querySelector('dialog[open] [data-due-hint]'); due.value = '2020-01-01'; due.dispatchEvent(new Event('input')); due.validationMessage");
    expect(str_contains((string) $past, 'today or later'), 'Past due date accepted');
    $tab->js("const fine3 = document.querySelector('dialog[open] [data-money]'); fine3.value = '12.50'; fine3.dispatchEvent(new Event('blur'));
        const due2 = document.querySelector('dialog[open] [data-due-hint]'); due2.value = new Date(Date.now() + 14 * 864e5).toISOString().slice(0, 10); due2.dispatchEvent(new Event('input')); true");
    $tab->screenshot("$out/b03-issue-dialog.png");
    $closed = $tab->js("document.querySelector('dialog[open] .dialog-close').click(); !document.querySelector('dialog[open]')");
    expect($closed === true, 'The dialog did not close');
    $problems = $tab->problems();
    expect(!$problems, implode('; ', $problems));
    return "preview \"$preview\"; 12.5 → 12.50; 1.234 and a past date refused; hint \"$hint\"";
});
check('B04', 'Record form: character count and future-time check', function () use ($tab): string {
    $tab->open($GLOBALS['base'] . '?page=penalties&view=record');
    $count = $tab->js("const area = document.querySelector('#incident-description'); area.value = 'Food at bench'; area.dispatchEvent(new Event('input')); document.querySelector('#incident-description-count').textContent");
    expect($count === '1987 characters left.', "Counter: $count");
    $future = $tab->js("const time = document.querySelector('#occurred-at'); const d = new Date(Date.now() + 864e5);
        time.value = new Date(d - d.getTimezoneOffset() * 6e4).toISOString().slice(0, 16); time.dispatchEvent(new Event('input')); time.validationMessage");
    expect(str_contains((string) $future, 'not in the future'), 'Future time accepted');
    $problems = $tab->problems();
    expect(!$problems, implode('; ', $problems));
    return "\"$count\"; future time refused before submit";
});
check('B05', 'Search: a status choice submits, Clear shows every record, the incident search returns to its results', function () use ($tab, $out): string {
    $tab->open($GLOBALS['base'] . '?page=penalties&view=history&q=QA4003');
    $tab->js("const select = document.querySelector('#penalty-search-status'); select.value = 'VOID'; select.dispatchEvent(new Event('change')); true");
    $tab->wait("location.search.includes('status=VOID') && document.readyState === 'complete'");
    usleep(300000);
    $url = $tab->js('location.search');
    expect(str_contains($url, 'q=QA4003'), 'The keyword was lost: ' . $url);
    $summary = $tab->js("document.querySelector('.search-summary')?.textContent ?? ''");
    expect(str_contains($summary, 'matching'), 'No result summary');
    $tab->screenshot("$out/b05-search.png");
    $tab->js("document.querySelector('#penalty-search [data-clear-search]').click(); true");
    $tab->wait("!location.search.includes('status=VOID') && document.readyState === 'complete'");
    usleep(300000);
    expect($tab->js("!document.querySelector('.search-summary') && !document.querySelector('#penalty-search-q').value") === true, 'Clear left a filter');
    $tab->open($GLOBALS['base'] . '?page=penalties&view=record');
    $tab->js("const status = document.querySelector('#incident-search-status'); status.value = 'OPEN'; status.dispatchEvent(new Event('change')); true");
    $tab->wait("location.search.includes('status=OPEN') && document.readyState === 'complete'");
    usleep(500000);
    $top = $tab->js("Math.round(document.querySelector('#incidents').getBoundingClientRect().top)");
    expect($tab->js('location.hash') === '#incidents' && $top >= 0 && $top < 200, "The incident results are off screen ($top px)");
    $problems = $tab->problems();
    expect(!$problems, implode('; ', $problems));
    return "auto-submitted ($summary); Clear shows all; incident results in view";
});
check('B06', 'The receipt draws its QR code and offers PDF and QR downloads', function () use ($tab, $out): string {
    $tab->open($GLOBALS['base'] . '?page=penalties&view=history');
    $href = $tab->js("document.querySelector('td a.ref').getAttribute('href')");
    $tab->open($GLOBALS['base'] . substr($href, strlen('index.php')));
    $tab->wait("document.querySelector('.qr-canvas') && !document.querySelector('.qr-canvas').hidden");
    $canvas = $tab->js("const c = document.querySelector('.qr-canvas'); const px = c.getContext('2d').getImageData(0, 0, c.width, c.height).data;
        let dark = 0; for (let i = 0; i < px.length; i += 4) if (px[i] < 100) dark++; ({width: c.width, dark, target: c.dataset.qr})");
    expect($canvas['width'] > 100 && $canvas['dark'] > 1000, 'The QR code was not drawn: ' . json_encode($canvas));
    expect(str_contains($canvas['target'], 'page=penalty-pdf&reference=PN-') || str_contains($canvas['target'], 'reference=PEN-'), 'QR target ' . $canvas['target']);
    $buttons = $tab->js("[Boolean(document.querySelector('[data-qr-download]:not([hidden])')), document.querySelector('a[href*=\"download=1\"]')?.textContent.trim()]");
    expect($buttons[0] === true && $buttons[1] === 'Download PDF', 'Downloads missing: ' . json_encode($buttons));
    $tab->screenshot("$out/b06-receipt.png");
    $problems = $tab->problems();
    expect(!$problems, implode('; ', $problems));
    return "{$canvas['width']} px QR for {$canvas['target']}; Download QR and Download PDF shown";
});
check('B07', 'Narrow screen: history and student pages fit without sideways scrolling', function () use ($tab, $signIn, $out): string {
    $tab->call('Emulation.setDeviceMetricsOverride', ['width' => 390, 'height' => 844, 'deviceScaleFactor' => 1, 'mobile' => true]);
    // Page width, and the elements that stick out past the 390 px screen (ignoring scrollable containers and their content).
    $fit = "[document.documentElement.scrollWidth, [...document.querySelectorAll('body *')].filter(el => { const r = el.getBoundingClientRect();
        return r.width > 0 && r.right > 391 && !el.closest('dialog, .is-stackable thead') && getComputedStyle(el).position !== 'fixed'; })
        .slice(0, 5).map(el => el.tagName + '.' + el.className + ' ' + Math.round(el.getBoundingClientRect().right))]";
    try {
        $tab->open($GLOBALS['base'] . '?page=penalties&view=history');
        $staff = $tab->js($fit);
        $tab->screenshot("$out/b07-history-mobile.png");
        $signIn('QA4002');
        $tab->open($GLOBALS['base'] . '?page=penalties');
        $student = $tab->js($fit);
        $tab->screenshot("$out/b07-student-mobile.png");
        expect($staff[0] <= 390 && $student[0] <= 390, 'Overflow: staff ' . json_encode($staff) . ', student ' . json_encode($student));
        $problems = $tab->problems();
        expect(!$problems, implode('; ', $problems));
        return "page width at 390 px: staff {$staff[0]} px, student {$student[0]} px";
    } finally {
        $tab->call('Emulation.clearDeviceMetricsOverride');
    }
});
check('B08', 'A penalty form is sent once and its button is then disabled', function () use ($tab, $signIn): string {
    $signIn('FKST001');
    $tab->open($GLOBALS['base'] . '?page=penalties&view=record');
    $state = $tab->js("const form = document.querySelector('.record-form'); form.addEventListener('submit', (e) => e.preventDefault());
        document.querySelector('#incident-user').selectedIndex = 1; document.querySelector('#incident-description').value = 'QA browser double submit';
        form.requestSubmit(); form.requestSubmit(); [form.dataset.sending, form.querySelector('button[type=submit]').disabled]");
    expect($state === ['true', true], 'State: ' . json_encode($state));
    return 'second submission ignored; button disabled';
});

$tab->call('Browser.close');
proc_close($process);
$counts = array_count_values(array_column($results, 2));
printf("\n%d checks: %d PASS, %d FAIL\nScreenshots: %s\n", count($results), $counts['PASS'] ?? 0, $counts['FAIL'] ?? 0, $out);
if (isset($argv[2])) {
    $lines = ['# Module 4 browser checks', '', '- Run at: ' . date('Y-m-d H:i:s T'), "- Portal: $base", '- Browser: ' . basename($browserPath) . ' (headless, DevTools protocol)',
        sprintf('- %d checks: %d PASS, %d FAIL', count($results), $counts['PASS'] ?? 0, $counts['FAIL'] ?? 0), '', '| ID | Check | Result | Evidence |', '| --- | --- | --- | --- |'];
    foreach ($results as [$id, $title, $result, $detail]) {
        $lines[] = "| $id | $title | **$result** | " . str_replace('|', '\\|', $detail) . ' |';
    }
    file_put_contents($argv[2], implode("\n", $lines) . "\n");
}
exit(($counts['FAIL'] ?? 0) > 0 ? 1 : 0);
