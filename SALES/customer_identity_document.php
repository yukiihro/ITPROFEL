<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/customer-identity.php';
requireSalesAdmin();

$userId = filter_input(INPUT_GET, 'user_id', FILTER_VALIDATE_INT);
if (!$userId || $userId < 1) {
    http_response_code(400);
    exit('Invalid customer account.');
}

$pdo = getDB();
$stmt = $pdo->prepare("SELECT identity_document_path FROM sal_users WHERE user_id = ? AND role = 'Customer'");
$stmt->execute([(int)$userId]);
$storedPath = $stmt->fetchColumn();
$path = is_string($storedPath) ? customerIdentityDocumentPath($storedPath) : null;
if ($path === null) {
    http_response_code(404);
    exit('ID image not found.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
$extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
if (!isset($extensions[$mime])) {
    http_response_code(415);
    exit('Unsupported ID image type.');
}

$_SESSION['customer_identity_viewed'][(int)$userId] = time();
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="customer-id-' . (int)$userId . '.' . $extensions[$mime] . '"');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($path);
