<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/mail.php';
require_once __DIR__ . '/../config/sms.php';

// Auto-detect base path for redirects
if (!defined('BASE_PATH')) {
    $docRoot  = str_replace('\\', '/', rtrim($_SERVER['DOCUMENT_ROOT'], '/'));
    $projRoot = str_replace('\\', '/', dirname(__DIR__)); // one level up from /api/
    $base     = str_replace($docRoot, '', $projRoot);
    $base     = '/' . trim(str_replace('\\', '/', $base), '/');
    if ($base === '/') $base = '';
    define('BASE_PATH', $base);
}
$B = BASE_PATH;

$action = $_GET['action'] ?? '';

function normalizePhone(string $phone): string {
    return preg_replace('/\D+/', '', $phone);
}

function canonicalPhone(string $phone): string {
    $digits = normalizePhone($phone);
    if ($digits === '') return '';

    // If local 10-digit number is given, prepend configured country code digits.
    if (strlen($digits) === 10) {
        $cc = normalizePhone((string)SMS_COUNTRY_CODE);
        if ($cc !== '') return $cc . $digits;
    }
    return $digits;
}

function ensureUsersPhoneColumn(): void {
    static $checked = false;
    if ($checked) return;
    $checked = true;

    try {
        $col = row("SHOW COLUMNS FROM users LIKE 'phone'");
        if (!$col) {
            q("ALTER TABLE users ADD COLUMN phone VARCHAR(20) DEFAULT NULL AFTER email");
        }
    } catch (Exception $e) {
        // Ignore at runtime; later queries will return proper errors if schema is locked.
    }
}

function findActiveUserByPhone(string $phone): ?array {
    $target = canonicalPhone($phone);
    if ($target === '') return null;

    ensureUsersPhoneColumn();

    try {
        $users = rows("SELECT id, name, email, status, phone FROM users WHERE status='Active' AND phone IS NOT NULL AND phone<>''");
        foreach ($users as $u) {
            $stored = canonicalPhone((string)($u['phone'] ?? ''));
            if ($stored !== '' && ($stored === $target || substr($stored, -10) === substr($target, -10))) {
                return $u;
            }
        }
    } catch (Exception $e) {
        // Fallback to employee phone lookup below.
    }

    $users = rows("SELECT u.id, u.name, u.email, u.status, e.phone
        FROM users u
        LEFT JOIN employees e ON e.email = u.email
        WHERE u.status = 'Active' AND e.phone IS NOT NULL AND e.phone <> ''");

    foreach ($users as $u) {
        $stored = canonicalPhone((string)($u['phone'] ?? ''));
        if ($stored !== '' && ($stored === $target || substr($stored, -10) === substr($target, -10))) {
            return $u;
        }
    }
    return null;
}

function sendSmsCode(string $toPhone, string $message, ?string &$error = null): bool {
    $toPhoneCanonical = '+' . ltrim(canonicalPhone($toPhone), '+');
    if ($toPhoneCanonical === '+') {
        $error = 'Invalid phone number format.';
        return false;
    }

    if (SMS_DRIVER === 'twilio') {
        if (!TWILIO_ACCOUNT_SID || !TWILIO_AUTH_TOKEN || !TWILIO_FROM_NUMBER) {
            $error = 'Twilio SMS is not configured. Update config/sms.php.';
            return false;
        }

        if (!function_exists('curl_init')) {
            $error = 'cURL extension is required for Twilio SMS.';
            return false;
        }

        $sid  = TWILIO_ACCOUNT_SID;
        $url  = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json';
        $post = http_build_query([
            'From' => TWILIO_FROM_NUMBER,
            'To'   => $toPhoneCanonical,
            'Body' => $message,
        ]);

        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_USERPWD, TWILIO_ACCOUNT_SID . ':' . TWILIO_AUTH_TOKEN);
        curl_setopt($ch, CURLOPT_HTTPAUTH, CURLAUTH_BASIC);
        curl_setopt($ch, CURLOPT_TIMEOUT, 20);

        $resp = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);

        if ($resp === false || $http < 200 || $http >= 300) {
            $apiMsg = '';
            if (is_string($resp) && $resp !== '') {
                $j = json_decode($resp, true);
                if (is_array($j) && !empty($j['message'])) {
                    $apiMsg = (string)$j['message'];
                }
            }
            $error = 'SMS API failed' . ($cerr ? (': ' . $cerr) : '.') . ($apiMsg ? (' ' . $apiMsg) : '');
            return false;
        }
        return true;
    }

    // Development fallback: log SMS content but do not report as delivered.
    $logFile = __DIR__ . '/../uploads/documents/sms_reset_codes.log';
    $line = date('Y-m-d H:i:s') . ' | ' . $toPhoneCanonical . ' | ' . $message . PHP_EOL;
    $ok = @file_put_contents($logFile, $line, FILE_APPEND);
    if ($ok === false) {
        $error = 'Unable to write SMS log file.';
        return false;
    }
    $error = 'SMS driver is set to log mode. No SMS was sent to phone. Set SMS_DRIVER=twilio in config/sms.php.';
    return false;
}

