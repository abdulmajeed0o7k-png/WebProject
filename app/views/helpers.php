<?php
declare(strict_types=1);

function e(mixed $value): string
{
    return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function icon(string $name, int $size = 20): string
{
    $shapes = [
        'logo' => '<path d="M4 19V8l8-4 8 4v11H4Z"/><path d="M9 19v-6h6v6M9 9h6"/>',
        'dashboard' => '<rect x="3.5" y="3.5" width="7" height="7" rx="1.2"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.2"/><rect x="3.5" y="13.5" width="7" height="7" rx="1.2"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.2"/>',
        'calendar' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 15h2m4 0h2m-8 3h2"/>',
        'flask' => '<path d="M9 3h6m-5 0v7l-6 9a1 1 0 0 0 .8 1.5h14.4A1 1 0 0 0 20 19l-6-9V3M7 15h10"/>',
        'box' => '<path d="m12 3 9 5v8l-9 5-9-5V8l9-5Zm-9 5 9 5 9-5m-9 5v8m-4.5-15.5 9 5"/>',
        'shield' => '<path d="M12 22s7-3.5 7-10V5l-7-3-7 3v7c0 6.5 7 10 7 10Z"/><path d="m9 12 2 2 4-4"/>',
        'user' => '<circle cx="12" cy="8" r="3.5"/><path d="M5 20v-1a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v1"/>',
        'users' => '<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2m1-15a3 3 0 0 1 0 6m5 9v-2a4 4 0 0 0-3-3.9"/>',
        'logout' => '<path d="M10 17l5-5-5-5m5 5H3m9-8h7a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-7"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'pin' => '<path d="M20 10c0 5-8 10-8 10S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.4"/>',
        'monitor' => '<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8m-4-4v4"/>',
        'chevron' => '<path d="m9 18 6-6-6-6"/>',
        'down' => '<path d="m6 9 6 6 6-6"/>',
        'eye' => '<path d="M2.5 12S6 6 12 6s9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6Z"/><circle cx="12" cy="12" r="2.5"/>',
        'eye-off' => '<path d="m3 3 18 18M9.8 6.3A9 9 0 0 1 12 6c6 0 9.5 6 9.5 6a14 14 0 0 1-2.3 2.8m-2.6 2.1A9.7 9.7 0 0 1 12 18c-6 0-9.5-6-9.5-6a14 14 0 0 1 3-3.4"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'lock' => '<rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>',
        'list' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 8h6m-6 4h6m-6 4h4"/>',
        'chart' => '<path d="M4 4v16h16M8 16v-4m5 4V8m5 8v-6"/>',
        'help' => '<circle cx="12" cy="12" r="9"/><path d="M9 9a3 3 0 1 1 4.7 2.5c-1.1.8-1.7 1.1-1.7 2.5m0 3h.01"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'alert' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 4h.01"/>',
    ];
    return '<svg aria-hidden="true" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . $shapes[$name] . '</svg>';
}

function csrf_field(): void
{
    echo '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function label(string $status): string
{
    return match ($status) {
        'ACTIVE' => 'Active',
        'CHECKED_IN' => 'Checked in',
        'LATE_RETURN' => 'Late return',
        'POLICY_BREACH' => 'Lab policy breach',
        'DAMAGE_LOSS' => 'Damage or loss',
        'BORROWING' => 'Borrowing restriction',
        'BORROWING_AND_BOOKING' => 'Borrowing and booking restriction',
        'ALL_LAB' => 'All lab privileges restricted',
        'FACULTY_REVIEW' => 'Faculty review',
        default => ucfirst(strtolower(str_replace('_', ' ', $status))),
    };
}

function badge(string $status, ?string $text = null): string
{
    $class = match ($status) {
        'ACTIVE', 'APPROVED', 'AVAILABLE', 'SERVICEABLE', 'PAID', 'COMPLETED' => 'green',
        'PENDING', 'WARNING', 'MAINTENANCE', 'OPEN', 'ISSUED' => 'amber',
        'REJECTED', 'MISSING', 'REVOKED', 'OVERDUE', 'BORROWING', 'BORROWING_AND_BOOKING', 'ALL_LAB' => 'red',
        'CONFIRMED', 'CHECKED_IN' => 'blue',
        default => 'neutral',
    };
    return '<span class="badge badge-' . $class . '">' . e($text ?? label($status)) . '</span>';
}

function date_label(?string $date, string $format = 'd M Y, g:i A'): string
{
    return $date ? (new DateTimeImmutable($date))->format($format) : '—';
}

function money(int|float|string $amount): string
{
    return 'RM ' . number_format((float) $amount, 2);
}

function initials(string $name): string
{
    $words = preg_split('/\s+/u', trim($name));
    return mb_strtoupper(mb_substr($words[0], 0, 1) . mb_substr($words[1] ?? '', 0, 1));
}

function empty_state(string $message): void
{
    echo '<p class="empty">' . e($message) . '</p>';
}

function password_field(string $name, string $label, string $autocomplete, string $placeholder = ''): void
{
    ?>
    <label for="<?= e($name) ?>"><?= e($label) ?></label>
    <div class="password-field">
        <input type="password" id="<?= e($name) ?>" name="<?= e($name) ?>" autocomplete="<?= e($autocomplete) ?>"
            placeholder="<?= e($placeholder) ?>" maxlength="72" required>
        <button type="button" class="icon-button password-toggle" aria-label="Show password" aria-controls="<?= e($name) ?>">
            <span class="show-password"><?= icon('eye', 19) ?></span>
            <span class="hide-password" hidden><?= icon('eye-off', 19) ?></span>
        </button>
    </div>
    <?php
}

function page_heading(string $title, string $subtitle, ?string $link = null, ?string $action = null): void
{
    ?>
    <div class="page-heading">
        <div><h1><?= e($title) ?></h1><p><?= e($subtitle) ?></p></div>
        <?php if ($link !== null): ?><a class="button" href="<?= e($link) ?>"><?= e($action) ?></a><?php endif ?>
    </div>
    <?php
}

function stat_card(string $label, string|int $value, string $description, string $symbol, string $color): void
{
    ?>
    <article class="stat-card">
        <span class="tile-icon tile-<?= e($color) ?>"><?= icon($symbol, 20) ?></span>
        <div><h3><?= e($label) ?></h3><strong><?= e($value) ?></strong><p><?= e($description) ?></p></div>
    </article>
    <?php
}

// A scannable QR code for a permission-checked page. public/assets/qr.js draws it with the bundled generator.
function qr_code(string $url, string $reference, string $caption): void
{
    ?>
    <figure class="qr-card">
        <canvas class="qr-canvas" data-qr="<?= e($url) ?>" hidden role="img" aria-label="<?= e('QR code for ' . $reference) ?>"></canvas>
        <figcaption><strong class="qr-reference"><?= e($reference) ?></strong><span><?= e($caption) ?></span></figcaption>
    </figure>
    <script type="module" src="assets/qr.js"></script>
    <?php
}

function qr_scan_controls(string $prefix): void
{
    ?>
    <button type="button" class="button button-secondary" data-scan="<?= e($prefix) ?>">Scan with camera</button>
    <button type="button" class="button button-secondary" data-stop-scan hidden>Stop camera</button>
    <p class="scan-status" role="status"></p>
    <video class="scan-video" hidden autoplay muted playsinline aria-label="QR camera preview"></video>
    <script defer src="assets/vendor/jsQR.js"></script>
    <script defer src="assets/scan.js"></script>
    <?php
}

// A bar chart drawn with meter elements (allowed by the page's content security policy) plus its data table.
function report_chart(string $title, string $description, array $rows, string $valueLabel, string $empty, ?callable $format = null): void
{
    $format ??= fn ($value): string => (string) $value;
    $max = $rows ? max(array_map('floatval', $rows)) : 0;
    ?>
    <section class="panel panel-padding report-chart">
        <h3><?= e($title) ?></h3>
        <p><?= e($description) ?></p>
        <?php if (!$rows || $max <= 0): ?>
            <?php empty_state($empty); ?>
        <?php else: ?>
            <ul>
                <?php foreach ($rows as $name => $value): ?>
                    <li><span><?= e($name) ?></span><strong><?= e($format($value)) ?></strong>
                        <meter min="0" max="<?= e($max) ?>" value="<?= e($value) ?>" aria-label="<?= e($name . ': ' . $format($value)) ?>"></meter></li>
                <?php endforeach ?>
            </ul>
            <details><summary>Data table</summary>
                <table><thead><tr><th scope="col"><?= e($title) ?></th><th scope="col"><?= e($valueLabel) ?></th></tr></thead>
                    <tbody><?php foreach ($rows as $name => $value): ?><tr><td><?= e($name) ?></td><td><?= e($format($value)) ?></td></tr><?php endforeach ?></tbody>
                </table>
            </details>
        <?php endif ?>
    </section>
    <?php
}
