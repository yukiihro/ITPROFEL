<?php
// MySQL connection using PDO.
// The Sales module reads the centralized itprofel_3b database; its tables keep
// their original names (users/inventory/deliveries/purchase_orders are prefixed
// with sal_ because those names are also used by other modules).

$db_host = 'localhost';
$db_name = 'itprofel_3b';
$db_user = 'root';
$db_pass = '';

function getDB(): ?PDO {
    global $db_host, $db_name, $db_user, $db_pass;

    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

        $pdo = new PDO(
            "mysql:host={$db_host};dbname={$db_name};charset=utf8mb4",
            $db_user,
            $db_pass,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
        return $pdo;
}
?>
