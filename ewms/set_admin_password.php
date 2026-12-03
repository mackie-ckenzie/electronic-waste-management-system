<?php
require_once 'includes/functions.php';

echo "<h1>Set Admin Password</h1>";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? 'Admin@123';
    $confirm = $_POST['confirm_password'] ?? '';
    
    if ($password !== $confirm) {
        echo "<p style='color: red;'>Passwords do not match!</p>";
    } else {
        $db = getDB();
        $hash = hashPassword($password);
        
        $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE username = 'admin'");
        $stmt->bind_param("s", $hash);
        
        if ($stmt->execute()) {
            echo "<p style='color: green;'>✓ Admin password updated successfully!</p>";
            echo "<p>You can now login with:</p>";
            echo "<ul>";
            echo "<li><strong>Username:</strong> admin</li>";
            echo "<li><strong>Password:</strong> " . htmlspecialchars($password) . "</li>";
            echo "</ul>";
            echo "<p><a href='login.php'>Go to Login Page</a></p>";
        } else {
            echo "<p style='color: red;'>Error updating password: " . $db->error . "</p>";
        }
        $stmt->close();
    }
} else {
    // Show form
    ?>
    <form method="POST">
        <label for="password">New Admin Password:</label><br>
        <input type="text" id="password" name="password" value="Admin@123" required><br><br>
        
        <label for="confirm_password">Confirm Password:</label><br>
        <input type="text" id="confirm_password" name="confirm_password" value="Admin@123" required><br><br>
        
        <input type="submit" value="Set Password">
    </form>
    <p><strong>Default password shown:</strong> Admin@123</p>
    <?php
}
?>