<?php
require_once 'config/koneksi.php';

function check_table($pdo, $name) {
    echo "=== Table $name ===\n";
    $stmt = $pdo->query("DESCRIBE $name");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "  " . $row['Field'] . " (" . $row['Type'] . ")\n";
    }
}

check_table($pdo, 'antrean');
check_table($pdo, 'rekam_medis');
check_table($pdo, 'pasien');
