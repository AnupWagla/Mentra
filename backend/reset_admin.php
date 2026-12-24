<?php
// CLI-only helper: reset an admin password.
// Usage: MENTRA_ADMIN_PASSWORD="NewStrongPass" php backend/reset_admin.php [email]
// (No password is stored in this file.)
if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit();
}

require_once __DIR__ . '/db.php';

$email = $argv[1] ?? getenv('MENTRA_ADMIN_EMAIL') ?: 'admin@mentra.com';
$newPassword = getenv('MENTRA_ADMIN_PASSWORD') ?: ($argv[2] ?? '');

if ($newPassword === '') {
    fwrite(STDERR, "Usage: MENTRA_ADMIN_PASSWORD=\"NewStrongPass\" php backend/reset_admin.php [admin@email]\n");
    exit(1);
}
if (strlen($newPassword) < 8) {
    fwrite(STDERR, "Password must be at least 8 characters.\n");
    exit(1);
}

$hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

$sql = "UPDATE users SET password = ? WHERE email = ? AND role = 'admin'";
$stmt = mysqli_prepare($conn, $sql);
mysqli_stmt_bind_param($stmt, "ss", $hashedPassword, $email);
mysqli_stmt_execute($stmt);

if (mysqli_stmt_affected_rows($stmt) > 0) {
    echo "Admin password reset successfully for {$email}.\n";
} else {
    echo "No password change made. Check the admin account.\n";
}

mysqli_stmt_close($stmt);
mysqli_close($conn);
