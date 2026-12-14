<?php

/**
 * Authentication Handler
 * 
 * Manages user sessions, login, logout, and permission checks.
 */

require_once __DIR__ . '/config.php';

/**
 * Initialize secure session with proper settings
 */
function startSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        // Session cookie settings
        session_set_cookie_params([
            'lifetime' => SESSION_LIFETIME,
            'path' => '/',
            'domain' => '',
            'secure' => isset($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Strict'
        ]);

        session_name(SESSION_NAME);
        session_start();
    }
}

/**
 * Generate CSRF token for form protection
 * 
 * @return string The CSRF token
 */
function generateCsrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF token from form submission
 * 
 * @param string $token The token to validate
 * @return bool True if valid
 */
function validateCsrfToken(string $token): bool
{
    return isset($_SESSION['csrf_token']) &&
        hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Attempt to log in with the provided password
 * 
 * @param string $password The password to check
 * @return array Result with 'success' and 'message'/'role'
 */
function login(string $password): array
{
    // Check admin password first (more privileged)
    if (password_verify($password, ADMIN_HASH)) {
        // Regenerate session ID to prevent fixation
        session_regenerate_id(true);

        $_SESSION['logged_in'] = true;
        $_SESSION['role'] = 'admin';
        $_SESSION['login_time'] = time();

        return [
            'success' => true,
            'role' => 'admin'
        ];
    }

    // Check viewer password
    if (password_verify($password, VIEWER_HASH)) {
        session_regenerate_id(true);

        $_SESSION['logged_in'] = true;
        $_SESSION['role'] = 'viewer';
        $_SESSION['login_time'] = time();

        return [
            'success' => true,
            'role' => 'viewer'
        ];
    }

    sleep(1);

    return [
        'success' => false,
        'message' => 'Invalid password. Please try again.'
    ];
}

/**
 * Log out the current user
 */
function logout(): void
{
    // Clear session data
    $_SESSION = [];

    // Delete session cookie
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    // Destroy session
    session_destroy();
}

/**
 * Check if user is currently logged in
 * 
 * @return bool True if logged in
 */
function isLoggedIn(): bool
{
    if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
        return false;
    }

    // Check session timeout
    if (
        isset($_SESSION['login_time']) &&
        (time() - $_SESSION['login_time']) > SESSION_LIFETIME
    ) {
        logout();
        return false;
    }

    return true;
}

/**
 * Check if current user has admin privileges
 * 
 * @return bool True if admin
 */
function isAdmin(): bool
{
    return isLoggedIn() &&
        isset($_SESSION['role']) &&
        $_SESSION['role'] === 'admin';
}

/**
 * Get current user's role
 * 
 * @return string|null The role or null if not logged in
 */
function getRole(): ?string
{
    return isLoggedIn() ? ($_SESSION['role'] ?? null) : null;
}

/**
 * Require user to be logged in, redirect to login if not
 */
function requireLogin(): void
{
    if (!isLoggedIn()) {
        header('Location: index.php?view=login');
        exit;
    }
}

/**
 * Require user to be admin, redirect if not
 */
function requireAdmin(): void
{
    requireLogin();
    if (!isAdmin()) {
        header('Location: index.php?view=dashboard&error=unauthorized');
        exit;
    }
}
