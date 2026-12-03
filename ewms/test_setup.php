<?php
require_once 'includes/config.php';
require_once 'includes/db_connection.php';
require_once 'includes/functions.php';

echo "<h1>E-Waste Management System - Setup Test</h1>";

// Test 1: Check PHP Version
echo "<h2>Test 1: PHP Version</h2>";
echo "PHP Version: " . phpversion() . "<br>";
if (version_compare(phpversion(), '7.4', '>=')) {
    echo "<span style='color: green;'>✓ PHP version is compatible (7.4+)</span><br>";
} else {
    echo "<span style='color: red;'>✗ PHP version is too old. Need 7.4 or higher</span><br>";
}

// Test 2: Check Required Extensions
echo "<h2>Test 2: Required PHP Extensions</h2>";
$required_extensions = ['mysqli', 'session', 'json'];
foreach ($required_extensions as $ext) {
    if (extension_loaded($ext)) {
        echo "<span style='color: green;'>✓ $ext extension loaded</span><br>";
    } else {
        echo "<span style='color: red;'>✗ $ext extension NOT loaded</span><br>";
    }
}

// Test 3: Database Connection
echo "<h2>Test 3: Database Connection</h2>";
try {
    $db = getDB();
    echo "<span style='color: green;'>✓ Database connection successful</span><br>";
    
    // Test 4: Check if tables exist
    echo "<h2>Test 4: Database Tables</h2>";
    $tables = ['users', 'categories', 'e_waste_reports', 'assignments', 'processing_outcomes', 'system_logs'];
    
    foreach ($tables as $table) {
        $result = $db->query("SHOW TABLES LIKE '$table'");
        if ($result->num_rows > 0) {
            echo "<span style='color: green;'>✓ Table '$table' exists</span><br>";
            
            // Count records
            $count = $db->query("SELECT COUNT(*) as count FROM $table")->fetch_assoc()['count'];
            echo "&nbsp;&nbsp;&nbsp;&nbsp;Records: $count<br>";
        } else {
            echo "<span style='color: red;'>✗ Table '$table' does NOT exist</span><br>";
        }
    }
    
    // Test 5: Check default admin user
    echo "<h2>Test 5: Default Admin User</h2>";
    $result = $db->query("SELECT * FROM users WHERE username = 'admin'");
    if ($result->num_rows > 0) {
        $admin = $result->fetch_assoc();
        echo "<span style='color: green;'>✓ Admin user exists</span><br>";
        echo "Username: " . $admin['username'] . "<br>";
        echo "Email: " . $admin['email'] . "<br>";
        echo "<span style='color: orange;'>⚠ Note: Password needs to be set. Run the password update script below.</span><br>";
    } else {
        echo "<span style='color: red;'>✗ Admin user not found</span><br>";
    }
    
    // Test 6: Check categories
    echo "<h2>Test 6: E-Waste Categories</h2>";
    $result = $db->query("SELECT * FROM categories");
    if ($result->num_rows > 0) {
        echo "<span style='color: green;'>✓ Categories found: " . $result->num_rows . " categories</span><br>";
        while ($row = $result->fetch_assoc()) {
            echo "&nbsp;&nbsp;&nbsp;&nbsp;- " . $row['category_name'] . " (Hazard: " . $row['hazard_level'] . ")<br>";
        }
    } else {
        echo "<span style='color: red;'>✗ No categories found</span><br>";
    }
    
} catch (Exception $e) {
    echo "<span style='color: red;'>✗ Database connection failed: " . $e->getMessage() . "</span><br>";
}

