<?php
// Read-only approval information for the authenticated Buyer. No workflow changes.
ob_start();
require_once __DIR__ . '/buyer-po-common.php';
function uniApprovalReply(int $code, array $payload): void {
    if (ob_get_level() > 0) ob_clean();
    buyerPoJson($code, $payload);
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') uniApprovalReply(405, ['success'=>false,'message'=>'GET required.']);
try {
    // Do not use the existing local demo fallback for this endpoint.
    if (empty($_SESSION['user_id'])) uniApprovalReply(401, ['success'=>false,'message'=>'Sign in as Buyer.']);
    $buyer = buyerPoIdentity($conn);
    $buyerId = (int)$buyer['id'];
    $type = (string)($_GET['type'] ?? '');
    $number = trim((string)($_GET['number'] ?? ''));
    if (!in_array($type, ['pr','po'], true) || !preg_match('/\A'.strtoupper($type).'-[A-Za-z0-9-]{1,26}\z/D', $number)) {
        uniApprovalReply(422, ['success'=>false,'message'=>'Invalid transaction reference.']);
    }
    $decision = null;
    if ($type === 'pr') {
        $stmt = $conn->prepare("SELECT LOWER(p.status) AS status, p.approved_by AS manager_id,
            u.full_name AS manager_name, DATE_FORMAT(p.approved_at,'%Y-%m-%d %H:%i:%s') AS decided_at,
            p.manager_remarks, p.rejection_reason
            FROM purchase_requisitions p LEFT JOIN users u ON u.id=p.approved_by
            WHERE p.pr_number=? AND p.created_by=? LIMIT 1");
        $stmt->bind_param('si',$number,$buyerId);
        $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$row) uniApprovalReply(404,['success'=>false,'message'=>'Purchase Request not found for this Buyer.']);
        $status=(string)$row['status'];
        if (in_array($status,['approved','rejected'],true)) {
            $decision=['type'=>$status,'manager_name'=>$row['manager_name'] ?: null,
                'decided_at'=>$row['decided_at'] ?: null,
                'remarks'=>($status==='rejected' ? (trim((string)$row['rejection_reason']) ?: $row['manager_remarks']) : $row['manager_remarks']) ?: null];
        }
    } else {
        // Enforce the same ownership chain as get-buyer-purchase-orders.php.
        $stmt=$conn->prepare("SELECT po.id,LOWER(po.status) AS status FROM purchase_orders po
            JOIN rfqs r ON r.id=po.rfq_id JOIN purchase_requisitions pr ON pr.id=r.pr_id
            WHERE po.po_number=? AND po.created_by=? AND r.created_by=? AND pr.created_by=?
            AND LOWER(po.status) NOT IN ('cancelled','canceled') LIMIT 1");
        $stmt->bind_param('siii',$number,$buyerId,$buyerId,$buyerId);
        $stmt->execute(); $row=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$row) uniApprovalReply(404,['success'=>false,'message'=>'Purchase Order not found for this Buyer.']);
        $status=(string)$row['status']; $poId=(int)$row['id'];
        // Use only real workflow decisions, never historical backfill or a tracking timestamp.
        $expected=in_array($status,['approved','issued','partial','received','closed'],true) ? 'approved' : ($status==='rejected' ? 'rejected' : null);
        if ($expected !== null) {
            $stmt=$conn->prepare("SELECT e.event_type,e.origin,e.manager_id,u.full_name AS manager_name,
                DATE_FORMAT(e.recorded_at,'%Y-%m-%d %H:%i:%s') AS decided_at
                FROM procurement_po_notification_events e LEFT JOIN users u ON u.id=e.manager_id
                WHERE e.po_id=? AND e.po_number=? AND e.buyer_id=?
                AND e.event_type IN ('submitted','approved','rejected')
                ORDER BY e.recorded_at DESC,e.id DESC LIMIT 1");
            $stmt->bind_param('isi',$poId,$number,$buyerId);
            $stmt->execute(); $event=$stmt->get_result()->fetch_assoc(); $stmt->close();
            if ($event && $event['origin']==='workflow' && $event['event_type']===$expected) {
                $decision=['type'=>$expected,'manager_name'=>$event['manager_name'] ?: null,
                    'decided_at'=>$event['decided_at'] ?: null,'remarks'=>null];
            }
        }
    }
    uniApprovalReply(200,['success'=>true,'number'=>$number,'status'=>$status,'decision'=>$decision]);
} catch (Throwable $e) {
    error_log('Buyer approval info: '.$e->getMessage());
    uniApprovalReply(500,['success'=>false,'message'=>'Unable to load approval information.']);
}
