<?php

/**
 * Upload Handler
 * 
 * Handles album creation, file uploads, and deletion operations.
 * All operations require admin privileges.
 */

require_once __DIR__ . '/auth.php';

// Start session for authentication
startSession();

// All operations require admin access
requireAdmin();

// Validate CSRF token for all POST requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!validateCsrfToken($token)) {
        redirectWithError('Invalid security token. Please try again.');
    }
}

// Determine the action
$action = $_POST['action'] ?? $_GET['action'] ?? '';

switch ($action) {
    case 'create_album':
        handleCreateAlbum();
        break;
    case 'upload_images':
        handleUploadImages();
        break;
    case 'delete_image':
        handleDeleteImage();
        break;
    case 'delete_album':
        handleDeleteAlbum();
        break;
    default:
        redirectWithError('Invalid action specified.');
}

/**
 * Sanitize album/folder name
 * Only allows alphanumeric characters, spaces, and underscores
 * 
 * @param string $name The raw name to sanitize
 * @return string Sanitized name
 */
function sanitizeFolderName(string $name): string
{
    // Remove any path traversal attempts
    $name = basename($name);

    // Only allow alphanumeric, spaces, and underscores
    $name = preg_replace('/[^a-zA-Z0-9\s_-]/', '', $name);

    // Trim and collapse multiple spaces
    $name = preg_replace('/\s+/', ' ', trim($name));

    // Limit length
    $name = substr($name, 0, 100);

    return $name;
}

/**
 * Validate that a path is within the albums directory
 * Prevents directory traversal attacks
 * 
 * @param string $path The path to validate
 * @return bool True if path is safe
 */
function isPathSafe(string $path): bool
{
    // Resolve to real path
    $realPath = realpath($path);
    $albumsReal = realpath(ALBUMS_DIR);

    if ($realPath === false || $albumsReal === false) {
        return false;
    }

    // Check that the path starts with albums directory
    return strpos($realPath, $albumsReal) === 0;
}

/**
 * Validate that a proposed path (not yet existing) is within albums
 * 
 * @param string $path The path to validate
 * @return bool True if path would be safe
 */
function isProposedPathSafe(string $path): bool
{
    // Get the parent directory's real path
    $parentPath = dirname($path);
    $realParent = realpath($parentPath);
    $albumsReal = realpath(ALBUMS_DIR);

    if ($realParent === false || $albumsReal === false) {
        return false;
    }

    // Check that parent starts with albums directory
    return strpos($realParent, $albumsReal) === 0 || $realParent === $albumsReal;
}

/**
 * Create a new album (folder)
 */
function handleCreateAlbum(): void
{
    $albumName = $_POST['album_name'] ?? '';

    if (empty($albumName)) {
        redirectWithError('Album name is required.');
    }

    $sanitizedName = sanitizeFolderName($albumName);

    if (empty($sanitizedName)) {
        redirectWithError('Invalid album name. Use only letters, numbers, spaces, and underscores.');
    }

    $albumPath = ALBUMS_DIR . DIRECTORY_SEPARATOR . $sanitizedName;

    // Check if album already exists
    if (is_dir($albumPath)) {
        redirectWithError('An album with this name already exists.');
    }

    // Create the album directory
    if (!mkdir($albumPath, 0755, true)) {
        redirectWithError('Failed to create album. Please check permissions.');
    }

    // Redirect to the new album
    header('Location: index.php?view=dashboard&success=album_created');
    exit;
}

/**
 * Handle multiple image uploads
 */
function handleUploadImages(): void
{
    $albumName = $_POST['album'] ?? '';

    if (empty($albumName)) {
        redirectWithError('Album not specified.');
    }

    $sanitizedAlbum = sanitizeFolderName($albumName);
    $albumPath = ALBUMS_DIR . DIRECTORY_SEPARATOR . $sanitizedAlbum;

    // Verify album exists and is safe
    if (!is_dir($albumPath) || !isPathSafe($albumPath)) {
        redirectWithError('Invalid album specified.');
    }

    // Check if files were uploaded
    if (!isset($_FILES['images']) || empty($_FILES['images']['name'][0])) {
        redirectToAlbum($sanitizedAlbum, 'No files selected for upload.');
    }

    $uploadedCount = 0;
    $errors = [];

    // Process each uploaded file
    $files = $_FILES['images'];
    $fileCount = count($files['name']);

    for ($i = 0; $i < $fileCount; $i++) {
        // Skip empty entries
        if (empty($files['name'][$i])) {
            continue;
        }

        $result = processUploadedFile(
            $files['name'][$i],
            $files['tmp_name'][$i],
            $files['error'][$i],
            $files['size'][$i],
            $albumPath
        );

        if ($result['success']) {
            $uploadedCount++;
        } else {
            $errors[] = $files['name'][$i] . ': ' . $result['message'];
        }
    }

    // Build response message
    $message = '';
    if ($uploadedCount > 0) {
        $message = $uploadedCount . ' file(s) uploaded successfully.';
    }
    if (!empty($errors)) {
        $message .= ' Errors: ' . implode('; ', $errors);
    }

    if ($uploadedCount > 0) {
        redirectToAlbum($sanitizedAlbum, null, $message);
    } else {
        redirectToAlbum($sanitizedAlbum, $message ?: 'No files were uploaded.');
    }
}

/**
 * Process a single uploaded file
 * 
 * @param string $fileName Original filename
 * @param string $tmpName Temporary file path
 * @param int $error Upload error code
 * @param int $size File size
 * @param string $albumPath Destination album path
 * @return array Result with 'success' and optional 'message'
 */
