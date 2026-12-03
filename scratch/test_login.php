<?php
require_once 'config/koneksi.php';

// Test database connection
$stmt = $pdo->query("SELECT id, username, role FROM users LIMIT 6");
echo "Users in DB:\n";
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    echo "- " . $row['username'] . " (" . $row['role'] . ")\n";
}

// Test fetching HTML of login.php
$html = file_get_contents('http://localhost/apk_puskesmas/login.php');
if (strpos($html, 'PUSKESMAS MAKASSAR') !== false && strpos($html, 'logo_puskesmas.svg') !== false) {
    echo "\nVerification SUCCESS: Branding panel, logo, and title found in rendered login.php!\n";
} else {
    echo "\nVerification FAILURE: Required elements missing in login.php HTML.\n";
}
