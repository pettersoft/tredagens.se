<?php
// Opens a SQLite database in the data volume and creates its tables.
// Every database on the site (stats, contact, guestbook, events) uses this.

function db_open(string $path, string $schema): PDO {
    $db = new PDO('sqlite:' . $path, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $db->exec('PRAGMA busy_timeout = 2000');
    $db->exec('PRAGMA journal_mode = WAL');
    $db->exec('PRAGMA synchronous = NORMAL');
    $db->exec($schema);
    return $db;
}
