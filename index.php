<?php

/**
 * Photo Vault - Main Application
 * 
 * Single-page application entry point handling routing and all views.
 */

require_once __DIR__ . '/auth.php';

// Initialize session
startSession();

// Handle POST requests (login/logout)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handlePostRequest();
}

// Determine current view
$view = $_GET['view'] ?? 'dashboard';

// Require login for all views except login page
if ($view !== 'login' && !isLoggedIn()) {
    $view = 'login';
}

// Generate CSRF token for forms
$csrfToken = generateCsrfToken();

/**
 * Handle POST requests (login/logout)
 */
function handlePostRequest(): void
{
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'login':
            $password = $_POST['password'] ?? '';
            $result = login($password);

            if ($result['success']) {
                header('Location: index.php?view=dashboard');
                exit;
            } else {
                header('Location: index.php?view=login&error=' . urlencode($result['message']));
                exit;
            }
            break;

        case 'logout':
            logout();
            header('Location: index.php?view=login&message=logged_out');
            exit;
            break;
    }
}

/**
 * Get list of albums (folders in albums directory)
 * 
 * @return array List of album info arrays
 */
function getAlbums(): array
{
    $albums = [];

    if (!is_dir(ALBUMS_DIR)) {
        mkdir(ALBUMS_DIR, 0755, true);
    }

    $items = scandir(ALBUMS_DIR);

    foreach ($items as $item) {
        if ($item === '.' || $item === '..' || $item === '.htaccess') {
            continue;
        }

        $path = ALBUMS_DIR . DIRECTORY_SEPARATOR . $item;

        if (is_dir($path)) {
            // Count images in album
            $images = getAlbumImages($item);
            $thumbnail = !empty($images) ? $images[0]['path'] : null;

            $albums[] = [
                'name' => $item,
                'count' => count($images),
                'thumbnail' => $thumbnail
            ];
        }
    }

    // Sort alphabetically
    usort($albums, function ($a, $b) {
        return strcasecmp($a['name'], $b['name']);
    });

    return $albums;
}

/**
 * Get images in a specific album
 * 
 * @param string $albumName Album folder name
 * @return array List of image info arrays
 */
function getAlbumImages(string $albumName): array
{
    $images = [];
    $albumPath = ALBUMS_DIR . DIRECTORY_SEPARATOR . $albumName;

    if (!is_dir($albumPath)) {
        return $images;
    }

    $items = scandir($albumPath);

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $path = $albumPath . DIRECTORY_SEPARATOR . $item;

        if (!is_file($path)) {
            continue;
        }

        // Check extension
        $extension = strtolower(pathinfo($item, PATHINFO_EXTENSION));
        if (!in_array($extension, ALLOWED_EXTENSIONS)) {
            continue;
        }

        $images[] = [
            'name' => $item,
            'path' => $albumName . '/' . $item,
            'size' => filesize($path),
            'modified' => filemtime($path)
        ];
    }

    // Sort by modified date, newest first
    usort($images, function ($a, $b) {
        return $b['modified'] - $a['modified'];
    });

    return $images;
}

/**
 * Format file size for display
 * 
 * @param int $bytes Size in bytes
 * @return string Formatted size
 */
function formatFileSize(int $bytes): string
{
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    }
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    }
    return $bytes . ' bytes';
}

/**
 * Escape HTML for safe output
 * 
 * @param string $text Text to escape
 * @return string Escaped text
 */
function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// Get messages
$error = $_GET['error'] ?? null;
$success = $_GET['success'] ?? null;
$message = $_GET['message'] ?? null;

?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Family Photo Vault - Secure photo storage">
    <title>Photo Vault<?php echo $view !== 'login' ? ' - ' . ucfirst($view) : ''; ?></title>
    <link rel="stylesheet" href="style.css">
</head>

