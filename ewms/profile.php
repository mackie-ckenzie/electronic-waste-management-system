<?php
require_once 'includes/functions.php';
requireLogin();

$page_title = 'My Profile';
$db = getDB();
$user = getUserById($_SESSION['user_id']);
$success = '';
$error = '';

// Get user statistics based on user type
$stats = [];

switch ($user['user_type']) {
    case 'household':
        // Get report statistics
        $stmt = $db->prepare("
            SELECT 
                COUNT(*) as total_reports,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END) as assigned,
                SUM(CASE WHEN status = 'collected' THEN 1 ELSE 0 END) as collected,
                SUM(CASE WHEN status = 'processed' THEN 1 ELSE 0 END) as processed
            FROM e_waste_reports 
            WHERE user_id = ?
        ");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $stats = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        break;
        
    case 'agent':
        // Get assignment statistics
        $stmt = $db->prepare("
            SELECT 
                COUNT(*) as total_assignments,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
            FROM assignments 
            WHERE agent_id = ?
        ");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $stats = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        break;
        
    case 'recycler':
        // Get processing statistics
        $stmt = $db->prepare("
            SELECT 
                COUNT(*) as total_processed,
                SUM(CASE WHEN processing_method = 'recycled' THEN 1 ELSE 0 END) as recycled,
                SUM(CASE WHEN processing_method = 'refurbished' THEN 1 ELSE 0 END) as refurbished,
                SUM(CASE WHEN processing_method = 'disposed' THEN 1 ELSE 0 END) as disposed
            FROM processing_outcomes 
            WHERE recycler_id = ?
        ");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $stats = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        break;
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $full_name = sanitize($_POST['full_name']);
        $email = sanitize($_POST['email']);
        $phone = sanitize($_POST['phone']);
        $address = sanitize($_POST['address']);
        
        // Validate email
        if (!validateEmail($email)) {
            $error = 'Please enter a valid email address.';
        } else {
            // Check if email exists for other users
            $stmt = $db->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ?");
            $stmt->bind_param("si", $email, $_SESSION['user_id']);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $error = 'Email already exists for another user.';
            } else {
                // Update profile
                $stmt = $db->prepare("
                    UPDATE users 
                    SET full_name = ?, email = ?, phone = ?, address = ? 
                    WHERE user_id = ?
                ");
                $stmt->bind_param("ssssi", $full_name, $email, $phone, $address, $_SESSION['user_id']);
                
                if ($stmt->execute()) {
                    $success = 'Profile updated successfully!';
                    // Update session
                    $_SESSION['full_name'] = $full_name;
                    // Refresh user data
                    $user = getUserById($_SESSION['user_id']);
                } else {
                    $error = 'Failed to update profile.';
                }
                $stmt->close();
            }
        }
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $current_password = $_POST['current_password'];
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];
        
        // Verify current password
        $stmt = $db->prepare("SELECT password_hash FROM users WHERE user_id = ?");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        $user_data = $result->fetch_assoc();
        
        if (!verifyPassword($current_password, $user_data['password_hash'])) {
            $error = 'Current password is incorrect.';
        } elseif (strlen($new_password) < 8) {
            $error = 'New password must be at least 8 characters long.';
        } elseif ($new_password !== $confirm_password) {
            $error = 'New passwords do not match.';
        } else {
            // Update password
            $password_hash = hashPassword($new_password);
            $stmt = $db->prepare("UPDATE users SET password_hash = ? WHERE user_id = ?");
            $stmt->bind_param("si", $password_hash, $_SESSION['user_id']);
            
            if ($stmt->execute()) {
                $success = 'Password changed successfully!';
                logActivity($_SESSION['user_id'], 'PASSWORD_CHANGED', 'User changed their password');
            } else {
                $error = 'Failed to change password.';
            }
            $stmt->close();
        }
    }
}

$csrf_token = generateCSRFToken();

