<?php
declare(strict_types=1);

require_once __DIR__ . '/../../config/config.php';

$isAjax = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest'
    || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

/** Send a clean JSON response for notification AJAX requests. */
function notification_json_response(int $status, array $payload): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    if ($isAjax) {
        notification_json_response(405, ['success' => false, 'message' => 'Invalid request method.']);
    }
    redirect('student/applications/my_applications.php');
}

// Do not use require_student() for AJAX: it redirects unauthenticated requests to an HTML login page.
$me = current_student();
if (!$me) {
    if ($isAjax) {
        notification_json_response(401, ['success' => false, 'message' => 'Your session has expired. Please log in again.']);
    }
    flash('warning', 'Please log in to continue.');
    redirect('student/account/auth.php?tab=login');
}

if ((int)($me['must_change_password'] ?? 0) === 1) {
    if ($isAjax) {
        notification_json_response(403, ['success' => false, 'message' => 'Please change your password before continuing.']);
    }
    flash('warning', 'For security, please change your temporary password before continuing.');
    redirect('student/account/profile.php');
}

// Validate CSRF here so AJAX receives JSON rather than csrf_check()'s plain-text/HTML response.
$sentToken = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
$sessionToken = $_SESSION['csrf'] ?? '';
if (!is_string($sentToken) || !is_string($sessionToken) || $sessionToken === '' || !hash_equals($sessionToken, $sentToken)) {
    if ($isAjax) {
        notification_json_response(400, ['success' => false, 'message' => 'Your page security token expired. Refresh the page and try again.']);
    }
    http_response_code(400);
    exit('Invalid or expired form. Please go back, refresh the page and try again.');
}

$action = (string)($_POST['action'] ?? 'mark_read');
try {
    if ($action === 'clear_all') {
        // Restrict deletion to the currently authenticated student's notifications.
        $st = db()->prepare('DELETE FROM notifications WHERE student_id = ?');
        $st->execute([(int)$me['id']]);
        $affected = $st->rowCount();
    } elseif ($action === 'mark_read') {
        $st = db()->prepare('UPDATE notifications SET is_read = 1 WHERE student_id = ? AND is_read = 0');
        $st->execute([(int)$me['id']]);
        $affected = $st->rowCount();
    } else {
        if ($isAjax) {
            notification_json_response(400, ['success' => false, 'message' => 'Unknown notification action.']);
        }
        flash('danger', 'Invalid notification action.');
        redirect('student/applications/my_applications.php');
    }

    if ($isAjax) {
        notification_json_response(200, ['success' => true, 'action' => $action, 'affected' => $affected]);
    }
} catch (Throwable $ex) {
    error_log('VeriScholar notification action failed: ' . $ex->getMessage());
    if ($isAjax) {
        notification_json_response(500, ['success' => false, 'message' => 'Could not update notifications. Please try again.']);
    }
    flash('danger', 'Could not update notifications. Please try again.');
}

redirect('student/applications/my_applications.php');
