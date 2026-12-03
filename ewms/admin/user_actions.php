<?php
require_once '../includes/functions.php';
requireRole('admin');

$db = getDB();
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$csrf_token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';

// Verify CSRF token for all actions
if (!verifyCSRFToken($csrf_token)) {
    $_SESSION['error'] = 'Invalid security token.';
    header('Location: manage_users.php');
    exit();
}

switch ($action) {
    case 'add':
        // Add new user
        $username = sanitize($_POST['username']);
        $full_name = sanitize($_POST['full_name']);
        $email = sanitize($_POST['email']);
        $phone = sanitize($_POST['phone']);
        $address = sanitize($_POST['address']);
        $user_type = sanitize($_POST['user_type']);
        $password = $_POST['password'];
        
        // Validate
        $errors = [];
        
        // Check if username exists
        $stmt = $db->prepare("SELECT user_id FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $errors[] = "Username already exists.";
        }
        
        // Check if email exists
        $stmt = $db->prepare("SELECT user_id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $errors[] = "Email already exists.";
        }
        
        // Validate password strength
        if (strlen($password) < 8) {
            $errors[] = "Password must be at least 8 characters.";
        }
        
        if (empty($errors)) {
            $password_hash = hashPassword($password);
            
            $stmt = $db->prepare("
                INSERT INTO users (username, full_name, email, phone, address, user_type, password_hash) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("sssssss", $username, $full_name, $email, $phone, $address, $user_type, $password_hash);
            
            if ($stmt->execute()) {
                $user_id = $db->insert_id;
                logActivity($_SESSION['user_id'], 'USER_ADDED', "Added new user: $username (ID: $user_id)");
                $_SESSION['success'] = "User $username added successfully!";
            } else {
                $_SESSION['error'] = "Failed to add user.";
            }
        } else {
            $_SESSION['error'] = implode(" ", $errors);
        }
        break;
        
    case 'edit':
        // Edit existing user
        $user_id = (int)$_POST['user_id'];
        $full_name = sanitize($_POST['full_name']);
        $email = sanitize($_POST['email']);
        $phone = sanitize($_POST['phone']);
        $address = sanitize($_POST['address']);
        $is_active = isset($_POST['is_active']) ? 1 : 0;
        
        // Check if email exists for other users
        $stmt = $db->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
        $stmt->bind_param("si", $email, $user_id);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            $_SESSION['error'] = "Email already exists for another user.";
            header('Location: manage_users.php');
            exit();
        }
        
        $stmt = $db->prepare("
            UPDATE users 
            SET full_name = ?, email = ?, phone = ?, address = ?, is_active = ?
            WHERE user_id = ?
        ");
        $stmt->bind_param("ssssii", $full_name, $email, $phone, $address, $is_active, $user_id);
        
        if ($stmt->execute()) {
            logActivity($_SESSION['user_id'], 'USER_UPDATED', "Updated user ID: $user_id");
            $_SESSION['success'] = "User updated successfully!";
        } else {
            $_SESSION['error'] = "Failed to update user.";
        }
        break;
        
    case 'deactivate':
        $user_id = (int)$_GET['user_id'];
        
        $stmt = $db->prepare("UPDATE users SET is_active = 0 WHERE user_id = ? AND user_type != 'admin'");
        $stmt->bind_param("i", $user_id);
        
        if ($stmt->execute()) {
            logActivity($_SESSION['user_id'], 'USER_DEACTIVATED', "Deactivated user ID: $user_id");
            $_SESSION['success'] = "User deactivated successfully.";
        } else {
            $_SESSION['error'] = "Failed to deactivate user.";
        }
        break;
        
    case 'activate':
        $user_id = (int)$_GET['user_id'];
        
        $stmt = $db->prepare("UPDATE users SET is_active = 1 WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
        
        if ($stmt->execute()) {
            logActivity($_SESSION['user_id'], 'USER_ACTIVATED', "Activated user ID: $user_id");
            $_SESSION['success'] = "User activated successfully.";
        } else {
            $_SESSION['error'] = "Failed to activate user.";
        }
        break;
        
    case 'reset_password':
        $user_id = (int)$_POST['user_id'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        if ($new_password !== $confirm_password) {
            $_SESSION['error'] = "Passwords do not match.";
        } elseif (strlen($new_password) < 8) {
            $_SESSION['error'] = "Password must be at least 8 characters.";
        } else {
            $password_hash = hashPassword($new_password);
            
            $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
            $stmt->bind_param("si", $password_hash, $user_id);
            
            if ($stmt->execute()) {
                logActivity($_SESSION['user_id'], 'PASSWORD_RESET', "Reset password for user ID: $user_id");
                $_SESSION['success'] = "Password reset successfully.";
            } else {
                $_SESSION['error'] = "Failed to reset password.";
            }
        }
        break;
        case 'delete':
    $user_id = (int)$_POST['user_id'];
    
    // Don't allow deleting admins
    $check_stmt = $db->prepare("SELECT user_type, full_name FROM users WHERE user_id = ?");
    $check_stmt->bind_param("i", $user_id);
    $check_stmt->execute();
    $user_data = $check_stmt->get_result()->fetch_assoc();
    
    if (!$user_data) {
        $_SESSION['error'] = "User not found.";
    } elseif ($user_data['user_type'] == 'admin') {
        $_SESSION['error'] = "Cannot delete admin users.";
    } else {
        // Begin transaction
        $db->begin_transaction();
        
        try {
            // Get user details for logging
            $user_name = $user_data['full_name'];
            
            // STEP 1: Delete system logs for this user FIRST (these reference user_id)
            $stmt = $db->prepare("DELETE FROM system_logs WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            
            // STEP 2: Delete processing outcomes linked to assignments where this user is involved
            $stmt = $db->prepare("
                DELETE po FROM processing_outcomes po
                INNER JOIN assignments a ON po.assignment_id = a.assignment_id
                WHERE a.agent_id = ? OR a.assigned_by = ?
            ");
            $stmt->bind_param("ii", $user_id, $user_id);
            $stmt->execute();
            
            // STEP 3: Delete agent ratings
            $stmt = $db->prepare("DELETE FROM agent_ratings WHERE agent_id = ? OR user_id = ?");
            $stmt->bind_param("ii", $user_id, $user_id);
            $stmt->execute();
            
            // STEP 4: Handle based on user type
            if ($user_data['user_type'] == 'household') {
                // For HOUSEHOLD users: Delete their reports and related assignments
                
                // Get all report IDs for this household user
                $report_stmt = $db->prepare("SELECT report_id FROM e_waste_reports WHERE user_id = ?");
                $report_stmt->bind_param("i", $user_id);
                $report_stmt->execute();
                $report_result = $report_stmt->get_result();
                
                // Delete assignments for each report
                while ($row = $report_result->fetch_assoc()) {
                    $report_id = $row['report_id'];
                    $assign_stmt = $db->prepare("DELETE FROM assignments WHERE report_id = ?");
                    $assign_stmt->bind_param("i", $report_id);
                    $assign_stmt->execute();
                }
                
                // Now delete the reports
                $stmt = $db->prepare("DELETE FROM e_waste_reports WHERE user_id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                
            } elseif ($user_data['user_type'] == 'agent') {
                // For AGENT users: Need to handle assignments where agent_id references this user
                
                // First, set agent_id to NULL in assignments (remove the reference)
                $stmt = $db->prepare("UPDATE assignments SET agent_id = NULL WHERE agent_id = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                
                // Also handle assignments where this agent was the assigner
                $stmt = $db->prepare("DELETE FROM assignments WHERE assigned_by = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
                
            } elseif ($user_data['user_type'] == 'recycler') {
                // For RECYCLER users: They might have created assignments as assigner
                $stmt = $db->prepare("DELETE FROM assignments WHERE assigned_by = ?");
                $stmt->bind_param("i", $user_id);
                $stmt->execute();
            }
            
            // STEP 5: Delete password resets
            $stmt = $db->prepare("DELETE FROM password_resets WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            
            // STEP 6: Finally delete the user
            $stmt = $db->prepare("DELETE FROM users WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            
            $db->commit();
            
            logActivity($_SESSION['user_id'], 'USER_DELETED', "Deleted user: $user_name (ID: $user_id)");
            $_SESSION['success'] = "User $user_name has been permanently deleted.";
            
        } catch (Exception $e) {
            $db->rollback();
            $_SESSION['error'] = "Failed to delete user: " . $e->getMessage();
        }
    }
    break;
        
    default:
        $_SESSION['error'] = "Invalid action.";
}

header('Location: manage_users.php');
exit();
?>