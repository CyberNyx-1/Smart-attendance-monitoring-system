<?php
/**
 * Optional settings. Copy to config.local.php (git ignores that file) and edit.
 * Every setting can also be given as an environment variable: db_dsn -> ATTENDANCE_DB_DSN.
 * With no config at all the app uses a SQLite file in storage/ and just works.
 */
return [
    // MySQL / MariaDB instead of SQLite. Never use root; create a limited user:
    //   CREATE DATABASE attendance_app CHARACTER SET utf8mb4;
    //   CREATE USER 'attendance'@'localhost' IDENTIFIED BY 'a-long-random-password';
    //   GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, REFERENCES
    //     ON attendance_app.* TO 'attendance'@'localhost';
    // 'db_dsn'  => 'mysql:host=127.0.0.1;dbname=attendance_app;charset=utf8mb4',
    // 'db_user' => 'attendance',
    // 'db_pass' => 'a-long-random-password',

    // Decides when "today" starts.
    // 'timezone' => 'Africa/Lusaka',

    // Dashboard and login only answer on the computer running the server.
    // Set to '0' only if the site uses HTTPS: over plain HTTP the password can be read on the Wi-Fi.
    // 'admin_local_only' => '1',

    // Address to put in the QR code when auto-detection is wrong, without a trailing slash.
    // 'public_url' => 'https://attendance.example.edu/QR',
];
