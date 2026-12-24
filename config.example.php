<?php
// ============================================================
// TEMPLATE — copy this file to config.local.php (same folder)
// and put your real passwords there. config.local.php is in
// .gitignore, so it is NEVER uploaded to GitHub.
//   cp config.example.php config.local.php
// ============================================================
return [
    'db_host' => 'localhost',
    // XAMPP default for local testing is user "root" with an EMPTY password:
    'db_user' => 'root',
    'db_pass' => '',                   // '' = empty (XAMPP default). Or set a real password.
    'db_name' => 'mentra',
    'admin_password' => '',           // optional: note of your admin password (local only)
];
