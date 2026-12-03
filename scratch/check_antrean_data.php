<?php
require __DIR__ . '/../config/koneksi.php';
$rows = $pdo->query('SELECT a.*, p.nama AS nama_pasien, pol.nama_poli FROM antrean a JOIN pasien p ON a.id_pasien = p.id_pasien JOIN poli pol ON a.id_poli = pol.id_poli ORDER BY a.id_antrean DESC LIMIT 10')->fetchAll();
echo json_encode($rows, JSON_PRETTY_PRINT);

