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
// $imagePath is already decoded by PHP from $_GET
// $imagePath = urldecode($imagePath); // REMOVED: Redundant and causes issues with '+' characters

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

// Handle thumbnail request
$isThumb = isset($_GET['thumb']) && $_GET['thumb'] === '1';

if ($isThumb) {
    // Thumbnail settings
    $thumbWidth = 300; // Max width
    $thumbQuality = 80;

    // Define cache path: /.thumbs/ inside the album folder
    $albumPath = dirname($realPath);
    $thumbsDir = $albumPath . DIRECTORY_SEPARATOR . '.thumbs';
    $thumbPath = $thumbsDir . DIRECTORY_SEPARATOR . basename($realPath);

    // Create thumbs dir if not exists
    if (!is_dir($thumbsDir)) {
        mkdir($thumbsDir, 0755, true);
    }

    // Check if thumbnail needs generation (doesn't exist or older than source)
    if (!file_exists($thumbPath) || filemtime($thumbPath) < filemtime($realPath)) {
        // Attempt to create thumbnail
        try {
            $srcImage = null;
            switch ($mimeType) {
                case 'image/jpeg':
                    $srcImage = imagecreatefromjpeg($realPath);
                    break;
                case 'image/png':
                    $srcImage = imagecreatefrompng($realPath);
                    break;
                case 'image/webp':
                    $srcImage = imagecreatefromwebp($realPath);
                    break;
                case 'image/gif':
                    $srcImage = imagecreatefromgif($realPath);
                    break;
            }

            if ($srcImage) {
                $width = imagesx($srcImage);
                $height = imagesy($srcImage);

                // Calculate new dimensions
                $ratio = $height / $width;
                $newWidth = $thumbWidth;
                $newHeight = $newWidth * $ratio;

                // Create new image
                $thumbImage = imagecreatetruecolor($newWidth, $newHeight);

                // Preserve transparency for PNG/WebP/GIF
                if ($mimeType == 'image/png' || $mimeType == 'image/webp' || $mimeType == 'image/gif') {
                    imagecolortransparent($thumbImage, imagecolorallocatealpha($thumbImage, 0, 0, 0, 127));
                    imagealphablending($thumbImage, false);
                    imagesavealpha($thumbImage, true);
                }

                // Resize
                imagecopyresampled($thumbImage, $srcImage, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

                // Save to cache
                if ($mimeType == 'image/png') {
                    imagepng($thumbImage, $thumbPath, 9);
                } elseif ($mimeType == 'image/gif') {
                    imagegif($thumbImage, $thumbPath);
                } else {
                    imagejpeg($thumbImage, $thumbPath, $thumbQuality); // Default to JPG for others
                }

                imagedestroy($srcImage);
                imagedestroy($thumbImage);
            }
        } catch (Throwable $e) {
            // If generation fails (e.g., GD missing or memory limit), fall back to original
            error_log("Thumbnail generation failed: " . $e->getMessage());
        }
    }

    // If cache exists (or was just created), serve it
    if (file_exists($thumbPath)) {
        $realPath = $thumbPath;
        // Update size/time/mime for the thumbnail
        $fileSize = filesize($realPath);
        $lastModified = filemtime($realPath);
        // Mime type might change if we force JPG, but here we kept format usually.
        // Re-check mime of the thumb to be safe (e.g. if we want to force JPEG for thumbs later)
        // For now trusting it matches extension or is compatible.
    }
}

// Get file info
$fileSize = filesize($realPath);
$fileName = basename($realPath);
$lastModified = filemtime($realPath);

// Handle download request
$download = isset($_GET['download']) && $_GET['download'] === '1';

// Close session to release lock and allow concurrent image loading
session_write_close();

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
