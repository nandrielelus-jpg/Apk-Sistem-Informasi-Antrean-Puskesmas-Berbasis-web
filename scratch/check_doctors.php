<?php
require __DIR__ . '/../config/koneksi.php';
$doks = $pdo->query('SELECT d.*, p.nama_poli FROM dokter d LEFT JOIN poli p ON d.id_poli = p.id_poli')->fetchAll();
echo json_encode($doks, JSON_PRETTY_PRINT);