function smtpRead($fp): string {
    $data = '';
    while (($line = fgets($fp, 515)) !== false) {
        $data .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') break;
    }
    return trim($data);
}

function smtpCommand($fp, string $command, array $expectCodes, ?string &$error = null): bool {
    fwrite($fp, $command . "\r\n");
    $resp = smtpRead($fp);
    $code = (int)substr($resp, 0, 3);
    if (!in_array($code, $expectCodes, true)) {
        $error = $resp;
        return false;
    }
    return true;
}

function sendSmtpMail(string $toEmail, string $subject, string $body, ?string &$error = null): bool {
    $smtpHost = trim((string)MAIL_HOST);
    $smtpPort = (int)MAIL_PORT;
    $smtpUser = trim((string)MAIL_USERNAME);
    // Gmail app passwords are often copied with spaces; remove all whitespace safely.
    $smtpPass = preg_replace('/\s+/', '', (string)MAIL_PASSWORD);

    $smtpConfigured = (bool)($smtpHost && $smtpPort && $smtpUser && $smtpPass);
    $useSmtp = (MAIL_DRIVER === 'smtp') || (MAIL_DRIVER === 'auto' && $smtpConfigured);

    $fromEmail = MAIL_FROM_ADDRESS ?: ($smtpUser ?: 'no-reply@localhost');
    $fromName  = MAIL_FROM_NAME ?: 'SBMS Support';

    // Use PHP mail() directly when configured to do so or when SMTP is not configured.
    if (!$useSmtp) {
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $mailHeaders = [
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'From: ' . $fromName . ' <' . $fromEmail . '>',
            'Reply-To: ' . $fromEmail,
            'X-Mailer: PHP/' . phpversion(),
        ];
        $sent = @mail($toEmail, $encodedSubject, $body, implode("\r\n", $mailHeaders));
        if (!$sent) {
            $error = 'Mail service is unavailable on this server. Configure SMTP in config/mail.php or configure PHP sendmail.';
        }
        return $sent;
    }

    $host = $smtpHost;
    if (MAIL_ENCRYPTION === 'ssl') {
        $host = 'ssl://' . $smtpHost;
    }

    $errno = 0;
    $errstr = '';
    $fp = @stream_socket_client($host . ':' . $smtpPort, $errno, $errstr, 20, STREAM_CLIENT_CONNECT);
    if (!$fp) {
        $error = 'SMTP connect failed: ' . $errstr;
        return false;
    }

    stream_set_timeout($fp, 20);
    $greeting = smtpRead($fp);
    if ((int)substr($greeting, 0, 3) !== 220) {
        $error = 'SMTP greeting failed: ' . $greeting;
        fclose($fp);
        return false;
    }

    if (!smtpCommand($fp, 'EHLO localhost', [250], $error)) {
        fclose($fp);
        return false;
    }

    if (MAIL_ENCRYPTION === 'tls') {
        if (!smtpCommand($fp, 'STARTTLS', [220], $error)) {
            fclose($fp);
            return false;
        }

        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            $error = 'Failed to enable TLS encryption.';
            fclose($fp);
            return false;
        }

        if (!smtpCommand($fp, 'EHLO localhost', [250], $error)) {
            fclose($fp);
            return false;
        }
    }

    if (!smtpCommand($fp, 'AUTH LOGIN', [334], $error)) {
        fclose($fp);
        return false;
    }
    if (!smtpCommand($fp, base64_encode($smtpUser), [334], $error)) {
        fclose($fp);
        return false;
    }
    if (!smtpCommand($fp, base64_encode($smtpPass), [235], $error)) {
        if ($error && str_contains($error, '535-5.7.8')) {
            $error = 'Gmail rejected credentials. Use your full Gmail address in MAIL_USERNAME and a 16-character Google App Password in MAIL_PASSWORD (no spaces).';
        }
        fclose($fp);
        return false;
    }

    if (!smtpCommand($fp, 'MAIL FROM:<' . $fromEmail . '>', [250], $error)) {
        fclose($fp);
        return false;
    }
    if (!smtpCommand($fp, 'RCPT TO:<' . $toEmail . '>', [250, 251], $error)) {
        fclose($fp);
        return false;
    }
    if (!smtpCommand($fp, 'DATA', [354], $error)) {
        fclose($fp);
        return false;
    }

    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = [
        'Date: ' . date('r'),
        'From: ' . $fromName . ' <' . $fromEmail . '>',
        'To: <' . $toEmail . '>',
        'Subject: ' . $encodedSubject,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];

    $msg = implode("\r\n", $headers) . "\r\n\r\n" . str_replace("\n.", "\n..", $body);
    fwrite($fp, $msg . "\r\n.\r\n");

    $result = smtpRead($fp);
    if ((int)substr($result, 0, 3) !== 250) {
        $error = $result;
        fclose($fp);
        return false;
    }

    smtpCommand($fp, 'QUIT', [221], $error);
    fclose($fp);
    return true;
}

