<?php
/**
 * Sends ONE receipt to the customer on WhatsApp as a PNG image.
 * Called by the green "WhatsApp" button in transportationexp.view.php.
 * POST: id (transportation_expenses.id), tid (transportation.id)
 */
header('Content-Type: application/json; charset=utf-8');

if (session_status() === PHP_SESSION_NONE) session_start();
$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['Admin', 'Agent'], true)) {
    http_response_code(403);
    echo json_encode(['status' => false, 'message' => 'Not allowed.']);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => false, 'message' => 'POST only.']);
    exit;
}

require_once __DIR__ . '/receipt_helper.php';
require_once __DIR__ . '/Database.php';
// Same $db object the rest of the app uses (->conn is the PDO connection).
if (!isset($db) && class_exists('Database')) $db = new Database();

$id  = (int)($_POST['id']  ?? 0);
$tid = (int)($_POST['tid'] ?? 0);
if ($id <= 0 || $tid <= 0) {
    echo json_encode(['status' => false, 'message' => 'Missing receipt id.']);
    exit;
}

try {
    $r = get_receipt_data($db->conn, $id, $tid);
    if (!$r) {
        echo json_encode(['status' => false, 'message' => 'Receipt record not found.']);
        exit;
    }

    $res = wa_send_receipt_png($r, (string)$r['phone']);

    if (function_exists('logUserActivity')) {
        logUserActivity('WHATSAPP', 'transportation_expenses table',
            ($res['ok'] ? 'Sent' : 'Failed to send') . " receipt image {$r['receipt_no']} to {$r['customer']}.");
    }

    echo json_encode([
        'status'  => $res['ok'],
        'message' => $res['message'],
        'mode'    => $res['mode'],
        'wa_link' => $res['wa_link'],
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('send_receipt_whatsapp: ' . $e->getMessage());
    echo json_encode(['status' => false, 'message' => 'Server error while sending the receipt.']);
}
