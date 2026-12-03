<?php
// Start session if not started
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Set default language
if (!isset($_SESSION['lang'])) {
    $_SESSION['lang'] = 'en'; // Default to English
}

// Change language function
function setLanguage($lang) {
    if (in_array($lang, ['en', 'sw'])) {
        $_SESSION['lang'] = $lang;
    }
    return true;
}

// Get current language
function getCurrentLanguage() {
    return $_SESSION['lang'] ?? 'en';
}

// Load language file
function loadLanguage() {
    $lang = getCurrentLanguage();
    $lang_file = __DIR__ . "/../languages/{$lang}.php";
    
    if (file_exists($lang_file)) {
        return require $lang_file;
    }
    
    // Fallback to English
    return require __DIR__ . "/../languages/en.php";
}

// Global translation function
function __($key) {
    static $translations = null;
    
    if ($translations === null) {
        $translations = loadLanguage();
    }
    
    // Handle nested arrays with dot notation
    $keys = explode('.', $key);
    $value = $translations;
    
    foreach ($keys as $segment) {
        if (isset($value[$segment])) {
            $value = $value[$segment];
        } else {
            // Return the key if translation not found
            return $key;
        }
    }
    
    return $value;
}

// Handle language switcher
if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'sw'])) {
    setLanguage($_GET['lang']);
    
    // Redirect to remove lang parameter from URL
    $redirect = strtok($_SERVER['REQUEST_URI'], '?');
    header("Location: $redirect");
    exit();
}
?>