// ── LOGOUT ────────────────────────────────────────────────────
if ($action === 'logout') {
    session_destroy();
    header("Location: {$B}/index.php");
    exit;
}

// ── LOGIN ─────────────────────────────────────────────────────
if ($action === 'login') {
    header('Content-Type: application/json');
    $b = body();
    $email = trim($b['email'] ?? '');
    $pass  = (string)($b['password'] ?? '');
    $u = row("SELECT * FROM users WHERE email = ? AND status = 'Active'", [$email]);

    $ok = false;
    if ($u && password_verify($pass, $u['password'])) {
        $ok = true;
    }

    // Keep requested default admin credential active on older databases.
    if (!$ok && $u && $email === 'admin@sbms.in' && $pass === '@mahato@6287') {
        $newHash = password_hash($pass, PASSWORD_DEFAULT);
        q("UPDATE users SET password = ? WHERE id = ?", [$newHash, $u['id']]);
        $u['password'] = $newHash;
        $ok = true;
    }

    if ($ok) {
        $_SESSION['sbms_user'] = [
            'id'    => $u['id'],
            'name'  => $u['name'],
            'email' => $u['email'],
            'role'  => $u['role'],
        ];
        logActivity('Login', 'auth', 'Logged in from ' . ($_SERVER['REMOTE_ADDR'] ?? ''));
        jsonOut(['ok' => true]);
    } else {
        jsonOut(['ok' => false, 'msg' => 'Invalid email or password'], 401);
    }
}

// ── REGISTER ──────────────────────────────────────────────────
if ($action === 'register') {
    header('Content-Type: application/json');
    $b = body();
    $email = trim($b['email'] ?? '');
    $phone = canonicalPhone((string)($b['phone'] ?? ''));
    $name  = trim($b['name']  ?? '');
    $pass  = $b['password'] ?? '';

    if (!$email || !$phone || !$name || !$pass) {
        jsonOut(['ok' => false, 'msg' => 'All fields are required']);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonOut(['ok' => false, 'msg' => 'Invalid email address']);
    }
    if (strlen($phone) < 10) {
        jsonOut(['ok' => false, 'msg' => 'Invalid mobile number']);
    }

    ensureUsersPhoneColumn();

    $exists = row("SELECT id FROM users WHERE email = ?", [$email]);
    if ($exists) {
        jsonOut(['ok' => false, 'msg' => 'Email already registered']);
    }

    try {
        $phoneExists = row("SELECT id FROM users WHERE phone = ?", [$phone]);
        if ($phoneExists) {
            jsonOut(['ok' => false, 'msg' => 'Mobile number already registered']);
        }
    } catch (Exception $e) {
        // If column still missing unexpectedly, continue and try update after insert.
    }

    $hash = password_hash($pass, PASSWORD_DEFAULT);
    q("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'Staff')",
      [$name, $email, $hash]);

    try {
        q("UPDATE users SET phone=? WHERE id=?", [$phone, lastId()]);
    } catch (Exception $e) {
        // Schema mismatch fallback handled via forgot-password employee-phone fallback.
    }

    jsonOut(['ok' => true]);
}

