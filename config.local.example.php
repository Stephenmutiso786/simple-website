<?php
// Copy to config.local.php on the server and enter that server's database values.
// Never commit config.local.php or share these credentials.
return [
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '3306',
    'DB_NAME' => 'returnpoint',
    'DB_USER' => 'returnpoint_user',
    'DB_PASSWORD' => 'change-this-on-the-server',
    'SESSION_SECURE' => '1', // Set to 0 only for local HTTP development.
];
