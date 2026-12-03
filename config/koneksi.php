<?php
// config/koneksi.php

$host = "localhost";
$dbname = "puskesmas_db";
$username = "root"; // Default XAMPP/Laragon
$password = ""; // Kosongkan jika default XAMPP/Laragon, sesuaikan jika ada password

date_default_timezone_set('Asia/Makassar');

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $username, $password);
    // Set Error Mode ke Exception untuk debugging
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Set default fetch mode ke Associative Array
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec("SET time_zone = '+08:00'");
} catch(PDOException $e) {
    die("Koneksi database gagal: " . $e->getMessage());
}
?>
