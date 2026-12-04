<?php
/** Dev router for the PHP built-in server ONLY (emulates the .htaccess /admin and /management rewrites).
 *  Production uses .htaccess on Apache/LiteSpeed and never touches this file. */
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/');

// Serve any real file directly (route rewrites only for non-existing paths)
$file = __DIR__ . $uri;
if ($uri !== '/' && file_exists($file) && is_file($file)) return false;

// Static file extension shortcuts
if (preg_match('/\.(css|js|svg|png|jpg|jpeg|gif|webp|ico|woff2?|webmanifest|json)$/i', $uri)) return false;

// Clean slug rewrites (mirror .htaccess): /dashboard?lang=ur -> index.php?r=dashboard&lang=ur
$slug = ltrim($uri, '/');
if ($slug !== '') { $_GET['r'] = $slug; }

require __DIR__ . '/index.php';
