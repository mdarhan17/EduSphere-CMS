<?php
/**
 * Course Management System - Application configuration
 * Edit the values below to match your XAMPP / server setup.
 */

// ---- Database -------------------------------------------------------------
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'cms_lms');
define('DB_USER', 'root');
define('DB_PASS', '');          // XAMPP default: empty password

// ---- Application ----------------------------------------------------------
define('APP_NAME', 'EduSphere CMS');
define('APP_ENV', 'development');   // 'development' shows reset links on screen; use 'production' when live
define('APP_TIMEZONE', 'Asia/Kolkata');

// Leave empty to auto-detect (works for http://localhost/cms/ and sub-folders).
// Set manually if needed, e.g. define('BASE_URL', '/cms');
define('BASE_URL_OVERRIDE', '');

// ---- Security -------------------------------------------------------------
define('SESSION_NAME', 'CMSSESSID');
define('SESSION_IDLE_TIMEOUT', 7200);     // seconds of inactivity before auto logout
define('LOGIN_MAX_ATTEMPTS', 5);          // failed attempts per IP ...
define('LOGIN_LOCK_MINUTES', 15);         // ... within this window locks login

// ---- Uploads --------------------------------------------------------------
define('UPLOAD_PATH', dirname(__DIR__) . '/uploads');
define('MAX_UPLOAD_MB', 50);              // also check upload_max_filesize & post_max_size in php.ini
define('MAX_IMAGE_MB', 4);

// ---- Paths ----------------------------------------------------------------
define('ROOT_PATH', dirname(__DIR__));
