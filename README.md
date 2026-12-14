# FamilyVault

A private photo vault I built for my family so more than 60 relatives could share and download photos in one place, without social media and without paying for cloud storage.

Built in vanilla PHP with no framework and no database, so it runs on any cheap shared host.

## Features

- **Two access levels:** viewers browse and download, admins create albums, upload and delete.
- **Albums:** folders on disk, one per event, with photo counts and a cover image.
- **Bulk uploads:** several photos at once (20 files by PHP's default), up to 100 MB per upload in total, checked by extension and by real file type.
- **On-demand thumbnails:** generated with GD the first time a photo is viewed, then cached next to the album.
- **Protected images:** every photo is served through a PHP proxy that checks the session first.

## Security

- Passwords stored as hashes outside the repo and checked with password_verify
- Session cookies with HttpOnly and SameSite=Strict, session ID regenerated on login
- CSRF tokens on every admin action
- Path checks on every file access to block directory traversal
- Escaped output, security headers and no directory listing

## Stack

PHP 8, GD, Apache (.htaccess), shared hosting with .user.ini

## Setup

1. Upload the files to your host.
2. Make a hash for the viewer password and another for the admin password:
   `php -r "echo password_hash('your-password', PASSWORD_DEFAULT);"`
3. Create secrets.php next to config.php and paste in the two hashes, keeping the single quotes:
   ```php
   <?php
   return [
       'viewer_hash' => 'paste the viewer hash here',
       'admin_hash'  => 'paste the admin hash here',
   ];
   ```
4. Check that albums/.htaccess was uploaded (it blocks direct access to photos) and that the albums folder is writable.
5. Open the site and sign in with the admin password.

## Why I built it

Our family photos were spread across WhatsApp groups and phones, and good quality copies kept getting lost. This keeps them in one private place that everyone can open from a link.
