<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require dirname(__DIR__) . '/app/database.php';
require dirname(__DIR__) . '/app/http.php';
require dirname(__DIR__) . '/app/accounts.php';

function prompt(string $label): string
{
    fwrite(STDOUT, $label . ' > ');
    $value = fgets(STDIN);
    if ($value === false) {
        throw new FormError('Account creation cancelled.');
    }
    return rtrim($value, "\r\n");
}

try {
    $details = account_fields([
        'university_id' => prompt('University ID'),
        'full_name' => prompt('Full name'),
        'email' => prompt('Email address'),
    ]);
    $hash = account_password_hash(prompt('Password (visible while typing)'), prompt('Confirm password'));
    transaction(function () use ($details, $hash): void {
        query("INSERT INTO users (university_id, full_name, email, password_hash, role, account_status, approved_at)
            VALUES (?, ?, ?, ?, 'SYSTEM_ADMIN', 'ACTIVE', NOW())", [...$details, $hash]);
        audit(null, 'users', (int) db()->lastInsertId(), 'CREATE_ACCOUNT', 'System Administrator created from the local command line.');
    });
    fwrite(STDOUT, "System Administrator created.\n");
} catch (FormError $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} catch (PDOException $error) {
    fwrite(STDERR, (is_duplicate($error)
        ? 'This university ID or email already has an account.'
        : 'Check your database connection and schema import.') . PHP_EOL);
    exit(1);
}
