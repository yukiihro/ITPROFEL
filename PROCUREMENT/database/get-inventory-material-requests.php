<?php
/**
 * LOCAL DEVELOPMENT ONLY: Procurement -> Inventory read-only API bridge.
 * Calls the Inventory API from PHP, keeping IMS_API_KEY out of the browser.
 * No Procurement or Inventory database writes.
 * Requires both projects on the SAME Apache/XAMPP server.
 */
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
if (session_status() !== PHP_SESSION_ACTIVE) require_once __DIR__ . '/uniprocur-session.php';

function reply(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    reply(405, ['success' => false, 'message' => 'GET only.']);
}

// RADMIN_BUYER_AUTH_V1: require a real Buyer session for LAN/Radmin access.
// Do not identify users by IP or allow unauthenticated access.
require_once __DIR__ . '/buyer-po-common.php';
buyerPoIdentity($conn);

// The same Apache SetEnv IMS_API_KEY already configured for the Inventory app.
$key = (string) (getenv('IMS_API_KEY') ?: ($_SERVER['IMS_API_KEY'] ?? ''));
if ($key === '') {
    reply(503, ['success' => false, 'code' => 'INVENTORY_NOT_CONFIGURED', 'message' => 'Inventory Material Request API is not configured on this PC. The Procurement-only demo can continue without Inventory.']); // UNIPROCUR_PORTABLE_REQUEST_MESSAGE_V1
}

if (!function_exists('curl_init')) {
    reply(500, ['success' => false, 'message' => 'PHP cURL extension is not enabled.']);
}

require_once __DIR__ . '/uniprocur-inventory-sync.php';
$url = uniInventoryUrl('requests');
$curl = curl_init($url);
if ($curl === false) {
    reply(500, ['success' => false, 'message' => 'Could not start Inventory API connection.']);
}
curl_setopt_array($curl, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 3,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_FOLLOWLOCATION => false,
    CURLOPT_MAXREDIRS => 0,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'X-API-Team: Procurement',
        'X-API-Key: ' . $key,
    ],
    CURLOPT_COOKIE => '', // Do not forward Inventory/Procurement browser sessions.
    CURLOPT_PROXY => '',
]);
$body = curl_exec($curl);
$status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
$error = curl_error($curl);
curl_close($curl);

if (!is_string($body)) {
    error_log('Inventory bridge: ' . $error);
    reply(502, ['success' => false, 'message' => 'Cannot contact Inventory API. Check Apache and the Inventory folder.']);
}
if ($status !== 200) {
    error_log('Inventory bridge: upstream HTTP ' . $status);
    reply(502, [
        'success' => false,
        'message' => $status === 401 ? 'Inventory API rejected the configured key.' : 'Inventory API returned an error (HTTP ' . $status . ').'
    ]);
}
if (strlen($body) > 2000000) {
    reply(502, ['success' => false, 'message' => 'Inventory response exceeded expected size.']);
}
$json = json_decode($body, true);
if (!is_array($json) || ($json['success'] ?? false) !== true || !is_array($json['data'] ?? null)) {
    reply(502, ['success' => false, 'message' => 'Unexpected Inventory API response.']);
}

