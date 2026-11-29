<?php
// Buyer attachment access: list and stream only files belonging to an owned, non-archived PR.
ob_start();
require_once __DIR__ . '/buyer-po-common.php';

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        buyerPoJson(405, ['success'=>false, 'message'=>'GET required.']);
    }
    if (empty($_SESSION['user_id'])) {
        buyerPoJson(401, ['success'=>false, 'message'=>'Please sign in as Buyer.']);
    }
    $buyer = buyerPoIdentity($conn);
    $buyerId = (int) $buyer['id'];
    $owned = "pr.created_by = ? AND NOT EXISTS (SELECT 1 FROM procurement_audit_logs AS archived WHERE archived.reference_number = (pr.pr_number COLLATE utf8mb4_unicode_ci) AND archived.action_name = 'PR Archived')";
    if (!isset($_GET['id'])) {
        $number = trim((string) ($_GET['pr_number'] ?? ''));
        if ($number === '' || strlen($number) > 50) buyerPoJson(400, ['success'=>false, 'message'=>'Valid PR number required.']);
        $stmt = $conn->prepare("SELECT pr.id FROM purchase_requisitions pr WHERE $owned AND pr.pr_number = ? LIMIT 1");
        $stmt->bind_param('is', $buyerId, $number);
        $stmt->execute(); $pr = $stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$pr) buyerPoJson(404, ['success'=>false, 'message'=>'Purchase Request not found.']);
        $prId = (int) $pr['id'];
        $stmt = $conn->prepare('SELECT id, original_name AS name, mime_type, file_size FROM purchase_requisition_attachments WHERE pr_id = ? ORDER BY id');
        $stmt->bind_param('i', $prId); $stmt->execute();
        $files = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
        buyerPoJson(200, ['success'=>true, 'attachments'=>$files]);
    }
    $id = filter_var($_GET['id'], FILTER_VALIDATE_INT);
    if (!$id || $id < 1) buyerPoJson(400, ['success'=>false, 'message'=>'Valid attachment ID required.']);
    $stmt = $conn->prepare("SELECT a.original_name, a.stored_name FROM purchase_requisition_attachments a JOIN purchase_requisitions pr ON pr.id = a.pr_id WHERE $owned AND a.id = ? LIMIT 1");
    $stmt->bind_param('ii', $buyerId, $id); $stmt->execute();
    $file = $stmt->get_result()->fetch_assoc(); $stmt->close();
    if (!$file) buyerPoJson(404, ['success'=>false, 'message'=>'Attachment not found.']);
    $stored = (string) $file['stored_name'];
    if (!preg_match('/\A[a-f0-9]{32}\.[a-z0-9]{1,10}\z/i', $stored)) buyerPoJson(404, ['success'=>false, 'message'=>'Attachment unavailable.']);
    $dir = realpath(dirname(__DIR__) . '/uploads/purchase-requests');
    $path = $dir === false ? false : realpath($dir . DIRECTORY_SEPARATOR . $stored);
    if ($path === false || dirname($path) !== $dir || !is_file($path) || !is_readable($path)) buyerPoJson(404, ['success'=>false, 'message'=>'Attachment file is missing from the server.']);
    $name = basename(str_replace('\\', '/', (string) $file['original_name']));
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $allowed = ['png'=>'image/png', 'jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'pdf'=>'application/pdf'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $safe = isset($allowed[$ext]) && $allowed[$ext] === $mime;
    $inline = $safe && ($_GET['download'] ?? '') !== '1';
    $length = filesize($path);
    $handle = fopen($path, 'rb');
    if ($handle === false || $length === false) buyerPoJson(500, ['success'=>false, 'message'=>'Unable to read attachment.']);
    // Prevent accidental bootstrap whitespace from corrupting binary output.
    while (ob_get_level() > 0) { if (!ob_end_clean()) break; }
    header('Content-Type: ' . ($safe ? $mime : 'application/octet-stream'));
    header('Content-Length: ' . $length);
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode($name));
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    fpassthru($handle); fclose($handle); exit;
} catch (Throwable $error) {
    error_log('Buyer PR attachment: ' . $error->getMessage());
    buyerPoJson(500, ['success'=>false, 'message'=>'Unable to load attachment. Check the server log.']);
}