// Test 7: Check Directory Structure
echo "<h2>Test 7: Directory Structure</h2>";
$directories = ['assets/css', 'assets/js', 'assets/images', 'includes', 'admin', 'users', 'agents', 'recyclers'];
foreach ($directories as $dir) {
    if (file_exists($dir)) {
        echo "<span style='color: green;'>✓ Directory '$dir' exists</span><br>";
    } else {
        echo "<span style='color: orange;'>⚠ Directory '$dir' does NOT exist (will be created later)</span><br>";
        // Create directory if it doesn't exist
        if (!file_exists($dir)) {
            mkdir($dir, 0777, true);
            echo "&nbsp;&nbsp;&nbsp;&nbsp;Created directory '$dir'<br>";
        }
    }
}

// Test 8: File Permissions
echo "<h2>Test 8: File Permissions</h2>";
$files_to_check = ['includes/config.php', 'includes/db_connection.php', 'includes/functions.php', 'index.php'];
foreach ($files_to_check as $file) {
    if (file_exists($file)) {
        echo "<span style='color: green;'>✓ File '$file' exists</span><br>";
        if (is_readable($file)) {
            echo "&nbsp;&nbsp;&nbsp;&nbsp;✓ Readable<br>";
        } else {
            echo "&nbsp;&nbsp;&nbsp;&nbsp;<span style='color: red;'>✗ Not readable</span><br>";
        }
    } else {
        echo "<span style='color: red;'>✗ File '$file' does NOT exist</span><br>";
    }
}

// Test 9: Session Test
echo "<h2>Test 9: Session Test</h2>";
startSession();
$_SESSION['test'] = 'Session is working';
if (isset($_SESSION['test'])) {
    echo "<span style='color: green;'>✓ Sessions are working correctly</span><br>";
    echo "Session value: " . $_SESSION['test'] . "<br>";
} else {
    echo "<span style='color: red;'>✗ Sessions are NOT working</span><br>";
}

// Test 10: Function Tests
echo "<h2>Test 10: Function Tests</h2>";

// Test sanitize function
$test_input = "<script>alert('test')</script>";
$sanitized = sanitize($test_input);
echo "Sanitize test: " . ($sanitized == "alert('test')" ? "✓ Working" : "✗ Failed") . "<br>";

// Test email validation
$valid_email = validateEmail("test@example.com");
echo "Email validation (valid): " . ($valid_email ? "✓ Working" : "✗ Failed") . "<br>";

$invalid_email = validateEmail("not-an-email");
echo "Email validation (invalid): " . (!$invalid_email ? "✓ Working" : "✗ Failed") . "<br>";

// Test password functions
$password = "Test123!";
$hash = hashPassword($password);
$verify = verifyPassword($password, $hash);
echo "Password hashing/verification: " . ($verify ? "✓ Working" : "✗ Failed") . "<br>";

// Test CSRF functions
$token = generateCSRFToken();
$verify_token = verifyCSRFToken($token);
echo "CSRF functions: " . ($verify_token ? "✓ Working" : "✗ Failed") . "<br>";

// Test getCategories function
$categories = getCategories();
echo "getCategories(): " . (count($categories) > 0 ? "✓ Working (found " . count($categories) . " categories)" : "⚠ No categories found") . "<br>";

echo "<hr>";
echo "<h2>Setup Complete!</h2>";
echo "<p>If all tests passed with green checkmarks, your system is ready!</p>";
echo "<p>Next steps:</p>";
echo "<ol>";
echo "<li>Set a password for the admin user (see script below)</li>";
echo "<li>Navigate to <a href='index.php'>index.php</a> to see your homepage</li>";
echo "<li>Try accessing <a href='login.php'>login.php</a> (we'll create this next)</li>";
echo "</ol>";

// Password update script (run this separately)
echo "<h3>Admin Password Setup</h3>";
echo "<p>Copy and run this SQL in phpMyAdmin to set admin password (default: Admin@123):</p>";
echo "<pre style='background: #f4f4f4; padding: 10px;'>";
echo "UPDATE users SET password_hash = '" . password_hash('Admin@123', PASSWORD_DEFAULT) . "' WHERE username = 'admin';";
echo "</pre>";
?>