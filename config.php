<?php
/**
 * Configuration File
 * 
 * Contains application settings and password configuration.
 * IMPORTANT: Change these passwords before deploying to production!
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
 * VIEWER_PASS: Users can only view and download images
 * ADMIN_PASS: Users can view, upload, create albums, and delete content
 */
define('VIEWER_PASS', 'viewer123');
define('ADMIN_PASS', 'admin456');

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
define('SESSION_LIFETIME', 3600); // 1 hour
