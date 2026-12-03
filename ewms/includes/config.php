<?php
// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'ewms_db');

// Application configuration
define('APP_NAME', 'E-Waste Management System');
define('APP_URL', 'http://localhost/ewms');
define('APP_VERSION', '1.0.0');

// Time zone
date_default_timezone_set('Africa/Nairobi');

// Error reporting (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);
?>