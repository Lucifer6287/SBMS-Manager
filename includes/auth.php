<?php
// ============================================================
//  SBMS v3 — Auth + Role-Based Permissions
// ============================================================
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../config/database.php';

// ── BASE PATH (works in any subfolder) ──────────────────────
if (!defined('BASE_PATH')) {
    $docRoot  = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    $projRoot = str_replace('\\', '/', dirname(__DIR__));
    $base     = ($docRoot && str_starts_with($projRoot, $docRoot))
                ? substr($projRoot, strlen($docRoot)) : '';
    $base = '/' . trim(str_replace('\\', '/', $base), '/');
    if ($base === '/') $base = '';
    define('BASE_PATH', $base);
    define('BASE_URL',
        ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http')
        . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . $base
    );
}

// ── ROLE PERMISSIONS ─────────────────────────────────────────
// Defines which modules each role can READ and WRITE
const ROLE_PERMISSIONS = [
    'Admin' => [
        'read'  => ['*'],   // all modules
        'write' => ['*'],   // all modules
    ],
    'Manager' => [
        'read'  => ['dashboard','products','orders','expenses','invoices','employees',
                    'attendance','announcements','events','sales','analytics','project_management','clients'],
        'write' => ['products','orders','expenses','invoices','announcements','events','project_management','clients','analytics'],
    ],
    'HR' => [
        'read'  => ['dashboard','employees','recruitment','attendance','leaves',
                    'performance','shifts','payroll','announcements','events','sales','analytics','project_management','clients'],
        'write' => ['employees','recruitment','attendance','leaves','performance',
                    'shifts','announcements','events','clients','project_management'],
        // HR cannot write: payroll, orders, expenses (can request temp access)
    ],
    'Staff' => [
        'read'  => ['dashboard','announcements','events','attendance','leaves','analytics','project_management'],
        'write' => [],  // read-only
    ],
];

// ── AUTH FUNCTIONS ───────────────────────────────────────────
function isLoggedIn(): bool {
    return isset($_SESSION['sbms_user']);
}

function currentUser(): ?array {
    return $_SESSION['sbms_user'] ?? null;
}

function userRole(): string {
    return currentUser()['role'] ?? 'Staff';
}

function isAdmin(): bool {
    return userRole() === 'Admin';
}

function isHR(): bool {
    return userRole() === 'HR';
}

function canRead(string $module): bool {
    $role = userRole();
    $perms = ROLE_PERMISSIONS[$role] ?? ROLE_PERMISSIONS['Staff'];
    return in_array('*', $perms['read']) || in_array($module, $perms['read']);
}

function canWrite(string $module): bool {
    $role = userRole();
    $perms = ROLE_PERMISSIONS[$role] ?? ROLE_PERMISSIONS['Staff'];
    if (in_array('*', $perms['write'])) return true;
    if (!in_array($module, $perms['write'])) return false;
    // Check if HR has a temp permission approval active
    return true;
}

function hasTempPermission(string $module): bool {
    $u = currentUser();
    if (!$u) return false;
    try {
        $r = row("SELECT id FROM permission_requests WHERE user_id=? AND module=? 
                  AND status='Approved' AND expires_at > NOW()", [$u['id'], $module]);
        return !empty($r);
    } catch (Exception $e) { return false; }
}

function canWriteWithTemp(string $module): bool {
    if (canWrite($module)) return true;
    return hasTempPermission($module);
}

function requireLogin(): void {
    if (!isLoggedIn()) {
        header('Location: ' . BASE_PATH . '/index.php');
        exit;
    }
}

function requireAdmin(): void {
    requireLogin();
    if (!isAdmin()) {
        header('Location: ' . BASE_PATH . '/modules/dashboard.php?err=403');
        exit;
    }
}

function logActivity(string $action, string $module = '', string $details = ''): void {
    try {
        $u = currentUser();
        q("INSERT INTO activity_log (user_id, action, module, details, ip) VALUES (?,?,?,?,?)",
          [$u['id'] ?? null, $action, $module, $details, $_SERVER['REMOTE_ADDR'] ?? '']);
    } catch (Exception $e) { /* silent */ }
}

// ── ROLE BADGE helper ────────────────────────────────────────
function roleBadge(string $role): string {
    $map = ['Admin'=>'re','Manager'=>'am','HR'=>'pu','Staff'=>'bl'];
    $c = $map[$role] ?? 'gy';
    return "<span class='b {$c}'>{$role}</span>";
}
