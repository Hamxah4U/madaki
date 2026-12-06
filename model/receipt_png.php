<?php
/**
 * Public, signed link to a receipt IMAGE:  /model/receipt_png.php?id=..&tid=..&k=<token>
 * Used for the "send manually" fallback and for sharing/downloading the image.
 */
require_once __DIR__ . '/receipt_helper.php';
require_once __DIR__ . '/Database.php';
if (!isset($db) && class_exists('Database')) $db = new Database();

$id  = (int)($_GET['id']  ?? 0);
$tid = (int)($_GET['tid'] ?? 0);

if ($id <= 0 || $tid <= 0 || !receipt_token_valid($id, $tid, $_GET['k'] ?? null)) {
    http_response_code(403);
    exit('Invalid or expired receipt link.');
}

$r = get_receipt_data($db->conn, $id, $tid);
if (!$r) {
    http_response_code(404);
    exit('Receipt not found.');
}

try {
    $png = render_receipt_png($r);
} catch (Throwable $e) {
    error_log('receipt_png: ' . $e->getMessage());
    http_response_code(500);
    exit('Could not create the receipt image.');
}

header('Content-Type: image/png');
header('Content-Length: ' . strlen($png));
header('Content-Disposition: inline; filename="' . receipt_png_filename($r) . '"');
header('Cache-Control: private, max-age=300');
echo $png;
