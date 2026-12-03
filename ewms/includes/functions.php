<?php
require_once 'db_connection.php';

// Start session if not already started
function startSession() {
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }
}

// Check if user is logged in
function isLoggedIn() {
    startSession();
    return isset($_SESSION['user_id']);
}

// Redirect to login if not authenticated
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ' . APP_URL . '/login.php');
        exit();
    }
}

// Check user role
function hasRole($role) {
    startSession();
    return isset($_SESSION['user_type']) && $_SESSION['user_type'] === $role;
}

// Require specific role
function requireRole($role) {
    requireLogin();
    if (!hasRole($role)) {
        // Log unauthorized access attempt
        if (isset($_SESSION['user_id'])) {
            logActivity($_SESSION['user_id'], 'UNAUTHORIZED_ACCESS', "Attempted to access " . $_SERVER['REQUEST_URI']);
        }
        
        // Redirect to appropriate dashboard based on actual role
        if (isset($_SESSION['user_type'])) {
            switch ($_SESSION['user_type']) {
                case 'admin':
                    header('Location: ' . APP_URL . '/admin/dashboard.php');
                    break;
                case 'agent':
                    header('Location: ' . APP_URL . '/agents/dashboard.php');
                    break;
                case 'recycler':
                    header('Location: ' . APP_URL . '/recyclers/dashboard.php');
                    break;
                case 'station_staff':
                    header('Location: ' . APP_URL . '/station_staff/dashboard.php');
                    break;
                default:
                    header('Location: ' . APP_URL . '/users/dashboard.php');
            }
        } else {
            header('Location: ' . APP_URL . '/index.php');
        }
        exit();
    }
}

// Sanitize input
function sanitize($input) {
    return htmlspecialchars(strip_tags(trim($input)));
}

// Validate email
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

// Hash password
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

// Verify password
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

// Generate CSRF token
function generateCSRFToken() {
    startSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// Verify CSRF token
function verifyCSRFToken($token) {
    startSession();
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// Log system activity
function logActivity($userId, $action, $description) {
    $db = getDB();
    $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    
    // If userId is 0 (failed login) or null, set to NULL for database
    if ($userId == 0 || $userId == null) {
        $stmt = $db->prepare("INSERT INTO system_logs (user_id, action, description, ip_address) VALUES (NULL, ?, ?, ?)");
        $stmt->bind_param("sss", $action, $description, $ip);
    } else {
        $stmt = $db->prepare("INSERT INTO system_logs (user_id, action, description, ip_address) VALUES (?, ?, ?, ?)");
        $stmt->bind_param("isss", $userId, $action, $description, $ip);
    }
    
    if ($stmt->execute()) {
        $stmt->close();
        return true;
    } else {
        // Log error but don't break the application
        error_log("Failed to log activity: " . $stmt->error);
        $stmt->close();
        return false;
    }
}

// Get user by ID - UPDATED to include station_id, position, employee_id, hire_date
function getUserById($userId) {
    $db = getDB();
    $stmt = $db->prepare("SELECT user_id, username, email, full_name, phone, address, user_type, station_id, position, employee_id, hire_date, created_at FROM users WHERE user_id = ? AND is_active = 1");
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();
    $stmt->close();
    return $user;
}

// Get all categories
function getCategories() {
    $db = getDB();
    $result = $db->query("SELECT * FROM categories ORDER BY category_name");
    return $result->fetch_all(MYSQLI_ASSOC);
}

// Format date
function formatDate($date, $format = 'd M Y, h:i A') {
    if (empty($date) || $date == null) {
        return 'N/A';
    }
    return date($format, strtotime($date));
}

// Get all collection agents
function getCollectionAgents() {
    $db = getDB();
    $result = $db->query("
        SELECT user_id, username, full_name, email, phone 
        FROM users 
        WHERE user_type = 'agent' AND is_active = 1 
        ORDER BY full_name
    ");
    return $result->fetch_all(MYSQLI_ASSOC);
}

// Get report details with user info
function getReportDetails($report_id) {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT r.*, u.full_name, u.email, u.phone, u.address as user_address,
               c.category_name, c.hazard_level
        FROM e_waste_reports r
        JOIN users u ON r.user_id = u.user_id
        JOIN categories c ON r.category_id = c.category_id
        WHERE r.report_id = ?
    ");
    $stmt->bind_param("i", $report_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $report = $result->fetch_assoc();
    $stmt->close();
    return $report;
}

// Get status badge class
function getStatusBadgeClass($status) {
    $classes = [
        'pending' => 'warning',
        'assigned' => 'info',
        'collected' => 'primary',
        'processed' => 'success',
        'cancelled' => 'danger',
        'in_progress' => 'info',
        'completed' => 'success',
        'failed' => 'danger'
    ];
    
    return isset($classes[$status]) ? $classes[$status] : 'secondary';
}
?>