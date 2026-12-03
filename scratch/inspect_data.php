<?php
require_once __DIR__ . '/../config/koneksi.php';

echo "detail_resep count: " . $pdo->query("SELECT COUNT(*) FROM detail_resep")->fetchColumn() . "\n";
print_r($pdo->query("SELECT * FROM detail_resep LIMIT 5")->fetchAll());

echo "\nantrean count: " . $pdo->query("SELECT COUNT(*) FROM antrean")->fetchColumn() . "\n";
print_r($pdo->query("SELECT * FROM antrean ORDER BY id_antrean DESC LIMIT 3")->fetchAll());

echo "\nobat count: " . $pdo->query("SELECT COUNT(*) FROM obat")->fetchColumn() . "\n";
print_r($pdo->query("SELECT * FROM obat LIMIT 5")->fetchAll());
