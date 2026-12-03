<?php
require_once 'config/koneksi.php';

echo "<h2>Setup Database Dummy Puskesmas...</h2>";

try {
    // 1. Buat Akun Admin
    $password_admin = password_hash('123456', PASSWORD_DEFAULT);
    
    // Cek apakah admin sudah ada
    $stmt = $pdo->prepare("SELECT id FROM users WHERE username = 'admin'");
    $stmt->execute();
    if (!$stmt->fetch()) {
        $pdo->prepare("INSERT INTO users (username, password, role) VALUES ('admin', ?, 'admin')")
            ->execute([$password_admin]);
        echo "✅ Akun Admin berhasil dibuat (Username: <b>admin</b> | Password: <b>123456</b>)<br>";
    } else {
        echo "⚠️ Akun Admin sudah ada.<br>";
    }

    // 2. Buat Poli Dummy
    $stmtPoli = $pdo->query("SELECT COUNT(*) FROM poli");
    if ($stmtPoli->fetchColumn() == 0) {
        $pdo->exec("INSERT INTO poli (nama_poli, deskripsi) VALUES 
            ('Poli Umum', 'Layanan kesehatan umum dan keluhan ringan.'),
            ('Poli Gigi', 'Pemeriksaan, cabut, dan tambal gigi.'),
            ('Poli KIA', 'Kesehatan Ibu, Anak, dan Imunisasi.')");
        echo "✅ Data Poli berhasil ditambahkan.<br>";
    } else {
        echo "⚠️ Data Poli sudah ada.<br>";
    }

    // 3. Buat Akun & Data Dokter
    $password_dokter = password_hash('123456', PASSWORD_DEFAULT);

    // Ambil ID Poli
    $id_poli_umum  = $pdo->query("SELECT id_poli FROM poli WHERE nama_poli='Poli Umum' LIMIT 1")->fetchColumn();
    $id_poli_gigi  = $pdo->query("SELECT id_poli FROM poli WHERE nama_poli='Poli Gigi' LIMIT 1")->fetchColumn();
    $id_poli_kia   = $pdo->query("SELECT id_poli FROM poli WHERE nama_poli='Poli KIA' LIMIT 1")->fetchColumn();

    $daftar_dokter = [
        // Poli Umum (2 dokter)
        ['username' => 'dokter1',   'nama' => 'dr. Budi Santoso, Sp.PD',    'id_poli' => $id_poli_umum, 'jadwal' => 'Senin - Jumat (08:00 - 14:00)'],
        ['username' => 'dokter_u2', 'nama' => 'dr. Ahmad Fauzi, M.Kes',     'id_poli' => $id_poli_umum, 'jadwal' => 'Senin - Rabu (13:00 - 18:00)'],
        
        // Poli Gigi (2 dokter)
        ['username' => 'dokter2',   'nama' => 'drg. Siti Rahayu',           'id_poli' => $id_poli_gigi, 'jadwal' => 'Selasa & Kamis (08:00 - 12:00)'],
        ['username' => 'dokter_g2', 'nama' => 'drg. Maya Anggraini, Sp.KG',  'id_poli' => $id_poli_gigi, 'jadwal' => 'Senin, Rabu & Jumat (08:00 - 13:00)'],

        // Poli KIA (2 dokter)
        ['username' => 'dokter3',   'nama' => 'dr. Rina Marlina, Sp.OG',    'id_poli' => $id_poli_kia,  'jadwal' => 'Senin, Rabu & Jumat (09:00 - 13:00)'],
        ['username' => 'dokter_k2', 'nama' => 'dr. Dewi Lestari, Sp.A',     'id_poli' => $id_poli_kia,  'jadwal' => 'Selasa & Kamis (08:00 - 13:00)'],
    ];

    foreach ($daftar_dokter as $dok) {
        $cek = $pdo->prepare("SELECT id FROM users WHERE username = ?");
        $cek->execute([$dok['username']]);
        $userRow = $cek->fetch();
        if (!$userRow) {
            $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, 'dokter')")
                ->execute([$dok['username'], $password_dokter]);
            $id_user_baru = $pdo->lastInsertId();
            $pdo->prepare("INSERT INTO dokter (nama_dokter, id_poli, jadwal, id_user) VALUES (?, ?, ?, ?)")
                ->execute([$dok['nama'], $dok['id_poli'], $dok['jadwal'], $id_user_baru]);
            echo "✅ Dokter <b>{$dok['nama']}</b> berhasil dibuat (Login: <b>{$dok['username']}</b> | Password: <b>123456</b>)<br>";
        } else {
            // Pastikan dokter terkait ada
            $cekDok = $pdo->prepare("SELECT id_dokter FROM dokter WHERE id_user = ?");
            $cekDok->execute([$userRow['id']]);
            if (!$cekDok->fetch()) {
                $pdo->prepare("INSERT INTO dokter (nama_dokter, id_poli, jadwal, id_user) VALUES (?, ?, ?, ?)")
                    ->execute([$dok['nama'], $dok['id_poli'], $dok['jadwal'], $userRow['id']]);
            }
            echo "⚠️ Akun <b>{$dok['username']}</b> sudah ada.<br>";
        }
    }

    // 4. Buat Akun Apoteker
    $cekApo = $pdo->prepare("SELECT id FROM users WHERE username = 'apoteker1'");
    $cekApo->execute();
    if (!$cekApo->fetch()) {
        $pdo->prepare("INSERT INTO users (username, password, role) VALUES ('apoteker1', ?, 'apoteker')")
            ->execute([password_hash('123456', PASSWORD_DEFAULT)]);
        echo "✅ Akun Apoteker berhasil dibuat (Username: <b>apoteker1</b> | Password: <b>123456</b>)<br>";
    } else {
        echo "⚠️ Akun Apoteker sudah ada.<br>";
    }

    echo "<hr><h3 style='color:green;'>Setup Selesai!</h3>";
    echo "<table style='border-collapse:collapse;margin-top:10px'>";
    echo "<tr><th style='padding:6px 12px;background:#1e40af;color:white;text-align:left'>Role / Unit</th><th style='padding:6px 12px;background:#1e40af;color:white'>Nama Dokter</th><th style='padding:6px 12px;background:#1e40af;color:white'>Username</th><th style='padding:6px 12px;background:#1e40af;color:white'>Password</th></tr>";
    echo "<tr><td style='padding:6px 12px;border:1px solid #e2e8f0'>Admin</td><td style='padding:6px 12px;border:1px solid #e2e8f0'>Administrator SIMRS</td><td style='padding:6px 12px;border:1px solid #e2e8f0'>admin</td><td style='padding:6px 12px;border:1px solid #e2e8f0'>123456</td></tr>";
    foreach ($daftar_dokter as $d) {
        echo "<tr><td style='padding:6px 12px;border:1px solid #e2e8f0'>Dokter DPJP</td><td style='padding:6px 12px;border:1px solid #e2e8f0'>{$d['nama']}</td><td style='padding:6px 12px;border:1px solid #e2e8f0'>{$d['username']}</td><td style='padding:6px 12px;border:1px solid #e2e8f0'>123456</td></tr>";
    }
    echo "<tr><td style='padding:6px 12px;border:1px solid #e2e8f0'>Apoteker</td><td style='padding:6px 12px;border:1px solid #e2e8f0'>Petugas Farmasi</td><td style='padding:6px 12px;border:1px solid #e2e8f0'>apoteker1</td><td style='padding:6px 12px;border:1px solid #e2e8f0'>123456</td></tr>";
    echo "</table><br>";
    echo "<a href='index.php'>=> Kembali ke Halaman Utama</a> <br>";
    echo "<a href='login.php'>=> Pergi ke Halaman Login</a>";

} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage();
}
?>