<body>
    <?php if ($view === 'login'): ?>
        <!-- Login View -->
        <div class="login-container">
            <div class="login-card">
                <div class="login-header">
                    <div class="logo">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="3" width="18" height="18" rx="2" ry="2" />
                            <circle cx="8.5" cy="8.5" r="1.5" />
                            <polyline points="21 15 16 10 5 21" />
                        </svg>
                    </div>
                    <h1>Photo Vault</h1>
                    <p>Enter your password to continue</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-error"><?php echo e($error); ?></div>
                <?php endif; ?>

                <?php if ($message === 'logged_out'): ?>
                    <div class="alert alert-success">You have been logged out successfully.</div>
                <?php endif; ?>

                <form method="POST" action="index.php" class="login-form">
                    <input type="hidden" name="action" value="login">

                    <div class="form-group">
                        <label for="password">Password</label>
                        <input type="password"
                            id="password"
                            name="password"
                            placeholder="Enter your password"
                            required
                            autofocus>
                    </div>

                    <button type="submit" class="btn btn-primary btn-block">
                        <span>Sign In</span>
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 12h14M12 5l7 7-7 7" />
                        </svg>
                    </button>
                </form>
            </div>
        </div>

    <?php else: ?>
        <!-- Main App Layout -->
        <div class="app-container">
            <!-- Header -->
            <header class="app-header">
                <div class="header-left">
                    <a href="index.php?view=dashboard" class="logo-link">
                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <rect x="3" y="3" width="18" height="18" rx="2" ry="2" />
                            <circle cx="8.5" cy="8.5" r="1.5" />
                            <polyline points="21 15 16 10 5 21" />
                        </svg>
                        <span>Photo Vault</span>
                    </a>
                </div>

                <div class="header-right">
                    <span class="user-role <?php echo isAdmin() ? 'role-admin' : 'role-viewer'; ?>">
                        <?php echo isAdmin() ? 'Admin' : 'Viewer'; ?>
                    </span>
                    <form method="POST" action="index.php" class="logout-form">
                        <input type="hidden" name="action" value="logout">
                        <button type="submit" class="btn btn-ghost btn-sm">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                                <polyline points="16 17 21 12 16 7" />
                                <line x1="21" y1="12" x2="9" y2="12" />
                            </svg>
                            <span>Logout</span>
                        </button>
                    </form>
                </div>
            </header>

            <!-- Main Content -->
            <main class="app-main">
                <?php if ($error): ?>
                    <div class="alert alert-error"><?php echo e($error); ?></div>
                <?php endif; ?>

                <?php if ($success): ?>
                    <div class="alert alert-success">
                        <?php
                        switch ($success) {
                            case 'album_created':
                                echo 'Album created successfully!';
                                break;
                            case 'album_deleted':
                                echo 'Album deleted successfully!';
                                break;
                            default:
                                echo e($success);
                        }
                        ?>
                    </div>
                <?php endif; ?>

                <?php if ($view === 'dashboard'): ?>
                    <!-- Dashboard View -->
                    <div class="page-header">
                        <h2>Albums</h2>
                        <?php if (isAdmin()): ?>
                            <button type="button" class="btn btn-primary" onclick="openModal('createAlbumModal')">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z" />
                                    <line x1="12" y1="11" x2="12" y2="17" />
                                    <line x1="9" y1="14" x2="15" y2="14" />
                                </svg>
                                <span>Create Album</span>
                            </button>
                        <?php endif; ?>
                    </div>

                    <?php
                    $albums = getAlbums();
                    if (empty($albums)):
                    ?>
                        <div class="empty-state">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z" />
                            </svg>
                            <h3>No Albums Yet</h3>
                            <p><?php echo isAdmin() ? 'Click "Create Album" to get started.' : 'No albums have been created yet.'; ?></p>
                        </div>
                    <?php else: ?>
                        <div class="album-grid">
                            <?php foreach ($albums as $album): ?>
                                <div class="album-card">
                                    <a href="index.php?view=album&album=<?php echo urlencode($album['name']); ?>" class="album-link">
                                        <div class="album-thumbnail">
                                            <?php if ($album['thumbnail']): ?>
                                                <img src="view.php?img=<?php echo urlencode($album['thumbnail']); ?>"
                                                    alt="<?php echo e($album['name']); ?>"
                                                    loading="lazy">
                                            <?php else: ?>
                                                <div class="album-placeholder">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <rect x="3" y="3" width="18" height="18" rx="2" ry="2" />
                                                        <circle cx="8.5" cy="8.5" r="1.5" />
                                                        <polyline points="21 15 16 10 5 21" />
                                                    </svg>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                        <div class="album-info">
                                            <h3><?php echo e($album['name']); ?></h3>
                                            <span class="album-count"><?php echo $album['count']; ?> photo<?php echo $album['count'] !== 1 ? 's' : ''; ?></span>
                                        </div>
                                    </a>
                                    <?php if (isAdmin()): ?>
                                        <button type="button"
                                            class="btn btn-icon btn-danger album-delete"
                                            onclick="confirmDeleteAlbum('<?php echo e($album['name']); ?>')"
                                            title="Delete album">
                                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <polyline points="3 6 5 6 21 6" />
                                                <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
                                            </svg>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                <?php elseif ($view === 'album'): ?>
                    <!-- Album View -->
                    <?php
                    $albumName = $_GET['album'] ?? '';
                    $sanitizedAlbum = preg_replace('/[^a-zA-Z0-9\s_-]/', '', $albumName);
                    $images = getAlbumImages($sanitizedAlbum);
                    ?>

                    <div class="page-header">
                        <div class="breadcrumb">
                            <a href="index.php?view=dashboard">Albums</a>
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <polyline points="9 18 15 12 9 6" />
                            </svg>
                            <span><?php echo e($sanitizedAlbum); ?></span>
                        </div>

                        <?php if (isAdmin()): ?>
                            <button type="button" class="btn btn-primary" onclick="openModal('uploadModal')">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                    <polyline points="17 8 12 3 7 8" />
                                    <line x1="12" y1="3" x2="12" y2="15" />
                                </svg>
                                <span>Upload Photos</span>
                            </button>
                        <?php endif; ?>
                    </div>

                    <?php if (empty($images)): ?>
                        <div class="empty-state">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="3" width="18" height="18" rx="2" ry="2" />
                                <circle cx="8.5" cy="8.5" r="1.5" />
                                <polyline points="21 15 16 10 5 21" />
                            </svg>
                            <h3>No Photos Yet</h3>
                            <p><?php echo isAdmin() ? 'Click "Upload Photos" to add images to this album.' : 'This album is empty.'; ?></p>
                        </div>
                    <?php else: ?>
                        <div class="image-grid">
                            <?php foreach ($images as $image): ?>
                                <div class="image-card">
                                    <div class="image-wrapper" onclick="openLightbox('<?php echo e($image['path']); ?>', '<?php echo e($image['name']); ?>')">
                                        <img src="view.php?img=<?php echo urlencode($image['path']); ?>"
                                            alt="<?php echo e($image['name']); ?>"
                                            loading="lazy">
                                    </div>
                                    <div class="image-overlay">
                                        <span class="image-name" title="<?php echo e($image['name']); ?>"><?php echo e($image['name']); ?></span>
                                        <div class="image-actions">
                                            <a href="view.php?img=<?php echo urlencode($image['path']); ?>&download=1"
                                                class="btn btn-icon btn-sm"
                                                title="Download">
                                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                                    <polyline points="7 10 12 15 17 10" />
                                                    <line x1="12" y1="15" x2="12" y2="3" />
                                                </svg>
                                            </a>
                                            <?php if (isAdmin()): ?>
                                                <button type="button"
                                                    class="btn btn-icon btn-sm btn-danger"
                                                    onclick="event.stopPropagation(); confirmDeleteImage('<?php echo e($image['path']); ?>', '<?php echo e($sanitizedAlbum); ?>')"
                                                    title="Delete">
                                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <polyline points="3 6 5 6 21 6" />
                                                        <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2" />
                                                    </svg>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                <?php endif; ?>
            </main>
        </div>

        <!-- Modals -->
        <?php if (isAdmin()): ?>
            <!-- Create Album Modal -->
            <div id="createAlbumModal" class="modal" onclick="closeModal('createAlbumModal', event)">
                <div class="modal-content" onclick="event.stopPropagation()">
                    <div class="modal-header">
                        <h3>Create New Album</h3>
                        <button type="button" class="btn btn-icon btn-ghost" onclick="closeModal('createAlbumModal')">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="18" y1="6" x2="6" y2="18" />
                                <line x1="6" y1="6" x2="18" y2="18" />
                            </svg>
                        </button>
                    </div>
                    <form method="POST" action="upload.php">
                        <input type="hidden" name="action" value="create_album">
                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

                        <div class="modal-body">
                            <div class="form-group">
                                <label for="album_name">Album Name</label>
                                <input type="text"
                                    id="album_name"
                                    name="album_name"
                                    placeholder="e.g., Summer Vacation 2024"
                                    pattern="[a-zA-Z0-9\s_-]+"
                                    maxlength="100"
                                    required>
                                <small>Only letters, numbers, spaces, underscores, and hyphens allowed.</small>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-ghost" onclick="closeModal('createAlbumModal')">Cancel</button>
                            <button type="submit" class="btn btn-primary">Create Album</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Upload Modal -->
            <?php if ($view === 'album'): ?>
                <div id="uploadModal" class="modal" onclick="closeModal('uploadModal', event)">
                    <div class="modal-content" onclick="event.stopPropagation()">
                        <div class="modal-header">
                            <h3>Upload Photos</h3>
                            <button type="button" class="btn btn-icon btn-ghost" onclick="closeModal('uploadModal')">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <line x1="18" y1="6" x2="6" y2="18" />
                                    <line x1="6" y1="6" x2="18" y2="18" />
                                </svg>
                            </button>
                        </div>
                        <form method="POST" action="upload.php" enctype="multipart/form-data" id="uploadForm">
                            <input type="hidden" name="action" value="upload_images">
                            <input type="hidden" name="album" value="<?php echo e($sanitizedAlbum); ?>">
                            <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

                            <div class="modal-body">
                                <div class="upload-zone" id="uploadZone">
                                    <input type="file"
                                        id="images"
                                        name="images[]"
                                        accept="image/jpeg,image/png,image/webp,image/gif"
                                        multiple
                                        required>
                                    <div class="upload-zone-content">
                                        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                                            <polyline points="17 8 12 3 7 8" />
                                            <line x1="12" y1="3" x2="12" y2="15" />
                                        </svg>
                                        <p>Drag & drop images here or click to browse</p>
                                        <span>Supports: JPG, PNG, WebP, GIF (max 100MB each)</span>
                                    </div>
                                </div>
                                <div id="fileList" class="file-list"></div>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-ghost" onclick="closeModal('uploadModal')">Cancel</button>
                                <button type="submit" class="btn btn-primary">Upload</button>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Delete Confirmation Modal -->
            <div id="deleteModal" class="modal" onclick="closeModal('deleteModal', event)">
                <div class="modal-content modal-small" onclick="event.stopPropagation()">
                    <div class="modal-header">
                        <h3>Confirm Delete</h3>
                        <button type="button" class="btn btn-icon btn-ghost" onclick="closeModal('deleteModal')">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="18" y1="6" x2="6" y2="18" />
                                <line x1="6" y1="6" x2="18" y2="18" />
                            </svg>
                        </button>
                    </div>
                    <form method="POST" action="upload.php" id="deleteForm">
                        <input type="hidden" name="action" id="deleteAction">
                        <input type="hidden" name="path" id="deletePath">
                        <input type="hidden" name="album" id="deleteAlbum">
                        <input type="hidden" name="csrf_token" value="<?php echo e($csrfToken); ?>">

                        <div class="modal-body">
                            <p id="deleteMessage">Are you sure you want to delete this item?</p>
                            <p class="text-danger"><strong>This action cannot be undone.</strong></p>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-ghost" onclick="closeModal('deleteModal')">Cancel</button>
                            <button type="submit" class="btn btn-danger">Delete</button>
                        </div>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <!-- Lightbox -->
        <div id="lightbox" class="lightbox" onclick="closeLightbox(event)">
            <button type="button" class="lightbox-close" onclick="closeLightbox()">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="18" y1="6" x2="6" y2="18" />
                    <line x1="6" y1="6" x2="18" y2="18" />
                </svg>
            </button>
            <div class="lightbox-content" onclick="event.stopPropagation()">
                <img id="lightboxImage" src="" alt="">
            </div>
            <div class="lightbox-info">
                <span id="lightboxName"></span>
                <a id="lightboxDownload" href="" class="btn btn-ghost btn-sm">
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4" />
                        <polyline points="7 10 12 15 17 10" />
                        <line x1="12" y1="15" x2="12" y2="3" />
                    </svg>
                    <span>Download</span>
                </a>
            </div>
        </div>

    <?php endif; ?>

    <script>
        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeModal(modalId, event) {
            if (event && event.target !== event.currentTarget) return;
            document.getElementById(modalId).classList.remove('active');
            document.body.style.overflow = '';
        }

        // Delete confirmation
        function confirmDeleteImage(path, album) {
            document.getElementById('deleteAction').value = 'delete_image';
            document.getElementById('deletePath').value = path;
            document.getElementById('deleteAlbum').value = album;
            document.getElementById('deleteMessage').textContent = 'Are you sure you want to delete this image?';
            openModal('deleteModal');
        }

        function confirmDeleteAlbum(albumName) {
            document.getElementById('deleteAction').value = 'delete_album';
            document.getElementById('deleteAlbum').value = albumName;
            document.getElementById('deletePath').value = '';
            document.getElementById('deleteMessage').textContent = 'Are you sure you want to delete the album "' + albumName + '" and all its photos?';
            openModal('deleteModal');
        }

        // Lightbox functions
        function openLightbox(path, name) {
            const lightbox = document.getElementById('lightbox');
            const img = document.getElementById('lightboxImage');
            const nameEl = document.getElementById('lightboxName');
            const downloadLink = document.getElementById('lightboxDownload');

            img.src = 'view.php?img=' + encodeURIComponent(path);
            nameEl.textContent = name;
            downloadLink.href = 'view.php?img=' + encodeURIComponent(path) + '&download=1';

            lightbox.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        function closeLightbox(event) {
            if (event && event.target !== event.currentTarget) return;
            document.getElementById('lightbox').classList.remove('active');
            document.body.style.overflow = '';
        }

        // Keyboard navigation
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal.active, .lightbox.active').forEach(function(el) {
                    el.classList.remove('active');
                });
                document.body.style.overflow = '';
            }
        });

        // File upload preview
        const fileInput = document.getElementById('images');
        if (fileInput) {
            fileInput.addEventListener('change', function() {
                const fileList = document.getElementById('fileList');
                fileList.innerHTML = '';

                Array.from(this.files).forEach(function(file) {
                    const item = document.createElement('div');
                    item.className = 'file-item';
                    item.innerHTML = '<span class="file-name">' + escapeHtml(file.name) + '</span>' +
                        '<span class="file-size">' + formatFileSize(file.size) + '</span>';
                    fileList.appendChild(item);
                });
            });
        }

        // Drag and drop
        const uploadZone = document.getElementById('uploadZone');
        if (uploadZone) {
            ['dragenter', 'dragover'].forEach(function(eventName) {
                uploadZone.addEventListener(eventName, function(e) {
                    e.preventDefault();
                    uploadZone.classList.add('dragover');
                });
            });

            ['dragleave', 'drop'].forEach(function(eventName) {
                uploadZone.addEventListener(eventName, function(e) {
                    e.preventDefault();
                    uploadZone.classList.remove('dragover');
                });
            });

            uploadZone.addEventListener('drop', function(e) {
                if (fileInput && e.dataTransfer.files.length) {
                    fileInput.files = e.dataTransfer.files;
                    fileInput.dispatchEvent(new Event('change'));
                }
            });
        }

        // Helper functions
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function formatFileSize(bytes) {
            if (bytes >= 1073741824) return (bytes / 1073741824).toFixed(2) + ' GB';
            if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
            if (bytes >= 1024) return (bytes / 1024).toFixed(2) + ' KB';
            return bytes + ' bytes';
        }
    </script>
</body>

</html>