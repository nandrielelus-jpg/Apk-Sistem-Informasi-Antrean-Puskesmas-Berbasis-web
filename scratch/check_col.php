<?php
require_once __DIR__ . '/../config/koneksi.php';
$col = $pdo->query("SHOW COLUMNS FROM antrean LIKE 'call_time'")->fetch();
if (!$col) {
    $pdo->exec("ALTER TABLE antrean ADD COLUMN call_time TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP");
    echo "Column call_time added.\n";
} else {
    echo "Column call_time already exists.\n";
}

