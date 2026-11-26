<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Returns current authenticated user session data or null if guest.
 */
function current_user(): ?array {
    if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
        $role = (string)$_SESSION['role'];
        if (!in_array($role, ['student', 'admin'], true)) {
            return null;
        }
        return [
            'id'   => (int)$_SESSION['user_id'],
            'role' => $role,
        ];
    }
    return null;
}

/**
 * Ensures user is authenticated; redirects to admin login if not.
 */
function require_login(): void {
    if (!current_user()) {
        header('Location: /admin/login.php');
        exit;
    }
}

/**
 * Enforces role authorization (e.g. 'admin').
 */
function require_role(string $role): void {
    require_login();
    $user = current_user();
    if (!$user || $user['role'] !== $role) {
        http_response_code(403);
        echo 'Access denied: insufficient permissions.';
        exit;
    }
}

/**
 * Returns or generates a CSRF session token.
 */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verifies a submitted CSRF token against session token.
 */
function csrf_verify(?string $token): bool {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/** Short admin username stored as this email in the users table. */
const ADMIN_USERNAME = 'admin';
const ADMIN_USERNAME_EMAIL = 'admin@dorm.local';

/**
 * Accepts the short admin username or a normal email address.
 */
function valid_login_identifier(string $identifier): bool {
    $identifier = strtolower(trim($identifier));
    return $identifier === ADMIN_USERNAME || filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Converts the short admin username to the email stored in the users table.
 */
function normalize_login_identifier(string $identifier): string {
    $identifier = strtolower(trim($identifier));
    return $identifier === ADMIN_USERNAME ? ADMIN_USERNAME_EMAIL : $identifier;
}

