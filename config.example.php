<?php
// ============================================================
// TEMPLATE — copy this file to config.local.php (same folder)
// and put your real passwords there. config.local.php is in
// .gitignore, so it is NEVER uploaded to GitHub.
//   cp config.example.php config.local.php
// ============================================================
return [
    'db_host' => 'localhost',
    'db_user' => 'mentra_user',
    'db_pass' => 'CHANGE_ME',          // MariaDB password for mentra_user
    'db_name' => 'mentra',
    'admin_password' => 'CHANGE_ME',   // saved copy of the admin login password
];
