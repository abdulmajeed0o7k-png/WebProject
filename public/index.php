<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kuala_Lumpur');
$app = dirname(__DIR__) . '/app';
require $app . '/database.php';
require $app . '/http.php';
require $app . '/auth.php';
require $app . '/accounts.php';
require $app . '/modules/resources.php';
require $app . '/modules/reservations.php';
require $app . '/modules/borrowing.php';
require $app . '/modules/penalties.php';
require $app . '/views/helpers.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
start_portal_session();

$allRoles = array_keys(ROLES);
$routes = [
    'login' => ['Sign in', 'auth', []],
    'register' => ['Create a student account', 'auth', []],
    'dashboard' => ['Dashboard', 'dashboard', $allRoles],
    'profile' => ['My profile', 'profile', $allRoles],
    'accounts' => ['User accounts', 'accounts', ['SYSTEM_ADMIN']],
    'clearance' => ['Borrowing clearance', 'clearance', ['STUDENT', 'TECHNICAL_STAFF']],
    'spaces' => ['Lab reservations', 'spaces', [...BOOKERS, 'LAB_ADMIN']],
    'bookings' => ['Bookings', 'bookings', [...BOOKERS, 'LAB_ADMIN']],
    'equipment' => ['Equipment borrowing', 'equipment', ['STUDENT', 'TECHNICAL_STAFF']],
    'loans' => ['Borrowing records', 'loans', ['STUDENT', 'TECHNICAL_STAFF']],
    'penalties' => ['Penalties', 'penalties', ['STUDENT', 'TECHNICAL_STAFF', 'SYSTEM_ADMIN', 'LAB_ADMIN']],
    'logout' => ['Sign out', '', $allRoles],
];

$page = input('page', $_GET) ?: 'dashboard';
$error = '';
$user = null;
$message = '';
$method = $_SERVER['REQUEST_METHOD'];
try {
    $user = signed_in_user();
    if (!$user && !in_array($page, ['login', 'register'], true)) {
        redirect('login');
    }
    if ($user && in_array($page, ['login', 'register'], true)) {
        redirect('dashboard');
    }
    if (!isset($routes[$page])) {
        throw new HttpError('This page could not be found.', 404);
    }
    [$title, $view, $access] = $routes[$page];
    if ($access) {
        require_role($user, $access);
    }
    if (!in_array($method, ['GET', 'HEAD', 'POST'], true) || ($page === 'logout' && $method !== 'POST')) {
        throw new HttpError('This page does not support that request method.', 405);
    }

    if ($method === 'POST') {
        verify_csrf();
        try {
            match ($page) {
                'login' => login(),
                'register' => create_account(null),
                'logout' => logout(),
                'profile' => update_profile($user),
                'accounts' => input('action') === 'create' ? create_account($user)
                    : update_account($user, (int) input('id', $_GET)),
                'spaces' => (function () use ($user): void {
                    require_role($user, BOOKERS);
                    save_booking($user);
                })(),
                'bookings' => (function () use ($user): void {
                    require_role($user, BOOKERS);
                    update_booking_session($user);
                })(),
                'equipment' => (function () use ($user): void {
                    require_role($user, ['STUDENT']);
                    create_borrowing($user);
                })(),
                'loans' => (function () use ($user): void {
                    require_role($user, ['STUDENT']);
                    cancel_borrowing($user);
                })(),
                'penalties' => (function () use ($user): void {
                    require_role($user, PENALTY_STAFF);
                    match (input('action', $_GET)) {
                        'record' => record_violation($user),
                        'issue' => issue_penalty($user, requested_incident_id()),
                        'payment' => record_payment($user, requested_penalty_id()),
                        'dismiss' => dismiss_incident($user, requested_incident_id()),
                        'void' => void_penalty($user, requested_penalty_id()),
                        default => throw new HttpError('This penalty action could not be found.', 404),
                    };
                })(),
                default => throw new HttpError('This page does not accept form submissions.', 405),
            };
        } catch (FormError $formError) {
            $error = $formError->getMessage();
            if (http_response_code() !== 429) {
                http_response_code(422);
            }
        }
    }

    $message = take_flash();
    ob_start();
    try {
        require $app . '/views/' . $view . '.php';
        $content = ob_get_clean();
    } catch (Throwable $e) {
        ob_end_clean();
        throw $e;
    }
} catch (Throwable $errorCaught) {
    if ($errorCaught instanceof HttpError) {
        http_response_code($errorCaught->getCode());
        $title = match ($errorCaught->getCode()) {
            403 => 'Access unavailable',
            404 => 'Page unavailable',
            default => 'Request unavailable',
        };
        $notice = $errorCaught->getMessage();
    } else {
        error_log((string) $errorCaught);
        http_response_code($errorCaught instanceof PDOException ? 503 : 500);
        $title = 'MyFKLab is unavailable';
        $notice = $errorCaught instanceof PDOException
            ? 'Check that MySQL is running in XAMPP and that the MyFKLab database is configured.'
            : 'The portal could not process this request. Please try again.';
    }
    $content = '<section class="panel error-page"><h1>' . e($title) . '</h1><p>' . e($notice)
        . '</p><a class="button" href="' . e(page_url($user ? 'dashboard' : 'login')) . '">Return to the portal</a></section>';
}
require $app . '/views/layout.php';
