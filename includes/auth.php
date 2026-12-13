<?php
require_once __DIR__ . '/security.php';

/**
 * Returns current authenticated user session data or null if guest.
 */
function current_user(): ?array {
    if (!empty($_SESSION['user_id']) && !empty($_SESSION['role'])) {
        $role = (string)$_SESSION['role'];
        if (!in_array($role, ['student', 'user', 'admin'], true)) {
            return null;
        }
        return [
            'id'   => (int)$_SESSION['user_id'],
            'role' => $role === 'admin' ? 'admin' : 'student',
        ];
    }
    return null;
}

/**
 * Ensures user is authenticated; sends guests to the public login page.
 */
function require_login(): void {
    if (!current_user()) {
        $redirect = '/login.php';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        if ($uri !== '' && str_starts_with($uri, '/') && !str_starts_with($uri, '//')) {
            $redirect .= '?redirect=' . urlencode($uri);
        }
        header('Location: ' . $redirect);
        exit;
    }
}

/**
 * Enforces role authorization (e.g. 'admin').
 */
function require_role(string $role): void {
    $user = current_user();
    if (!$user) {
        header('Location: ' . ($role === 'admin' ? '/admin/login.php' : '/login.php'));
        exit;
    }
    if ($user['role'] !== $role) {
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

/** Short usernames stored as emails in the users table. */
const ADMIN_USERNAME = 'admin';
const ADMIN_USERNAME_EMAIL = 'admin@dorm.local';
const TEST_USERNAME = 'test';
const TEST_USER_EMAIL = 'test@dorm.local';

/**
 * Accepts a short username ('admin' or 'test') or a normal email address.
 */
function valid_login_identifier(string $identifier): bool {
    $identifier = strtolower(trim($identifier));
    return $identifier === ADMIN_USERNAME || $identifier === TEST_USERNAME
        || filter_var($identifier, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Converts a short username to the email stored in the users table.
 */
function normalize_login_identifier(string $identifier): string {
    $identifier = strtolower(trim($identifier));
    if ($identifier === ADMIN_USERNAME) {
        return ADMIN_USERNAME_EMAIL;
    }
    if ($identifier === TEST_USERNAME) {
        return TEST_USER_EMAIL;
    }
    return $identifier;
}

