<?php

return [
    'db_host' => 'localhost',

    'db_user' => 'root',
    'db_pass' => '',
    'db_name' => 'mentra',
    'admin_password' => '',
    // Optional: GitHub personal access token with public-repo read access.
    // Without it, GitHub limits syncs to 60 requests/hour per IP address
    // (shared hosting IPs fill that up fast). Leave empty to run without one.
    'github_token' => '',
];
