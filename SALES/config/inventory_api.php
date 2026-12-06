<?php

require_once __DIR__ . '/database.php';

function saveInventorySalesReturnPhoto(array $item, int $returnId, int $itemNumber): array
{
    $imageData = (string)($item['damage_photo_base64'] ?? '');
    if (strpos($imageData, 'base64,') !== false) {
        $imageData = substr($imageData, strpos($imageData, 'base64,') + 7);
    }
    $binary = base64_decode($imageData, true);
    if ($binary === false || strlen($binary) < 16 || strlen($binary) > 5 * 1024 * 1024) {
        throw new RuntimeException('Each damage photo must be valid and no larger than 5 MB.');
    }

    $mime = strtolower(trim((string)($item['damage_photo_mime'] ?? '')));
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException('Damage photo must be JPG, PNG, or WEBP.');
    }
    $actualMime = (new finfo(FILEINFO_MIME_TYPE))->buffer($binary);
    if ($actualMime !== $mime) {
        throw new RuntimeException('The uploaded photo content does not match its declared image type.');
    }

    $uploadDir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'INVENTORY'
        . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'sales-returns';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        throw new RuntimeException('Unable to create the Inventory Sales Return evidence folder.');
    }

    $fileName = 'sr_' . $returnId . '_' . $itemNumber . '_' . bin2hex(random_bytes(8)) . '.' . $extensions[$mime];
    $absolutePath = $uploadDir . DIRECTORY_SEPARATOR . $fileName;
    if (file_put_contents($absolutePath, $binary, LOCK_EX) === false) {
        throw new RuntimeException('Unable to save Sales Return photo evidence.');
    }

    return [
        'absolute_path' => $absolutePath,
        'relative_path' => 'uploads/sales-returns/' . $fileName,
    ];
}