function processUploadedFile(
    string $fileName,
    string $tmpName,
    int $error,
    int $size,
    string $albumPath
): array {
    // Check for upload errors
    if ($error !== UPLOAD_ERR_OK) {
        return [
            'success' => false,
            'message' => getUploadErrorMessage($error)
        ];
    }

    // Validate file size
    if ($size > MAX_FILE_SIZE) {
        return [
            'success' => false,
            'message' => 'File exceeds maximum size of ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB'
        ];
    }

    // Validate file extension
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    if (!in_array($extension, ALLOWED_EXTENSIONS)) {
        return [
            'success' => false,
            'message' => 'File type not allowed. Allowed: ' . implode(', ', ALLOWED_EXTENSIONS)
        ];
    }

    // Validate MIME type using file content
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $tmpName);
    finfo_close($finfo);

    if (!in_array($mimeType, ALLOWED_MIME_TYPES)) {
        return [
            'success' => false,
            'message' => 'Invalid image type detected'
        ];
    }

    // Generate safe filename
    $safeFileName = generateSafeFilename($fileName, $albumPath);
    $destinationPath = $albumPath . DIRECTORY_SEPARATOR . $safeFileName;

    // Move the file
    if (!move_uploaded_file($tmpName, $destinationPath)) {
        return [
            'success' => false,
            'message' => 'Failed to save file'
        ];
    }

    return ['success' => true];
}

/**
 * Generate a safe, unique filename
 * 
 * @param string $originalName Original filename
 * @param string $albumPath Album path for uniqueness check
 * @return string Safe filename
 */
function generateSafeFilename(string $originalName, string $albumPath): string
{
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $baseName = pathinfo($originalName, PATHINFO_FILENAME);

    // Sanitize base name
    $baseName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $baseName);
    $baseName = substr($baseName, 0, 50);

    // Ensure uniqueness
    $fileName = $baseName . '.' . $extension;
    $counter = 1;

    while (file_exists($albumPath . DIRECTORY_SEPARATOR . $fileName)) {
        $fileName = $baseName . '_' . $counter . '.' . $extension;
        $counter++;
    }

    return $fileName;
}

/**
 * Get human-readable upload error message
 * 
 * @param int $errorCode PHP upload error code
 * @return string Error message
 */
function getUploadErrorMessage(int $errorCode): string
{
    $messages = [
        UPLOAD_ERR_INI_SIZE => 'File exceeds server upload limit',
        UPLOAD_ERR_FORM_SIZE => 'File exceeds form upload limit',
        UPLOAD_ERR_PARTIAL => 'File was only partially uploaded',
        UPLOAD_ERR_NO_FILE => 'No file was uploaded',
        UPLOAD_ERR_NO_TMP_DIR => 'Server missing temporary folder',
        UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk',
        UPLOAD_ERR_EXTENSION => 'Upload blocked by extension'
    ];

    return $messages[$errorCode] ?? 'Unknown upload error';
}

/**
 * Delete a single image
 */
function handleDeleteImage(): void
{
    $imagePath = $_POST['path'] ?? '';

    if (empty($imagePath)) {
        redirectWithError('Image path not specified.');
    }

    // Build full path and validate
    $fullPath = ALBUMS_DIR . DIRECTORY_SEPARATOR . $imagePath;

    if (!isPathSafe($fullPath)) {
        redirectWithError('Invalid image path.');
    }

    if (!is_file($fullPath)) {
        redirectWithError('Image not found.');
    }

    // Extract album name for redirect
    $parts = explode(DIRECTORY_SEPARATOR, $imagePath);
    $albumName = $parts[0] ?? '';

    // Delete the file
    if (!unlink($fullPath)) {
        redirectToAlbum($albumName, 'Failed to delete image.');
    }

    redirectToAlbum($albumName, null, 'Image deleted successfully.');
}

/**
 * Delete an entire album and its contents
 */
function handleDeleteAlbum(): void
{
    $albumName = $_POST['album'] ?? '';

    if (empty($albumName)) {
        redirectWithError('Album not specified.');
    }

    $sanitizedName = sanitizeFolderName($albumName);
    $albumPath = ALBUMS_DIR . DIRECTORY_SEPARATOR . $sanitizedName;

    if (!is_dir($albumPath) || !isPathSafe($albumPath)) {
        redirectWithError('Invalid album.');
    }

    // Recursively delete album contents
    if (!deleteDirectory($albumPath)) {
        redirectWithError('Failed to delete album.');
    }

    header('Location: index.php?view=dashboard&success=album_deleted');
    exit;
}

/**
 * Recursively delete a directory and its contents
 * 
 * @param string $dir Directory path
 * @return bool True on success
 */
function deleteDirectory(string $dir): bool
{
    if (!is_dir($dir)) {
        return false;
    }

    $items = scandir($dir);

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $dir . DIRECTORY_SEPARATOR . $item;

        if (is_dir($path)) {
            deleteDirectory($path);
        } else {
            unlink($path);
        }
    }

    return rmdir($dir);
}

/**
 * Redirect to dashboard with error message
 * 
 * @param string $message Error message
 */
function redirectWithError(string $message): void
{
    header('Location: index.php?view=dashboard&error=' . urlencode($message));
    exit;
}

/**
 * Redirect to album view
 * 
 * @param string $album Album name
 * @param string|null $error Error message
 * @param string|null $success Success message
 */
function redirectToAlbum(string $album, ?string $error = null, ?string $success = null): void
{
    $url = 'index.php?view=album&album=' . urlencode($album);

    if ($error) {
        $url .= '&error=' . urlencode($error);
    }
    if ($success) {
        $url .= '&success=' . urlencode($success);
    }

    header('Location: ' . $url);
    exit;
}