// Restrict browser response to the minimum fields needed for the Buyer UI.
$requests = [];
foreach ($json['data'] as $request) {
    if (!is_array($request) || strcasecmp(trim((string)($request['destination'] ?? '')), 'Procurement') !== 0) {
        continue;
    }
    $items = [];
    foreach (($request['items'] ?? []) as $item) {
        if (!is_array($item)) continue;
        $items[] = [
            'request_item_id' => (int) ($item['request_item_id'] ?? 0),
            'item_code' => (string) ($item['item_code'] ?? ''),
            'item_name' => (string) ($item['item_name'] ?? ''),
            'quantity' => (float) ($item['requested_quantity'] ?? 0),
            'unit' => (string) ($item['unit'] ?? ''),
            'size' => (string) ($item['size'] ?? ''),
            'warehouse_id' => (int) ($item['warehouse_id'] ?? 0),
            'warehouse_code' => (string) ($item['warehouse_code'] ?? ''),
            'warehouse_name' => (string) ($item['warehouse_name'] ?? ''),
            'warehouse_location' => (string) ($item['warehouse_location'] ?? ''),
        ];
    }
    $requests[] = [
        'inventory_id' => (int) ($request['id'] ?? 0),
        'request_number' => (string) ($request['request_number'] ?? ''),
        'requester_team' => (string) ($request['requester_team'] ?? 'Inventory'),
        'request_date' => (string) ($request['request_date'] ?? ''),
        'inventory_created_at' => (string) ($request['created_at'] ?? ''),
        'inventory_delivery_status' => (string) ($request['delivery_status'] ?? ''),
        'inventory_tracking_po_number' => (string) ($request['po_number'] ?? ''),
        'status' => (string) ($request['status'] ?? ''),
        'remarks' => (string) ($request['remarks'] ?? ''),
        'destination' => (string) ($request['destination'] ?? ''),
        'recipient_name' => (string) ($request['recipient_name'] ?? ''),
        'recipient_gmail' => (string) ($request['recipient_gmail'] ?? ''),
        'expected_days' => (string) ($request['expected_days'] ?? ''),
        // Phase 1B: original Inventory deadline only; never substitute a PR date.
        'inventory_priority_date' => (string) ($request['expected_receive_date'] ?? ''),
        'expected_receive_date' => trim((string) ($request['expected_receive_date'] ?? '')) !== ''
            ? (string) $request['expected_receive_date']
            : (string) ($request['expected_date'] ?? ''),
        'items' => $items,
    ];
}
// Show whether a request was already converted, using Procurement's own link table.
// Migration 01_inventory_request_pr_links.sql must be run before installing this file.
require_once __DIR__ . '/procurement_db_connection.php';
try {
    $links = [];
    $result = $conn->query(
        'SELECT l.inventory_request_number, p.pr_number, p.status AS pr_status, '
        . 'p.created_at AS pr_created_at, p.approved_at AS pr_decision_at, p.needed_by AS pr_required_date '
        . 'FROM inventory_request_pr_links l '
        . 'JOIN purchase_requisitions p ON p.id=l.pr_id'
    );
    while ($row = $result->fetch_assoc()) {
        $links[(string)$row['inventory_request_number']] = [
            'pr_number' => (string)$row['pr_number'],
            'pr_status' => (string)$row['pr_status'],
            'pr_created_at' => $row['pr_created_at'],
            'pr_decision_at' => $row['pr_decision_at'],
            'pr_required_date' => $row['pr_required_date'],
        ];
    }
    $result->free();
    // Submission times come from real audit events, not PR creation dates.
    // Keep the Material Request bridge usable if an older DB lacks audit logs.
    $submissions = [];
    try {
        $audit = $conn->query(
            "SELECT p.pr_number, MAX(a.event_time) AS submitted_at "
            . "FROM inventory_request_pr_links l "
            . "JOIN purchase_requisitions p ON p.id=l.pr_id "
            . "JOIN procurement_audit_logs a ON a.reference_number = (p.pr_number COLLATE utf8mb4_unicode_ci) "
            . "WHERE a.module_name='Purchase Request' AND a.action_name IN ('Submitted','Resubmitted') "
            . "GROUP BY p.pr_number"
        );
        if ($audit) {
            while ($row = $audit->fetch_assoc()) {
                $submissions[(string)$row['pr_number']] = $row['submitted_at'];
            }
            $audit->free();
        }
    } catch (Throwable $auditError) {
        error_log('Material request submission audit lookup: ' . $auditError->getMessage());
    }
    // Phase 1E: match the PO tracking final-stage predicate, not a UI label.
    // Read only; multiple non-cancelled/non-rejected POs must all be verified complete.
    $materialTracking = [];
    try {
        $trackingRows = $conn->query("SELECT l.inventory_request_number, po.po_number,
            LOWER(po.status) AS po_status, COALESCE(t.accepted_source, '') AS accept_source,
            EXISTS (SELECT 1 FROM procurement_inventory_receipts gr
                WHERE gr.po_id=po.id AND gr.po_number=po.po_number
                AND EXISTS (SELECT 1 FROM procurement_inventory_receipt_items x
                    WHERE x.receipt_id=gr.id AND x.delivered_qty>0)) AS verified_gr
            FROM inventory_request_pr_links l
            JOIN rfqs r ON r.pr_id=l.pr_id
            JOIN purchase_orders po ON po.rfq_id=r.id
            LEFT JOIN po_demo_tracking t ON t.po_id=po.id
            WHERE LOWER(po.status) NOT IN ('cancelled','canceled','rejected')");
        while ($row = $trackingRows->fetch_assoc()) {
            $materialTracking[(string)$row['inventory_request_number']][] = $row;
        }
        $trackingRows->free();
    } catch (Throwable $trackingError) {
        error_log('Material Request PO tracking lookup: ' . $trackingError->getMessage());
    }
    foreach ($requests as &$request) {
        $link = $links[$request['request_number']] ?? null;
        $poRows = $materialTracking[$request['request_number']] ?? [];
        $allReceived = count($poRows) > 0;
        $partial = false;
        $verify = false;
        $shipping = false;
        // Use the live Inventory dispatch only for the same PO and request.
        $livePo = (string)($request['inventory_tracking_po_number'] ?? '');
        $liveStatus = strtolower(trim((string)($request['inventory_delivery_status'] ?? '')));
        foreach ($poRows as $poRow) {
            $poStatus = (string)$poRow['po_status'];
            $hasVerifiedGr = strtolower((string)$poRow['accept_source']) !== 'local_demo'
                && (int)$poRow['verified_gr'] > 0;
            $received = $hasVerifiedGr && in_array($poStatus, ['received','closed'], true);
            $allReceived = $allReceived && $received;
            if ($hasVerifiedGr && $poStatus === 'partial') $partial = true;
            if (in_array($poStatus, ['received','closed'], true) && !$received) $verify = true;
            if ($livePo !== '' && $livePo === (string)$poRow['po_number']
                && in_array($poStatus, ['approved','issued','partial','received','closed'], true)) {
                if ($liveStatus === 'partially delivered') $partial = true;
                if ($liveStatus === 'out for delivery') $shipping = true;
                if ($liveStatus === 'delivered' && !$received) $verify = true;
            }
        }
        $request['material_order_tracking'] = $allReceived ? 'received'
            : ($partial ? 'partial' : ($verify || ($liveStatus === 'delivered' && !$poRows) ? 'verify' : ($shipping ? 'shipping' : 'pending')));
        $request['pr_number'] = $link['pr_number'] ?? null;
        $request['pr_status'] = $link['pr_status'] ?? null;
        $request['pr_created_at'] = $link['pr_created_at'] ?? null;
        $request['pr_decision_at'] = $link['pr_decision_at'] ?? null;
        $request['pr_required_date'] = $link['pr_required_date'] ?? null;
        $request['pr_submitted_at'] = $submissions[$request['pr_number'] ?? ''] ?? null;
    }
    unset($request);
} catch (Throwable $e) {
    error_log('Inventory conversion link query: ' . $e->getMessage());
    reply(500, ['success'=>false, 'message'=>'Procurement integration table missing. Import 01_inventory_request_pr_links.sql in itprofel_3b.']);
}
if (empty($_SESSION['inventory_conversion_csrf'])) {
    $_SESSION['inventory_conversion_csrf'] = bin2hex(random_bytes(32));
}
reply(200, [
    'success' => true, 'data' => $requests, 'read_only' => false,
    'conversion_csrf_token' => (string)$_SESSION['inventory_conversion_csrf']
]);
