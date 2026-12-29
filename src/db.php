<?php
declare(strict_types=1);

const SCHEMA_VERSION = '1';

function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $dsn = config('db_dsn') ?: 'sqlite:' . config('data_dir') . '/attendance.sqlite';
    $pdo = new PDO($dsn, config('db_user') ?: null, config('db_pass') ?: null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    if (is_sqlite($pdo)) {
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    if (schema_version($pdo) !== SCHEMA_VERSION) {
        create_schema($pdo);
    }
    return $pdo;
}

function is_sqlite(PDO $pdo): bool
{
    return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
}

function schema_version(PDO $pdo): ?string
{
    try {
        return $pdo->query("SELECT value FROM settings WHERE name = 'schema_version'")->fetchColumn() ?: null;
    } catch (PDOException) {
        return null; // first run: no tables yet
    }
}

/** Creates what is missing. Tables from the original MySQL version are kept, with their data. */
function create_schema(PDO $pdo): void
{
    $sqlite = is_sqlite($pdo);
    $id = $sqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
    $ref = $sqlite ? 'INTEGER' : 'INT UNSIGNED';
    $end = $sqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

    $pdo->exec("CREATE TABLE IF NOT EXISTS settings (name VARCHAR(40) PRIMARY KEY, value VARCHAR(200) NOT NULL)$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id $id,
        username VARCHAR(40) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL
    )$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS students (
        id $id,
        student_id VARCHAR(20) NOT NULL UNIQUE,
        computer_number VARCHAR(20) NOT NULL UNIQUE,
        name VARCHAR(100) NOT NULL
    )$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS attendance (
        id $id,
        student_id $ref NOT NULL,
        scan_timestamp BIGINT NOT NULL,
        date_marked DATE NOT NULL,
        FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
    )$end");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rate_limits (
        bucket CHAR(64) PRIMARY KEY,
        hits INT NOT NULL,
        expires_at BIGINT NOT NULL
    )$end");

    // One check-in per student per day, enforced by the database so two quick taps cannot both count.
    if ($sqlite) {
        $pdo->exec('CREATE UNIQUE INDEX IF NOT EXISTS one_per_day ON attendance (student_id, date_marked)');
    } elseif (!$pdo->query("SHOW INDEX FROM attendance WHERE Key_name = 'one_per_day'")->fetch()) {
        $pdo->exec('CREATE UNIQUE INDEX one_per_day ON attendance (student_id, date_marked)');
    }

    save_setting($pdo, 'app_key', bin2hex(random_bytes(32)));
    save_setting($pdo, 'schema_version', SCHEMA_VERSION);
}

/** Stores a setting unless it already exists. */
function save_setting(PDO $pdo, string $name, string $value): void
{
    try {
        $pdo->prepare('INSERT INTO settings (name, value) VALUES (?, ?)')->execute([$name, $value]);
    } catch (PDOException $e) {
        if (!is_duplicate($e)) {
            throw $e;
        }
    }
}

function is_duplicate(PDOException $e): bool
{
    // 19 = SQLite constraint, 1062 = MySQL duplicate key
    return in_array($e->errorInfo[1] ?? null, [19, 1062], true);
}

/** Runs a query with bound values. */
function query(string $sql, array $values = []): PDOStatement
{
    $statement = db()->prepare($sql);
    $statement->execute($values);
    return $statement;
}