function inventoryApiRequest(string $method, string $endpoint, ?array $payload = null): array
{
    $pdo = getDB();

    if ($method === 'GET' && $endpoint === 'items.php') {
        $rows = $pdo->query("
            SELECT id AS item_id, item_code, item_name, item_type, size, unit, status
            FROM items
            WHERE status = 'Active'
            ORDER BY item_name, size, item_code
        ")->fetchAll(PDO::FETCH_ASSOC);
        $warehouses = $pdo->query("SELECT id AS warehouse_id, warehouse_name, location, status FROM warehouses WHERE status = 'Active' ORDER BY warehouse_name")->fetchAll(PDO::FETCH_ASSOC);
        return ['success' => true, 'data' => ['items' => $rows, 'warehouses' => $warehouses]];
    }

    if ($method === 'GET' && in_array($endpoint, ['requests.php', 'deliveries.php', 'delivery-receipts.php'], true)) {
        $requestNumber = trim((string)($payload['request_number'] ?? ''));
        if ($endpoint === 'delivery-receipts.php') {
            $sql = "SELECT dr.* FROM delivery_receipts dr
                    INNER JOIN requests r ON r.id = dr.request_id
                    WHERE r.destination = 'Sales'";
            $params = [];
            if ($requestNumber !== '') {
                $sql .= ' AND r.request_number = ?';
                $params[] = $requestNumber;
            }
            $sql .= ' ORDER BY dr.id DESC LIMIT 1';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $receipt = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
            return ['success' => true, 'data' => $receipt];
        }
        $sql = "SELECT r.* FROM requests r WHERE r.destination = 'Sales'";
        $params = [];
        if ($requestNumber !== '') {
            $sql .= ' AND r.request_number = ?';
            $params[] = $requestNumber;
        }
        $sql .= ' ORDER BY r.id DESC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $requests = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($requests as &$request) {
            $request['id'] = (int)$request['id'];
            $request['request_status'] = (string)$request['status'];
            $itemsStmt = $pdo->prepare('
                SELECT ri.*, ri.quantity AS requested_quantity,
                       fg.item_code, fg.item_name, fg.size, fg.unit
                FROM request_items ri
                LEFT JOIN items fg ON fg.id = ri.item_id
                WHERE ri.request_id = ?
            ');
            $itemsStmt->execute([(int)$request['id']]);
            $request['items'] = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
            $deliveryStmt = $pdo->prepare('
                SELECT id AS delivery_id, status AS delivery_status, remarks, delivered_date, received_date,
                       out_for_delivery_date, shipped_date
                FROM deliveries
                WHERE request_id = ?
                ORDER BY id DESC LIMIT 1
            ');
            $deliveryStmt->execute([(int)$request['id']]);
            $delivery = $deliveryStmt->fetch(PDO::FETCH_ASSOC) ?: [];
            $request['delivery_id'] = $delivery['delivery_id'] ?? null;
            $request['delivery_status'] = $delivery['delivery_status'] ?? 'To Ship';
            $request['delivered_at'] = $delivery['delivered_date'] ?? null;
        }
        unset($request);

        return ['success' => true, 'data' => $requests];
    }

    if ($method === 'POST' && $endpoint === 'requests.php') {
        $items = $payload['items'] ?? null;
        if (!is_array($items) || !$items) {
            throw new RuntimeException('At least one Inventory request item is required.');
        }

        $warehouseId = (int)($payload['warehouse_id'] ?? 0);
        $warehouseStmt = $pdo->prepare("SELECT id FROM warehouses WHERE id = ? AND status = 'Active'");
        $warehouseStmt->execute([$warehouseId]);
        if ($warehouseId <= 0 || !$warehouseStmt->fetchColumn()) {
            throw new RuntimeException('The selected Inventory warehouse is not active.');
        }

        $cleanItems = [];
        $seenItems = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new RuntimeException('Each Inventory request item must be an object.');
            }
            $itemId = (int)($item['item_id'] ?? 0);
            $quantity = $item['quantity'] ?? null;
            if (
                $itemId <= 0
                || !is_numeric($quantity)
                || (string)(int)$quantity !== (string)$quantity
                || (int)$quantity <= 0
            ) {
                throw new RuntimeException('Each Inventory request item needs a valid item and positive whole-number quantity.');
            }

            $itemStmt = $pdo->prepare("SELECT id, item_name, item_type, size, unit, status FROM items WHERE id = ? LIMIT 1");
            $itemStmt->execute([$itemId]);
            $itemRecord = $itemStmt->fetch(PDO::FETCH_ASSOC);
            if (!$itemRecord || $itemRecord['status'] !== 'Active') {
                throw new RuntimeException('An Inventory item was not found or is inactive.');
            }
            $requestedName = trim((string)($item['item_name'] ?? ''));
            if ($requestedName !== '' && strcasecmp($requestedName, (string)$itemRecord['item_name']) !== 0) {
                throw new RuntimeException('An Inventory item name does not match its item ID.');
            }
            $requestedSize = trim((string)($item['size'] ?? ''));
            if ($requestedSize !== '' && $requestedSize !== trim((string)$itemRecord['size'])) {
                $sizeStmt = $pdo->prepare("
                    SELECT id, item_name, item_type, size, unit, status
                    FROM items
                    WHERE LOWER(TRIM(item_name)) = LOWER(TRIM(?))
                      AND TRIM(COALESCE(size, '')) = ?
                      AND status = 'Active'
                    ORDER BY id
                    LIMIT 1
                ");
                $sizeStmt->execute([$itemRecord['item_name'], $requestedSize]);
                $itemRecord = $sizeStmt->fetch(PDO::FETCH_ASSOC);
                if (!$itemRecord) {
                    throw new RuntimeException('The requested size is not an active Inventory item.');
                }
                $itemId = (int)$itemRecord['id'];
            } elseif ($requestedSize === '' && $itemRecord['item_type'] === 'Finished Good') {
                throw new RuntimeException('A size is required for Finished Goods.');
            }
            if (isset($seenItems[$itemId])) {
                throw new RuntimeException('The same Inventory item and size cannot be requested twice.');
            }
            $seenItems[$itemId] = true;
            $cleanItems[] = [
                'item_id' => $itemId,
                'item_name' => (string)$itemRecord['item_name'],
                'size' => trim((string)$itemRecord['size']),
                'unit' => (string)$itemRecord['unit'],
                'quantity' => (int)$quantity,
            ];
        }

        $pdo->beginTransaction();
        try {
            $requestNumber = 'REQ-' . date('YmdHis') . bin2hex(random_bytes(4));
            $expectedDate = trim((string)($payload['expected_delivery_date'] ?? ''));
            $expectedDate = $expectedDate !== '' ? $expectedDate : null;
            $stmt = $pdo->prepare('
                INSERT INTO requests
                (request_number, requested_by, requester_team, request_date, status, remarks, recipient_name,
                 recipient_gmail, destination, po_number, expected_receive_date)
                VALUES (?, NULL, "Sales", CURDATE(), "Pending", ?, ?, ?, "Sales", ?, ?)
            ');
            $stmt->execute([
                $requestNumber,
                (string)($payload['remarks'] ?? ''),
                (string)($payload['recipient_name'] ?? 'Team Sales'),
                (string)($payload['recipient_email'] ?? ''),
                (string)($payload['po_number'] ?? ''),
                $expectedDate,
            ]);
            $requestId = (int)$pdo->lastInsertId();
            $insertItem = $pdo->prepare('
                INSERT INTO request_items
                (request_id, item_id, item_name, size, warehouse_id, quantity, unit)
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ');
            foreach ($cleanItems as $item) {
                $insertItem->execute([
                    $requestId,
                    $item['item_id'],
                    $item['item_name'],
                    $item['size'],
                    $warehouseId,
                    $item['quantity'],
                    $item['unit'],
                ]);
            }
            $pdo->prepare("
                INSERT INTO deliveries(request_id, status, expected_days, expected_date)
                VALUES (?, 'To Ship', ?, ?)
            ")->execute([
                $requestId,
                (string)($payload['expected_days'] ?? '2-3 days'),
                $expectedDate,
            ]);
            $pdo->commit();
            return ['success' => true, 'data' => ['request_number' => $requestNumber, 'request_id' => $requestId]];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    if ($method === 'POST' && $endpoint === 'sales-returns.php') {
        $items = $payload['items'] ?? null;
        if (!is_array($items) || count($items) < 1 || count($items) > 20) {
            throw new RuntimeException('Submit between 1 and 20 Sales Return items.');
        }

        $savedFiles = [];
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('
                INSERT INTO inv_sales_returns
                (return_number, sales_reference, customer_name, return_date, source_team, remarks, status)
                VALUES (?, ?, "", ?, "Sales", ?, "Pending")
            ');
            $stmt->execute([
                (string)$payload['return_number'],
                (string)($payload['sales_reference'] ?? ''),
                (string)($payload['return_date'] ?? date('Y-m-d')),
                (string)($payload['remarks'] ?? ''),
            ]);
            $returnId = (int)$pdo->lastInsertId();
            $itemStmt = $pdo->prepare('
                INSERT INTO sales_return_items
                (sales_return_id, item_id, item_name, size, quantity, reason, damage_description, photo_path)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $itemNumber = 0;
            foreach ($items as $item) {
                if (!is_array($item)) {
                    throw new RuntimeException('Each Sales Return item must be an object.');
                }
                $itemNumber++;
                $photo = saveInventorySalesReturnPhoto($item, $returnId, $itemNumber);
                $savedFiles[] = $photo['absolute_path'];
                $damageDescription = trim((string)($item['damage_description'] ?? ''));
                $itemStmt->execute([
                    $returnId,
                    (int)$item['item_id'],
                    (string)($item['item_name'] ?? ''),
                    (string)($item['size'] ?? ''),
                    (int)($item['quantity'] ?? 0),
                    $damageDescription,
                    $damageDescription,
                    $photo['relative_path'],
                ]);
            }
            $pdo->commit();
            return ['success' => true, 'message' => 'Return saved to Inventory.', 'data' => ['id' => $returnId]];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($savedFiles as $file) {
                if (is_file($file) && !unlink($file)) {
                    error_log('Unable to remove uncommitted Sales Return evidence: ' . $file);
                }
            }
            throw $e;
        }
    }

    if ($method === 'POST' && $endpoint === 'accept-delivery.php') {
        $requestNumber = trim((string)($payload['request_number'] ?? ''));
        if ($requestNumber === '') {
            throw new RuntimeException('A request number is required.');
        }
        $pdo->beginTransaction();
        try {
            $requestStmt = $pdo->prepare("SELECT id, requester_team, destination, status FROM requests WHERE request_number = ? LIMIT 1 FOR UPDATE");
            $requestStmt->execute([$requestNumber]);
            $request = $requestStmt->fetch(PDO::FETCH_ASSOC);
            if (!$request || $request['destination'] !== 'Sales') {
                throw new RuntimeException('Inventory request was not found for Team Sales.');
            }
            if (strcasecmp(trim((string)$request['requester_team']), 'Sales') !== 0) {
                throw new RuntimeException('Only the requesting team can confirm receipt.');
            }
            if (!in_array($request['status'], ['Approved', 'Partially Approved'], true)) {
                throw new RuntimeException('Only approved Inventory requests can be received.');
            }
            $requestId = (int)$request['id'];

            $itemsStmt = $pdo->prepare("
                SELECT id, quantity, approved_quantity
                FROM request_items
                WHERE request_id = ?
                FOR UPDATE
            ");
            $itemsStmt->execute([$requestId]);
            $items = $itemsStmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$items) {
                throw new RuntimeException('The Inventory request has no items.');
            }
            $deliveryStmt = $pdo->prepare("SELECT id, status FROM deliveries WHERE request_id = ? FOR UPDATE");
            $deliveryStmt->execute([$requestId]);
            $delivery = $deliveryStmt->fetch(PDO::FETCH_ASSOC);
            if (!$delivery || $delivery['status'] !== 'Out for Delivery') {
                throw new RuntimeException('Receipt can only be confirmed after delivery is Out for Delivery.');
            }
            $receiveItem = $pdo->prepare("
                UPDATE request_items
                SET delivered_quantity = ?, accepted_quantity = ?
                WHERE id = ? AND request_id = ?
            ");
            foreach ($items as $item) {
                $quantity = (int)$item['approved_quantity'] > 0
                    ? (int)$item['approved_quantity']
                    : (int)$item['quantity'];
                $receiveItem->execute([$quantity, $quantity, (int)$item['id'], $requestId]);
            }
            $pdo->prepare('
                UPDATE deliveries
                SET status = "Delivered",
                    delivered_date = COALESCE(delivered_date, CURDATE()),
                    received_date = COALESCE(received_date, CURDATE())
                WHERE id = ?
            ')->execute([(int)$delivery['id']]);
            $receiptStmt = $pdo->prepare('SELECT dr_number FROM delivery_receipts WHERE delivery_id = ? LIMIT 1');
            $receiptStmt->execute([(int)$delivery['id']]);
            $drNumber = $receiptStmt->fetchColumn();
            if ($drNumber === false) {
                $drNumber = 'DR-' . date('YmdHis') . '-' . (int)$delivery['id'];
                $pdo->prepare('
                    INSERT INTO delivery_receipts
                    (dr_number, delivery_id, request_id, receipt_date, received_by, received_date)
                    VALUES (?, ?, ?, CURDATE(), "Sales Team", CURDATE())
                ')->execute([$drNumber, (int)$delivery['id'], $requestId]);
            } else {
                $pdo->prepare('UPDATE delivery_receipts SET received_by = ?, received_date = CURDATE() WHERE delivery_id = ?')
                    ->execute(['Sales Team', (int)$delivery['id']]);
            }
            $pdo->commit();
            return ['success' => true, 'message' => 'Delivery receipt created.', 'data' => ['dr_number' => $drNumber]];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    throw new InvalidArgumentException('Unsupported direct Inventory query.');
}

function getInventoryApiCatalog(): array
{
    $response = inventoryApiRequest('GET', 'items.php');
    $catalog = $response['data'] ?? null;
    if (
        !is_array($catalog)
        || !is_array($catalog['items'] ?? null)
        || !is_array($catalog['warehouses'] ?? null)
    ) {
        throw new RuntimeException('The Inventory catalog query returned invalid data.');
    }
    return $catalog;
}

function getInventoryApiRequests(?string $requestNumber = null): array
{
    $query = trim((string)$requestNumber) !== ''
        ? ['request_number' => trim((string)$requestNumber)]
        : null;
    $response = inventoryApiRequest('GET', 'requests.php', $query);
    $requests = $response['data'] ?? null;
    if (!is_array($requests)) {
        throw new RuntimeException('The Inventory request query returned invalid data.');
    }
    return $requests;
}
