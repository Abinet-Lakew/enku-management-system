<?php
header("ngrok-skip-browser-warning: true");
session_start();

$count = 0;
if (isset($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $item) {
        $count += $item['quantity'];
    }
}

header('Content-Type: application/json');
echo json_encode(['count' => $count, 'success' => true]);
?>