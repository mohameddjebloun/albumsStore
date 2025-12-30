<?php

/**
 * Image Proxy / Viewer
 * 
 * Securely serves images to authenticated users.
 * Prevents direct access to images by validating session and path.
 */

require_once __DIR__ . '/auth.php';

// Start session for authentication
startSession();

// Require login to view any images
requireLogin();

// Get the requested image path
$imagePath = $_GET['img'] ?? '';

if (empty($imagePath)) {
    http_response_code(400);
    exit('Bad Request: No image specified');
}

// Decode URL-encoded path
$imagePath = urldecode($imagePath);

// Build full path
$fullPath = ALBUMS_DIR . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $imagePath);

// Validate path is within albums directory
$realPath = realpath($fullPath);
$albumsReal = realpath(ALBUMS_DIR);

if ($realPath === false || $albumsReal === false) {
    http_response_code(404);
    exit('Not Found');
}

if (strpos($realPath, $albumsReal) !== 0) {
    http_response_code(403);
    exit('Forbidden: Access denied');
}

// Check file exists and is a file
if (!is_file($realPath)) {
    http_response_code(404);
    exit('Not Found');
}

// Validate it's an image
$finfo = finfo_open(FILEINFO_MIME_TYPE);
$mimeType = finfo_file($finfo, $realPath);
finfo_close($finfo);

if (!in_array($mimeType, ALLOWED_MIME_TYPES)) {
    http_response_code(403);
    exit('Forbidden: Not an image');
}

// Get file info
$fileSize = filesize($realPath);
$fileName = basename($realPath);
$lastModified = filemtime($realPath);

// Handle download request
$download = isset($_GET['download']) && $_GET['download'] === '1';

// Set headers
header('Content-Type: ' . $mimeType);
header('Content-Length: ' . $fileSize);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
header('Cache-Control: private, max-age=3600');

if ($download) {
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
} else {
    header('Content-Disposition: inline; filename="' . $fileName . '"');
}

// Output the file
readfile($realPath);
exit;