// Determine which dashboard to link back to
$dashboard_link = '';
switch ($user['user_type']) {
    case 'admin':
        $dashboard_link = 'admin/dashboard.php';
        break;
    case 'agent':
        $dashboard_link = 'agents/dashboard.php';
        break;
    case 'recycler':
        $dashboard_link = 'recyclers/dashboard.php';
        break;
    default:
        $dashboard_link = 'users/dashboard.php';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container">
            <a class="navbar-brand" href="index.php"><?php echo APP_NAME; ?></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="<?php echo $dashboard_link; ?>">
                            <i class="fas fa-tachometer-alt"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="profile.php">
                            <i class="fas fa-user"></i> Profile
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="fas fa-sign-out-alt"></i> Logout
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <!-- Page Header -->
        <div class="row mb-4">
            <div class="col">
                <h2><i class="fas fa-id-card me-2"></i>My Profile</h2>
                <p class="text-muted">Manage your account information and settings</p>
            </div>
        </div>

        <!-- Messages -->
        <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row">
            <!-- Profile Information Column -->
            <div class="col-md-4 mb-4">
                <!-- Profile Card -->
                <div class="card">
                    <div class="card-header bg-primary text-white text-center">
                        <h5 class="mb-0">Profile Information</h5>
                    </div>
                    <div class="card-body text-center">
                        <div class="mb-3">
                            <div class="bg-light rounded-circle d-inline-flex p-4 mb-3">
                                <i class="fas fa-user-circle fa-4x text-primary"></i>
                            </div>
                            <h4><?php echo htmlspecialchars($user['full_name']); ?></h4>
                            <span class="badge bg-<?php 
                                echo $user['user_type'] == 'agent' ? 'warning' : 
                                    ($user['user_type'] == 'recycler' ? 'success' : 
                                    ($user['user_type'] == 'admin' ? 'danger' : 'info')); 
                            ?> p-2">
                                <i class="fas fa-<?php 
                                    echo $user['user_type'] == 'agent' ? 'truck' : 
                                        ($user['user_type'] == 'recycler' ? 'recycle' : 
                                        ($user['user_type'] == 'admin' ? 'shield-alt' : 'home')); 
                                ?> me-1"></i>
                                <?php echo ucfirst($user['user_type']); ?>
                            </span>
                        </div>
                        
                        <hr>
                        
                        <div class="text-start">
                            <p><i class="fas fa-user me-2 text-muted"></i> <strong>Username:</strong> <?php echo htmlspecialchars($user['username']); ?></p>
                            <p><i class="fas fa-envelope me-2 text-muted"></i> <strong>Email:</strong> <?php echo htmlspecialchars($user['email']); ?></p>
                            <p><i class="fas fa-phone me-2 text-muted"></i> <strong>Phone:</strong> <?php echo htmlspecialchars($user['phone'] ?: 'Not provided'); ?></p>
                            <p><i class="fas fa-map-marker-alt me-2 text-muted"></i> <strong>Address:</strong> <?php echo nl2br(htmlspecialchars($user['address'] ?: 'Not provided')); ?></p>
                            <p><i class="fas fa-calendar me-2 text-muted"></i> <strong>Member since:</strong> <?php echo formatDate($user['created_at'], 'd M Y'); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Edit Profile Column -->
            <div class="col-md-8 mb-4">
                <!-- Edit Profile Form -->
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-edit me-2"></i>Edit Profile</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="full_name" class="form-label">Full Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="full_name" name="full_name" 
                                           value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="email" class="form-label">Email Address <span class="text-danger">*</span></label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           value="<?php echo htmlspecialchars($user['email']); ?>" required>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="phone" class="form-label">Phone Number</label>
                                    <input type="text" class="form-control" id="phone" name="phone" 
                                           value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>"
                                           placeholder="e.g., 0712345678">
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="username" class="form-label">Username</label>
                                    <input type="text" class="form-control" id="username" 
                                           value="<?php echo htmlspecialchars($user['username']); ?>" readonly disabled>
                                    <small class="text-muted">Username cannot be changed</small>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="address" class="form-label">Physical Address</label>
                                <textarea class="form-control" id="address" name="address" rows="3"><?php echo htmlspecialchars($user['address'] ?? ''); ?></textarea>
                            </div>

                            <button type="submit" name="update_profile" class="btn btn-success">
                                <i class="fas fa-save me-2"></i>Update Profile
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Change Password Form -->
                <div class="card">
                    <div class="card-header bg-warning text-white">
                        <h5 class="mb-0"><i class="fas fa-key me-2"></i>Change Password</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="" id="changePasswordForm">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <div class="mb-3">
                                <label for="current_password" class="form-label">Current Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('current_password')">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="new_password" class="form-label">New Password <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-key"></i></span>
                                        <input type="password" class="form-control" id="new_password" name="new_password" required
                                               pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}">
                                        <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('new_password')">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                    <small class="text-muted">Minimum 8 characters with at least 1 number, 1 uppercase, 1 lowercase</small>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="confirm_password" class="form-label">Confirm New Password <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-check"></i></span>
                                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                        <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('confirm_password')">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="progress mt-2 mb-3" style="height: 5px;">
                                <div id="passwordStrength" class="progress-bar" role="progressbar" style="width: 0%;"></div>
                            </div>

                            <button type="submit" name="change_password" class="btn btn-warning">
                                <i class="fas fa-key me-2"></i>Change Password
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics Section (if available) -->
        <?php if (!empty($stats) && array_sum($stats) > 0): ?>
        <div class="row mt-4">
            <div class="col-12">
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Your Statistics</h5>
                    </div>
                    <div class="card-body">
                        <div class="row text-center">
                            <?php if ($user['user_type'] == 'household'): ?>
                                <div class="col-md-2">
                                    <div class="p-3">
                                        <h3 class="text-primary"><?php echo $stats['total_reports'] ?? 0; ?></h3>
                                        <small>Total Reports</small>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="p-3">
                                        <h3 class="text-warning"><?php echo $stats['pending'] ?? 0; ?></h3>
                                        <small>Pending</small>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="p-3">
                                        <h3 class="text-info"><?php echo $stats['assigned'] ?? 0; ?></h3>
                                        <small>Assigned</small>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="p-3">
                                        <h3 class="text-primary"><?php echo $stats['collected'] ?? 0; ?></h3>
                                        <small>Collected</small>
                                    </div>
                                </div>
                                <div class="col-md-2">
                                    <div class="p-3">
                                        <h3 class="text-success"><?php echo $stats['processed'] ?? 0; ?></h3>
                                        <small>Processed</small>
                                    </div>
                                </div>
                            <?php elseif ($user['user_type'] == 'agent'): ?>
                                <div class="col-md-3">
                                    <div class="p-3">
                                        <h3 class="text-primary"><?php echo $stats['total_assignments'] ?? 0; ?></h3>
                                        <small>Total Assignments</small>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="p-3">
                                        <h3 class="text-warning"><?php echo $stats['pending'] ?? 0; ?></h3>
                                        <small>Pending</small>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="p-3">
                                        <h3 class="text-info"><?php echo $stats['in_progress'] ?? 0; ?></h3>
                                        <small>In Progress</small>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="p-3">
                                        <h3 class="text-success"><?php echo $stats['completed'] ?? 0; ?></h3>
                                        <small>Completed</small>
                                    </div>
                                </div>
                            <?php elseif ($user['user_type'] == 'recycler'): ?>
                                <div class="col-md-3">
                                    <div class="p-3">
                                        <h3 class="text-primary"><?php echo $stats['total_processed'] ?? 0; ?></h3>
                                        <small>Total Processed</small>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="p-3">
                                        <h3 class="text-success"><?php echo $stats['recycled'] ?? 0; ?></h3>
                                        <small>Recycled</small>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="p-3">
                                        <h3 class="text-info"><?php echo $stats['refurbished'] ?? 0; ?></h3>
                                        <small>Refurbished</small>
                                    </div>
                                </div>
                                <div class="col-md-3">
                                    <div class="p-3">
                                        <h3 class="text-warning"><?php echo $stats['disposed'] ?? 0; ?></h3>
                                        <small>Disposed</small>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle password visibility
        function togglePassword(fieldId) {
            const field = document.getElementById(fieldId);
            const type = field.getAttribute('type') === 'password' ? 'text' : 'password';
            field.setAttribute('type', type);
        }

        // Password strength meter
        document.getElementById('new_password').addEventListener('input', function() {
            const password = this.value;
            let strength = 0;
            
            if (password.length >= 8) strength += 25;
            if (password.match(/[a-z]+/)) strength += 25;
            if (password.match(/[A-Z]+/)) strength += 25;
            if (password.match(/[0-9]+/)) strength += 25;
            
            const strengthBar = document.getElementById('passwordStrength');
            strengthBar.style.width = strength + '%';
            
            if (strength < 50) {
                strengthBar.className = 'progress-bar bg-danger';
            } else if (strength < 75) {
                strengthBar.className = 'progress-bar bg-warning';
            } else {
                strengthBar.className = 'progress-bar bg-success';
            }
        });

        // Password match validation
        document.getElementById('changePasswordForm').addEventListener('submit', function(e) {
            const newPass = document.getElementById('new_password').value;
            const confirmPass = document.getElementById('confirm_password').value;
            
            if (newPass !== confirmPass) {
                e.preventDefault();
                alert('New passwords do not match!');
            }
        });

        // Phone number formatting
        document.getElementById('phone').addEventListener('input', function(e) {
            let value = e.target.value.replace(/\D/g, '');
            if (value.length > 10) value = value.slice(0, 10);
            
            if (value.length > 0) {
                if (value.length <= 3) {
                    e.target.value = value;
                } else if (value.length <= 6) {
                    e.target.value = value.slice(0, 3) + '-' + value.slice(3);
                } else {
                    e.target.value = value.slice(0, 3) + '-' + value.slice(3, 6) + '-' + value.slice(6);
                }
            }
        });
    </script>
</body>
</html>