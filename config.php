<?php

/**
 * Configuration File
 * 
 * Contains application settings and password configuration.
 * IMPORTANT: Create secrets.php (not committed) before deploying.
 */

// Error reporting (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

// Timezone
date_default_timezone_set('UTC');

/**
 * Authentication Passwords
 * 
 * Password hashes are loaded from secrets.php.
 * VIEWER_HASH: Users can only view and download images
 * ADMIN_HASH: Users can view, upload, create albums, and delete content
 */
$secrets = require __DIR__ . '/secrets.php';
define('VIEWER_HASH', $secrets['viewer_hash']);
define('ADMIN_HASH', $secrets['admin_hash']);

/**
 * Application Paths
 */
define('BASE_PATH', __DIR__);
define('ALBUMS_DIR', BASE_PATH . DIRECTORY_SEPARATOR . 'albums');

/**
 * Upload Configuration
 */
define('MAX_FILE_SIZE', 100 * 1024 * 1024); // 100MB
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'webp', 'gif']);
define('ALLOWED_MIME_TYPES', [
    'image/jpeg',
    'image/png',
    'image/webp',
    'image/gif'
]);

/**
 * Security Configuration
 */
define('SESSION_NAME', 'photo_vault_session');
define('SESSION_LIFETIME', 36000);
