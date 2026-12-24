<?php
// CLI-only helper: print a password_hash for a password YOU supply.
// Usage: php backend/create_password.php "YourPassword123"
// (No password is stored in this file.)
if (php_sapi_name() !== 'cli') {
    http_response_code(404);
    exit();
}

$plain = $argv[1] ?? getenv('MENTRA_NEW_PASSWORD');
if (!$plain) {
    fwrite(STDERR, "Usage: php backend/create_password.php \"YourPassword123\"\n");
    exit(1);
}
if (strlen($plain) < 8) {
    fwrite(STDERR, "Warning: password is shorter than 8 characters.\n");
}

echo password_hash($plain, PASSWORD_DEFAULT) . PHP_EOL;
