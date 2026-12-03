<?php
require_once __DIR__ . '/../config/koneksi.php';

$tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
echo "=== TABLES ===\n";
foreach ($tables as $t) {
    echo "- $t\n";
}

echo "\n=== SCHEMA DETAILS ===\n";
foreach ($tables as $t) {
    echo "--- Table: $t ---\n";
    $cols = $pdo->query("DESCRIBE `$t`")->fetchAll();
    foreach ($cols as $c) {
        echo "  {$c['Field']} ({$c['Type']}) " . ($c['Null'] === 'NO' ? 'NOT NULL ' : 'NULL ') . ($c['Key'] ? "KEY:{$c['Key']} " : '') . ($c['Default'] !== null ? "DEFAULT:{$c['Default']} " : '') . "{$c['Extra']}\n";
    }
}
