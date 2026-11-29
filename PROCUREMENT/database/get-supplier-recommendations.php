<?php
// Read-only advisory estimates. No RFQ, stock or approval changes.
ob_start();
require_once __DIR__ . '/buyer-po-common.php';
require_once __DIR__ . '/supplier-catalog-match.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
function uniRecReply(int $status, array $data): void {
    if (ob_get_level()) ob_clean();
    buyerPoJson($status, $data);
}
function uniRecDate($raw): ?DateTimeImmutable {
    if (!is_string($raw) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $raw)) return null;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $raw, new DateTimeZone('Asia/Manila'));
    return $d && $d->format('Y-m-d') === $raw ? $d : null;
}
function uniRecEvaluate(array $supplier, array $catalog, array $items, DateTimeImmutable $start, ?DateTimeImmutable $deadline): array {
    $exact = 0; $variants = 0; $total = 0.0; $pricesKnown = true; $details = [];
    foreach ($items as $item) {
        $match = uniFindSupplierCatalogMatch($catalog, $item['item_name'], $item['unit']);
        $type = $match['type']; $row = $match['item'];
        if ($type === 'exact') $exact++;
        if ($type === 'alias') $variants++;
        $price = $row && is_numeric($row['unit_price'] ?? null) && (float)$row['unit_price'] > 0 ? (float)$row['unit_price'] : null;
        if ($type !== 'exact' || $price === null) $pricesKnown = false;
        else $total += $price * $item['qty'];
        $details[] = ['name'=>$item['item_name'],'unit'=>$item['unit'],'qty'=>$item['qty'],'match'=>$type,'catalog_name'=>$row['item_name'] ?? null,'unit_price'=>$price,'issue'=>$match['issue']];
    }
    $lead = filter_var($supplier['lead_time_days'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>3650]]);
    $arrival = $lead === false ? null : $start->modify('+'.$lead.' days');
    $full = $exact === count($items);
    $coverage = $full ? 'full' : (($exact+$variants === count($items)) ? 'variant_review' : (($exact+$variants>0) ? 'partial' : 'none'));
    $fit = !$deadline || !$arrival ? 'unknown' : ($arrival <= $deadline ? 'fits' : 'late');
    return ['id'=>(int)$supplier['id'],'name'=>$supplier['name'],'lead_time_days'=>$lead===false?null:$lead,'estimated_arrival'=>$arrival?$arrival->format('Y-m-d'):null,'coverage'=>$coverage,'exact_count'=>$exact,'variant_count'=>$variants,'line_count'=>count($items),'deadline_fit'=>$fit,'catalog_subtotal'=>$pricesKnown?round($total,2):null,'items'=>$details,'rating'=>is_numeric($supplier['rating']??null)?(float)$supplier['rating']:null];
}
function uniRecRank(array $s): int {
    if ($s['coverage']==='full' && $s['deadline_fit']==='fits') return 0;
    if ($s['coverage']==='full' && $s['deadline_fit']==='unknown') return 1;
    if ($s['coverage']==='full') return 2;
    if ($s['coverage']==='variant_review') return 3;
    return 4;
}
try {
    $buyer = buyerPoIdentity($conn);
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    $today = new DateTimeImmutable('today', new DateTimeZone('Asia/Manila'));
    $start = $today; $deadline = null; $source = '';
    if ($method === 'GET') {
        $number = trim((string)($_GET['pr_number'] ?? ''));
        if ($number === '' || strlen($number)>100) uniRecReply(422,['success'=>false,'message'=>'A valid PR number is required.']);
        $id = (int)$buyer['id'];
        $stmt = $conn->prepare('SELECT id, needed_by FROM purchase_requisitions WHERE pr_number=? AND created_by=? LIMIT 1');
        $stmt->bind_param('si',$number,$id); $stmt->execute(); $pr=$stmt->get_result()->fetch_assoc(); $stmt->close();
        if (!$pr) uniRecReply(404,['success'=>false,'message'=>'Purchase Request not found for this Buyer.']);
        $prId=(int)$pr['id'];
        $stmt=$conn->prepare('SELECT item_name, unit, qty FROM pr_items WHERE pr_id=? ORDER BY id');
        $stmt->bind_param('i',$prId);$stmt->execute();$items=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
        $deadline=uniRecDate($pr['needed_by']); $source='Saved Purchase Request';
        $quoteDate=uniRecDate($_GET['quotation_date']??null);
        if ($quoteDate && $quoteDate>$start) $start=$quoteDate;
    } elseif ($method === 'POST') {
        // Preview of current Material Request details already loaded by the Buyer UI.
        // Input is validated and advisory only; never used to save a transaction.
        $raw=file_get_contents('php://input',false,null,0,65537);
        if (!is_string($raw)||strlen($raw)>65536) uniRecReply(413,['success'=>false,'message'=>'Preview request too large.']);
        $input=json_decode($raw,true);
        if (!is_array($input)||!is_array($input['items']??null)) uniRecReply(422,['success'=>false,'message'=>'Invalid material preview.']);
        $items=$input['items'];$deadline=uniRecDate($input['required_date']??null);$source='Material Request preview';
    } else { uniRecReply(405,['success'=>false,'message'=>'GET or POST only.']); }
    if (count($items)<1 || count($items)>100) uniRecReply(422,['success'=>false,'message'=>'Choose a request with 1–100 material lines.']);
    $clean=[];
    foreach ($items as $item) {
        if (!is_array($item)) uniRecReply(422,['success'=>false,'message'=>'Invalid material line.']);
        $name=trim((string)($item['item_name']??'')); $unit=trim((string)($item['unit']??''));$qty=$item['qty']??null;
        if ($name===''||strlen($name)>300||$unit===''||strlen($unit)>50||!is_numeric($qty)||!is_finite((float)$qty)||(float)$qty<=0||(float)$qty>1000000000) uniRecReply(422,['success'=>false,'message'=>'A material line has an invalid item, unit or quantity.']);
        $clean[]=['item_name'=>$name,'unit'=>$unit,'qty'=>(float)$qty];
    }
    $suppliers=$conn->query("SELECT id,name,lead_time_days,rating,payment_terms FROM suppliers WHERE is_active=1 AND LOWER(TRIM(status))='active' ORDER BY id")->fetch_all(MYSQLI_ASSOC);
    $stmt=$conn->prepare('SELECT id,item_name,unit,unit_price FROM supplier_items WHERE supplier_id=? AND is_active=1');
    $results=[];$unmatched=0;
    foreach ($suppliers as $supplier) {
        $sid=(int)$supplier['id'];$stmt->bind_param('i',$sid);$stmt->execute();$catalog=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $r=uniRecEvaluate($supplier,$catalog,$clean,$start,$deadline);
        if ($r['coverage']==='none') { $unmatched++; continue; }
        $results[]=$r;
    }
    $stmt->close();
    usort($results, static function($a,$b) {
        return (uniRecRank($a)<=>uniRecRank($b)) ?: (($a['lead_time_days']??PHP_INT_MAX)<=>($b['lead_time_days']??PHP_INT_MAX)) ?: (($a['catalog_subtotal']??PHP_FLOAT_MAX)<=>($b['catalog_subtotal']??PHP_FLOAT_MAX)) ?: ($a['id']<=>$b['id']);
    });
    uniRecReply(200,['success'=>true,'source'=>$source,'start_date'=>$start->format('Y-m-d'),'required_date'=>$deadline?$deadline->format('Y-m-d'):null,'days_available'=>$deadline?(int)$start->diff($deadline)->format('%r%a'):null,'suppliers'=>$results,'supplier_profiles'=>array_map(static function($s) { $lead=filter_var($s['lead_time_days']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>3650]]); return ['id'=>(int)$s['id'],'name'=>$s['name'],'lead_time_days'=>$lead===false?null:$lead,'rating'=>is_numeric($s['rating']??null)?(float)$s['rating']:null,'payment_terms'=>$s['payment_terms']??null]; },$suppliers),'unmatched_suppliers'=>$unmatched]);
} catch(Throwable $e) { error_log('Supplier recommendations: '.$e->getMessage());uniRecReply(500,['success'=>false,'message'=>'Unable to load supplier recommendations. Check the database and PHP error log.']); }