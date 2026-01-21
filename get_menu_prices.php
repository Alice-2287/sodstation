<?php
include "connect.php";
header('Content-Type: application/json; charset=utf-8');

$menu_id = isset($_GET['menu_id']) ? intval($_GET['menu_id']) : 0;
if ($menu_id <= 0) {
    echo json_encode([]);
    exit;
}

$stmt = $con->prepare("
    SELECT price, price_label
    FROM menu_multi_prices
    WHERE menu_id = ?
    ORDER BY multi_price_id ASC
");
$stmt->execute([$menu_id]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$result = [];
foreach ($rows as $r) {
    $result[] = [
        'price' => floatval($r['price']),
        'price_label' => $r['price_label']
    ];
}

echo json_encode($result, JSON_UNESCAPED_UNICODE);
?>