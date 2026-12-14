<?php
declare(strict_types=1);

/**
 * Returns the shared PostgreSQL PDO connection.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = 'pgsql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME;
            if (str_contains(DB_HOST, ',') || str_contains(DB_PORT, ',')) {
                $dsn .= ';target_session_attrs=read-write';
            }
            $pdo = new PDO(
                $dsn,
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
            db_sync_role($pdo);
        } catch (PDOException $e) {
            error_log('VeriScholar DB connection failed: ' . $e->getMessage());
            http_response_code(500);
            exit('Database connection failed. Please try again later.');
        }
    }
    return $pdo;
}

/**
 * Applies the PostgreSQL least-privilege role matching the active PHP session.
 */
function db_sync_role(?PDO $pdo = null): void
{
    $pdo ??= db();
    $role = null;
    if (!empty($_SESSION['staff_id'])) {
        $role = ($_SESSION['staff_role'] ?? 'staff') === 'admin' ? 'verischolar_admin' : 'verischolar_staff';
    } elseif (!empty($_SESSION['student_id'])) {
        $role = 'verischolar_student';
    }
    try {
        $pdo->exec($role !== null ? "SET ROLE $role" : 'RESET ROLE');
    } catch (PDOException $e) {
        error_log('VeriScholar SET ROLE skipped: ' . $e->getMessage());
    }
}