// ── REQUEST PASSWORD RESET CODE ─────────────────────────────
if ($action === 'request_reset_code') {
    header('Content-Type: application/json');
    $b = body();
    $phone = trim($b['phone'] ?? '');

    if (!$phone) {
        jsonOut(['ok' => false, 'msg' => 'Registered mobile number is required']);
    }

    $u = findActiveUserByPhone($phone);
    if (!$u) {
        jsonOut(['ok' => false, 'msg' => 'No active account found for this registered number']);
    }

    $phoneKey = canonicalPhone((string)($u['phone'] ?? $phone));

    $code = (string)random_int(100000, 999999);
    $expiresAt = time() + (10 * 60);

    if (!isset($_SESSION['pw_reset']) || !is_array($_SESSION['pw_reset'])) {
        $_SESSION['pw_reset'] = [];
    }
    $_SESSION['pw_reset'][$phoneKey] = [
        'user_id' => (int)$u['id'],
        'email' => (string)$u['email'],
        'phone' => $phoneKey,
        'code_hash' => hash('sha256', $code),
        'expires_at' => $expiresAt,
        'attempts' => 0,
    ];

    logActivity('Password Reset Code Generated', 'auth', 'Phone: ' . $phoneKey);
    jsonOut([
        'ok' => true,
        'msg' => 'Verification code generated successfully.',
        'code' => $code,
    ]);
}

// ── FORGOT PASSWORD ──────────────────────────────────────────
if ($action === 'forgot_password') {
    header('Content-Type: application/json');
    $b = body();
    $phone = trim($b['phone'] ?? '');
    $code  = trim((string)($b['code'] ?? ''));
    $pass  = (string)($b['password'] ?? '');

    if (!$phone || !$code || !$pass) {
        jsonOut(['ok' => false, 'msg' => 'Mobile number, verification code and new password are required']);
    }

    $phoneKey = canonicalPhone($phone);
    if ($phoneKey === '') {
        jsonOut(['ok' => false, 'msg' => 'Invalid mobile number']);
    }

    if (!preg_match('/^[0-9]{6}$/', $code)) {
        jsonOut(['ok' => false, 'msg' => 'Verification code must be 6 digits']);
    }
    if (strlen($pass) < 6) {
        jsonOut(['ok' => false, 'msg' => 'Password must be at least 6 characters']);
    }

    $sessionReset = $_SESSION['pw_reset'][$phoneKey] ?? null;
    if (!$sessionReset || !is_array($sessionReset)) {
        jsonOut(['ok' => false, 'msg' => 'No verification code request found. Please request a new code.']);
    }
    if ((int)($sessionReset['expires_at'] ?? 0) < time()) {
        unset($_SESSION['pw_reset'][$phoneKey]);
        jsonOut(['ok' => false, 'msg' => 'Verification code expired. Please request a new code.']);
    }

    $attempts = (int)($sessionReset['attempts'] ?? 0) + 1;
    $_SESSION['pw_reset'][$phoneKey]['attempts'] = $attempts;
    if ($attempts > 5) {
        unset($_SESSION['pw_reset'][$phoneKey]);
        jsonOut(['ok' => false, 'msg' => 'Too many attempts. Please request a new verification code.']);
    }

    $codeOk = hash_equals((string)($sessionReset['code_hash'] ?? ''), hash('sha256', $code));
    if (!$codeOk) {
        jsonOut(['ok' => false, 'msg' => 'Invalid verification code']);
    }

    $uid = (int)($sessionReset['user_id'] ?? 0);
    $u = $uid > 0 ? row("SELECT id, email FROM users WHERE id = ?", [$uid]) : null;
    if (!$u) {
        jsonOut(['ok' => false, 'msg' => 'Account not found for this mobile number']);
    }

    $hash = password_hash($pass, PASSWORD_DEFAULT);
    q("UPDATE users SET password = ? WHERE id = ?", [$hash, $u['id']]);
    unset($_SESSION['pw_reset'][$phoneKey]);
    logActivity('Forgot Password Reset', 'auth', 'Mobile verified reset for user #' . $u['id']);
    jsonOut(['ok' => true]);
}

// ── UPDATE PROFILE ────────────────────────────────────────────
if ($action === 'update_profile') {
    header('Content-Type: application/json');
    requireLogin();
    $b = body();
    $u = currentUser();
    $name  = trim($b['name']??'');
    $email = trim($b['email']??'');
    if (!$name||!$email) jsonOut(['ok'=>false,'msg'=>'Name and email required']);
    if ($email !== $u['email']) {
        $ex = row("SELECT id FROM users WHERE email=? AND id!=?",[$email,$u['id']]);
        if ($ex) jsonOut(['ok'=>false,'msg'=>'Email already in use']);
    }
    $updates = ["name=?","email=?"];
    $params  = [$name,$email];
    if (!empty($b['password'])) {
        $updates[] = "password=?";
        $params[]  = password_hash($b['password'], PASSWORD_DEFAULT);
    }
    $params[] = $u['id'];
    q("UPDATE users SET ".implode(',',$updates)." WHERE id=?", $params);
    // Update session
    $_SESSION['sbms_user']['name']  = $name;
    $_SESSION['sbms_user']['email'] = $email;
    jsonOut(['ok'=>true]);
}
