<?php
declare(strict_types=1);

class FormError extends RuntimeException
{
}

class HttpError extends RuntimeException
{
}

function page_url(string $page, array $params = []): string
{
    return 'index.php?' . http_build_query(['page' => $page] + $params);
}

function redirect(string $page, array $params = []): never
{
    header('Location: ' . page_url($page, $params), true, 303);
    exit;
}

function input(string $key, ?array $source = null): string
{
    $value = ($source ?? $_POST)[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function password_input(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function field(string $key, string $label, int $max, bool $required = true, ?array $source = null): ?string
{
    $value = input($key, $source);
    if (($required && $value === '') || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $max) {
        throw new FormError($label . ' must be ' . ($required ? 'between 1 and ' : 'at most ') . $max . ' characters.');
    }
    return $value === '' ? null : $value;
}

function choice(string $key, array $allowed): string
{
    $value = input($key);
    if (!in_array($value, $allowed, true)) {
        throw new FormError('Select a valid option.');
    }
    return $value;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function verify_csrf(): void
{
    $token = $_SESSION['csrf'] ?? '';
    if ($token === '' || !hash_equals($token, input('csrf'))) {
        throw new HttpError('This form expired. Go back and reload the page before trying again.', 403);
    }
}

function set_flash(string $message): void
{
    $_SESSION['flash'] = $message;
}

function take_flash(): string
{
    $message = $_SESSION['flash'] ?? '';
    unset($_SESSION['flash']);
    return $message;
}
