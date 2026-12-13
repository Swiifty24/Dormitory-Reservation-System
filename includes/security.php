<?php
ini_set('display_errors', '0');
ini_set('log_errors', '1');

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}

const SESSION_IDLE_TIMEOUT = 1800; // 30 minutes
const LOGIN_MAX_FAILURES = 5;
const LOGIN_WINDOW_MINUTES = 10;

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$now = time();
if (!empty($_SESSION['last_activity'])
    && ($now - (int)$_SESSION['last_activity']) > SESSION_IDLE_TIMEOUT) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    session_destroy();
    session_start();
    session_regenerate_id(true);
}
$_SESSION['last_activity'] = $now;

/**
 * Returns the client IP address from REMOTE_ADDR, truncated to column length.
 */
function login_client_ip(): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return is_string($ip) ? substr(trim($ip), 0, 45) : '';
}

/**
 * Returns true when email+IP has reached 5 failed logins in the last 10 minutes.
 */
function login_is_throttled(PDO $pdo, string $email, string $ip): bool {
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE email = ? AND ip = ?
               AND attempted_at >= (NOW() - INTERVAL ' . LOGIN_WINDOW_MINUTES . ' MINUTE)'
        );
        $stmt->execute([substr(strtolower(trim($email)), 0, 100), substr($ip, 0, 45)]);
        return (int)$stmt->fetchColumn() >= LOGIN_MAX_FAILURES;
    } catch (Throwable $e) {
        error_log('login_is_throttled failed: ' . $e->getMessage());
        return false;
    }
}

/**
 * Records a failed login attempt for throttling.
 */
function login_record_failure(PDO $pdo, string $email, string $ip): void {
    try {
        $stmt = $pdo->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)');
        $stmt->execute([substr(strtolower(trim($email)), 0, 100), substr($ip, 0, 45)]);
    } catch (Throwable $e) {
        error_log('login_record_failure failed: ' . $e->getMessage());
    }
}

/**
 * Clears recent login failure records for email+IP after a successful sign-in.
 */
function login_clear_failures(PDO $pdo, string $email, string $ip): void {
    try {
        $stmt = $pdo->prepare('DELETE FROM login_attempts WHERE email = ? AND ip = ?');
        $stmt->execute([substr(strtolower(trim($email)), 0, 100), substr($ip, 0, 45)]);
    } catch (Throwable $e) {
        error_log('login_clear_failures failed: ' . $e->getMessage());
    }
}
