<?php
declare(strict_types=1);

// Module 1: borrowing clearance documents (FR104).
const CLEARANCE_FILE_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];
const CLEARANCE_MAX_BYTES = 5 * 1024 * 1024;
const CLEARANCE_DOCUMENTS = ['id' => ['student_id_document', 'Student ID card'], 'enrolment' => ['enrolment_document', 'Course enrolment verification']];

function private_storage(): string
{
    $config = require dirname(__DIR__) . '/config.php';
    return rtrim(str_replace('\\', '/', $config['storage']), '/');
}

// Validates one uploaded file and returns its detected extension. Nothing is stored here.
function checked_upload(string $field, string $label): array
{
    $file = $_FILES[$field] ?? null;
    if (!is_array($file) || !is_int($file['error'] ?? null) || !is_string($file['tmp_name'] ?? null)) {
        throw new FormError('Choose one file for ' . $label . '.');
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        throw new FormError('Choose a file for ' . $label . '.');
    }
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > CLEARANCE_MAX_BYTES) {
        throw new FormError($label . ' must be 5 MB or smaller.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] < 1) {
        throw new FormError($label . ' could not be uploaded. Try again.');
    }
    $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    $extension = $extension === 'jpeg' ? 'jpg' : $extension;
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $expected = CLEARANCE_FILE_TYPES[$mime] ?? null;
    $head = (string) file_get_contents($file['tmp_name'], false, null, 0, 8);
    $content = match ($expected) {
        'pdf' => str_starts_with($head, '%PDF-'),
        'jpg' => (getimagesize($file['tmp_name'])[2] ?? 0) === IMAGETYPE_JPEG,
        'png' => (getimagesize($file['tmp_name'])[2] ?? 0) === IMAGETYPE_PNG,
        default => false,
    };
    if (!$expected || $expected !== $extension || !$content) {
        throw new FormError($label . ' must be a PDF, JPG or PNG file whose name matches its content.');
    }
    return [$file['tmp_name'], $expected];
}

function submit_clearance(array $user): void
{
    require_role($user, ['STUDENT']);
    $uploads = [checked_upload('student_id_document', 'Student ID card'),
        checked_upload('enrolment_document', 'Course enrolment verification')];
    $directory = private_storage() . '/clearance';
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        throw new RuntimeException('The private document folder could not be created.');
    }
    $keys = [];
    try {
        foreach ($uploads as [$temporary, $extension]) {
            $key = 'clearance/' . bin2hex(random_bytes(16)) . '.' . $extension;
            if (!move_uploaded_file($temporary, private_storage() . '/' . $key)) {
                throw new RuntimeException('An uploaded document could not be stored.');
            }
            $keys[] = $key;
        }
        transaction(function () use ($user, $keys): void {
            locked_user($user);
            $latest = latest_clearance((int) $user['user_id']);
            if ($latest && in_array($latest['status'], ['PENDING', 'APPROVED'], true)) {
                throw new FormError($latest['status'] === 'PENDING'
                    ? 'Your documents are already awaiting review.' : 'Your borrowing clearance is already approved.');
            }
            query('INSERT INTO borrowing_clearances (student_id, student_id_document, enrolment_document) VALUES (?,?,?)',
                [$user['user_id'], ...$keys]);
            $id = (int) db()->lastInsertId();
            audit((int) $user['user_id'], 'borrowing_clearances', $id, 'SUBMIT_CLEARANCE',
                $latest ? 'Student resubmitted clearance documents after a ' . strtolower($latest['status']) . ' decision.'
                    : 'Student submitted clearance documents.');
        });
    } catch (Throwable $error) {
        foreach ($keys as $key) {
            @unlink(private_storage() . '/' . $key);
        }
        throw $error;
    }
    set_flash('Your documents were submitted. Lab Technical Staff will review them.');
    redirect('clearance');
}

function review_clearance(array $staff, int $id): void
{
    require_role($staff, ['TECHNICAL_STAFF']);
    $action = choice('decision', ['approve', 'reject', 'revoke']);
    $note = field('review_note', 'Review note', 500, $action !== 'approve');
    [$from, $to, $verb] = match ($action) {
        'approve' => ['PENDING', 'APPROVED', 'approved'],
        'reject' => ['PENDING', 'REJECTED', 'rejected'],
        'revoke' => ['APPROVED', 'REVOKED', 'revoked'],
    };
    transaction(function () use ($staff, $id, $action, $note, $from, $to): void {
        locked_user($staff);
        $record = query('SELECT clearance_id, student_id, status FROM borrowing_clearances WHERE clearance_id = ? FOR UPDATE', [$id])->fetch();
        if (!$record) {
            throw new HttpError('This clearance submission could not be found.', 404);
        }
        if ($record['status'] !== $from) {
            throw new FormError($action === 'revoke' ? 'Only an approved clearance can be revoked.'
                : 'This submission has already been reviewed.');
        }
        if ($action === 'revoke' && (int) latest_clearance((int) $record['student_id'])['clearance_id'] !== $id) {
            throw new FormError('Only the student\'s latest submission can be revoked.');
        }
        query('UPDATE borrowing_clearances SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ?
            WHERE clearance_id = ? AND status = ?', [$to, $staff['user_id'], $note, $id, $from]);
        audit((int) $staff['user_id'], 'borrowing_clearances', $id, strtoupper($action) . '_CLEARANCE',
            ucfirst($to === 'APPROVED' ? 'approved' : strtolower($to)) . ($note ? ': ' . $note : '.'));
    });
    set_flash('Clearance ' . $verb . '.');
    redirect('clearance', ['id' => $id]);
}

// Streams one private document after an ownership or role check. Paths are never shown to users.
function send_clearance_document(array $user, int $id, string $kind): never
{
    if (!isset(CLEARANCE_DOCUMENTS[$kind])) {
        throw new HttpError('This document could not be found.', 404);
    }
    $record = query('SELECT student_id, student_id_document, enrolment_document FROM borrowing_clearances WHERE clearance_id = ?', [$id])->fetch();
    $allowed = $record && ($user['role'] === 'TECHNICAL_STAFF'
        || ($user['role'] === 'STUDENT' && (int) $record['student_id'] === (int) $user['user_id']));
    if (!$allowed) {
        throw new HttpError('This document could not be found.', 404);
    }
    $key = $record[CLEARANCE_DOCUMENTS[$kind][0]];
    $root = realpath(private_storage());
    $path = preg_match('#^clearance/[a-f0-9]{32}\.(pdf|jpg|png)$#D', $key, $match) && $root ? realpath($root . '/' . $key) : false;
    if (!$path || !str_starts_with(str_replace('\\', '/', $path), str_replace('\\', '/', $root) . '/') || !is_file($path)) {
        throw new HttpError('The stored file for this document is not available. Ask the student to resubmit.', 404);
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header_remove('Content-Security-Policy');
    header('Content-Type: ' . array_search($match[1], CLEARANCE_FILE_TYPES, true));
    header('Content-Length: ' . filesize($path));
    header('Content-Disposition: inline; filename="' . $kind . '-' . $id . '.' . $match[1] . '"');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; object-src 'self'; frame-ancestors 'none'");
    readfile($path);
    exit;
}

function clearance_history(int $id): array
{
    return query("SELECT a.action, a.description, a.created_at, u.full_name FROM audit_logs a
        LEFT JOIN users u ON u.user_id = a.user_id WHERE a.table_name = 'borrowing_clearances' AND a.record_id = ?
        ORDER BY a.created_at, a.audit_id", [$id])->fetchAll();
}
