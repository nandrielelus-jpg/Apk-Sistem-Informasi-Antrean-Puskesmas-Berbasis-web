<?php
require_once 'config/koneksi.php';

echo "<h2>Debug Login Simulasi</h2>";
echo "<pre style='font-size:14px;'>";

// Simulasi persis seperti login.php
$username = 'admin';
$password = '123456';

echo "=== SIMULASI LOGIN ===\n";
echo "Input username: '$username'\n";
echo "Input password: '$password'\n\n";

// Step 1: Query user
$stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1");
$stmt->execute([$username]);
$user = $stmt->fetch();

echo "Step 1 - Query user:\n";
if ($user) {
    echo "  User DITEMUKAN ✅\n";
    echo "  ID: {$user['id']}\n";
    echo "  Username: '{$user['username']}'\n";
    echo "  Role: '{$user['role']}'\n";
    echo "  Password stored: '{$user['password']}'\n";
    echo "  Password length: " . strlen($user['password']) . "\n\n";
} else {
    echo "  User TIDAK DITEMUKAN ❌\n\n";
}

// Step 2: Verify password
echo "Step 2 - Verifikasi password:\n";
$isValid = false;
if ($user) {
    // Check 1: password_verify
    $check1 = password_verify($password, $user['password']);
    echo "  password_verify('$password', stored): " . ($check1 ? 'TRUE ✅' : 'FALSE ❌') . "\n";
    
    if ($check1) {
        $isValid = true;
        echo "  -> Login valid via password_verify\n";
    }
    
    // Check 2: direct compare
    $check2 = ($password === $user['password']);
    echo "  Direct compare ('$password' === stored): " . ($check2 ? 'TRUE' : 'FALSE') . "\n";
    
    if (!$isValid && $check2) {
        $isValid = true;
        echo "  -> Login valid via direct compare\n";
    }
}

echo "\nFinal result: " . ($isValid ? 'LOGIN SUKSES ✅' : 'LOGIN GAGAL ❌') . "\n";

// Check for whitespace issues
echo "\n=== CEK WHITESPACE ===\n";
if ($user) {
    $pw = $user['password'];
    echo "First char ord: " . ord($pw[0]) . " (expected 36 for '$')\n";
    echo "Last char ord: " . ord($pw[strlen($pw)-1]) . "\n";
    echo "Has trailing whitespace: " . (trim($pw) !== $pw ? 'YES ⚠️' : 'NO') . "\n";
    echo "Has leading whitespace: " . (ltrim($pw) !== $pw ? 'YES ⚠️' : 'NO') . "\n";
}

// Test PHP version
echo "\n=== PHP INFO ===\n";
echo "PHP Version: " . phpversion() . "\n";
echo "password_hash available: " . (function_exists('password_hash') ? 'YES' : 'NO') . "\n";
echo "PASSWORD_DEFAULT value: " . PASSWORD_DEFAULT . "\n";

// Test fresh hash and verify
echo "\n=== FRESH HASH TEST ===\n";
$freshHash = password_hash('123456', PASSWORD_DEFAULT);
echo "Fresh hash: $freshHash\n";
echo "Fresh verify: " . (password_verify('123456', $freshHash) ? 'TRUE ✅' : 'FALSE ❌') . "\n";

// Now update admin password to a fresh hash and test
echo "\n=== FORCE UPDATE TEST ===\n";
echo "Updating admin password with fresh hash...\n";
$pdo->prepare("UPDATE users SET password = ? WHERE username = 'admin'")->execute([$freshHash]);
echo "Updated! New hash: $freshHash\n";

// Re-fetch and verify
$stmt2 = $pdo->prepare("SELECT * FROM users WHERE username = 'admin' LIMIT 1");
$stmt2->execute();
$user2 = $stmt2->fetch();
echo "Re-fetched password: {$user2['password']}\n";
echo "Lengths match: " . (strlen($user2['password']) === strlen($freshHash) ? 'YES' : 'NO - TRUNCATED!') . "\n";
echo "Stored length: " . strlen($user2['password']) . "\n";
echo "Expected length: " . strlen($freshHash) . "\n";
echo "Re-verify: " . (password_verify('123456', $user2['password']) ? 'TRUE ✅' : 'FALSE ❌') . "\n";

echo "</pre>";
echo "<br><a href='login.php'>← Kembali ke Login</a>";
?>
