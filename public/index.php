<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Kuala_Lumpur');
$app = dirname(__DIR__) . '/app';
require $app . '/database.php';
require $app . '/http.php';
require $app . '/auth.php';
require $app . '/accounts.php';
require $app . '/passwords.php';
require $app . '/modules/resources.php';
require $app . '/modules/reservations.php';
require $app . '/modules/borrowing.php';
require $app . '/modules/clearance.php';
require $app . '/modules/inventory.php';
require $app . '/modules/venues.php';
require $app . '/modules/penalties.php';
require $app . '/views/helpers.php';

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
start_portal_session();

$allRoles = array_keys(ROLES);
$routes = [
    'login' => ['Sign in', 'auth', []],
    'register' => ['Create a student account', 'auth', []],
    'forgot-password' => ['Forgot password', 'auth', []],
    'reset-password' => ['Choose a new password', 'auth', []],
    'dashboard' => ['Dashboard', 'dashboard', $allRoles],
    'profile' => ['My profile', 'profile', $allRoles],
    'accounts' => ['User accounts', 'accounts', ['SYSTEM_ADMIN']],
    'clearance' => ['Borrowing clearance', 'clearance', ['STUDENT', 'TECHNICAL_STAFF']],
    'spaces' => ['Lab reservations', 'spaces', [...BOOKERS, 'LAB_ADMIN']],
    'bookings' => ['Bookings', 'bookings', [...BOOKERS, 'LAB_ADMIN']],
    'venues' => ['Labs and spaces', 'venues', ['LAB_ADMIN']],
    'inventory' => ['Equipment inventory', 'inventory', ['TECHNICAL_STAFF', 'LAB_ADMIN', 'SYSTEM_ADMIN']],
    'asset' => ['Equipment details', 'asset', $allRoles],
    'equipment' => ['Equipment borrowing', 'equipment', ['STUDENT', 'TECHNICAL_STAFF']],
    'loans' => ['Borrowing records', 'loans', ['STUDENT', 'TECHNICAL_STAFF']],
    'borrowing-dashboard' => ['Borrowing dashboard', 'borrowing_dashboard', ['STUDENT']],
    'penalties' => ['Penalties', 'penalties', ['STUDENT', 'TECHNICAL_STAFF', 'SYSTEM_ADMIN', 'LAB_ADMIN']],
    'penalty-pdf' => ['Penalty document', '', ['STUDENT', ...PENALTY_STAFF]],
    'logout' => ['Sign out', '', $allRoles],
];

$page = input('page', $_GET) ?: 'dashboard';
$error = '';
$user = null;
$message = '';
$method = $_SERVER['REQUEST_METHOD'];
try {
    $user = signed_in_user();
    if (!$user && !in_array($page, ['login', 'register', 'forgot-password', 'reset-password'], true)) {
        if ($method === 'GET') {
            $reference = input('reference', $_GET);
            unset($_SESSION['qr_destination']);
            if (in_array($page, ['asset', 'bookings', 'loans', 'penalties', 'penalty-pdf'], true)
                && preg_match('/\A[A-Z0-9-]{1,64}\z/i', $reference)) {
                $_SESSION['qr_destination'] = ['page' => $page, 'reference' => $reference];
                if ($page === 'penalty-pdf' && input('download', $_GET) === '1') {
                    $_SESSION['qr_destination']['download'] = '1';
                }
            }
        }
        redirect('login');
    }
    if ($user && in_array($page, ['login', 'register', 'forgot-password'], true)) {
        redirect('dashboard');
    }
    if ($page === 'reset-password') {
        $user = null; // A reset link always opens as a sign-in page, even in a browser that is signed in.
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
    if ($page === 'penalty-pdf') {
        if ($method === 'POST') {
            throw new HttpError('This page does not accept form submissions.', 405);
        }
        require $app . '/modules/penalty_pdf.php';
        send_penalty_pdf($user, input('reference', $_GET), input('download', $_GET) === '1', $method === 'HEAD');
    }

    if ($method !== 'POST' && in_array($page, ['dashboard', 'equipment', 'loans', 'borrowing-dashboard', 'inventory', 'asset'], true)) {
        release_blocked_requests();
    }
    if ($method === 'POST') {
        verify_csrf();
        try {
            match ($page) {
                'login' => login(),
                'register' => create_account(null),
                'forgot-password' => request_password_reset(),
                'reset-password' => reset_password(),
                'logout' => logout(),
                'profile' => input('action') === 'change_password' ? change_password($user) : update_profile($user),
                'accounts' => match (input('action')) {
                    'create' => create_account($user),
                    'delete' => delete_account($user, (int) input('id', $_GET)),
                    'reset_link' => create_reset_link($user, (int) input('id', $_GET)),
                    'reject_reset' => reject_password_request($user, (int) input('id', $_GET)),
                    default => update_account($user, (int) input('id', $_GET)),
                },
                'spaces' => (function () use ($user): void {
                    require_role($user, BOOKERS);
                    save_booking($user);
                })(),
                'bookings' => update_booking_session($user),
                'clearance' => $user['role'] === 'STUDENT' ? submit_clearance($user)
                    : review_clearance($user, (int) input('id', $_GET)),
                'inventory' => manage_inventory($user),
                'venues' => manage_venues($user),
                'equipment' => (function () use ($user): void {
                    require_role($user, ['STUDENT']);
                    create_borrowing($user);
                })(),
                'loans' => (function () use ($user): void {
                    if ($user['role'] === 'STUDENT') {
                        match (input('action')) {
                            'delete_cancelled' => delete_cancelled_borrowing($user),
                            'update_purpose' => update_borrowing_purpose($user),
                            'cancel', '' => cancel_borrowing($user),
                            default => throw new FormError('This borrowing action is not available.'),
                        };
                    }
                    require_role($user, ['TECHNICAL_STAFF']);
                    manage_borrowing_record($user);
                })(),
                'penalties' => (function () use ($user): void {
                    require_role($user, PENALTY_STAFF);
                    manage_penalties($user);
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
