<?php
// ============================================================
//  SBMS — Database Configuration
// ============================================================
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'sbms_pro');
define('APP_NAME', 'SBMS');
define('APP_VERSION', '2.0.0');
define('CURRENCY', '₹');

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
                DB_USER, DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        } catch (PDOException $e) {
            http_response_code(500);
            die(json_encode(['ok' => false, 'msg' => 'DB Error: ' . $e->getMessage()]));
        }
    }
    return $pdo;
}

function q(string $sql, array $params = []): PDOStatement {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function row(string $sql, array $p = []): ?array {
    $r = q($sql, $p)->fetch();
    return $r ?: null;
}

function rows(string $sql, array $p = []): array {
    return q($sql, $p)->fetchAll();
}

function lastId(): string { return db()->lastInsertId(); }

function jsonOut(array $data, int $code = 200): void {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

function body(): array {
    return json_decode(file_get_contents('php://input'), true) ?? [];
}

function fmtINR(float $v): string {
    if ($v >= 100000) return CURRENCY . number_format($v / 100000, 1) . 'L';
    if ($v >= 1000)   return CURRENCY . number_format($v / 1000, 0) . 'K';
    return CURRENCY . number_format($v, 0);
}
