<?php
require_once 'includes/functions.php';

// Redirect if already logged in
if (isLoggedIn()) {
    // Redirect to appropriate dashboard based on role
    $redirect = isset($_SESSION['user_type']) ? $_SESSION['user_type'] . '/dashboard.php' : 'index.php';
    header('Location: ' . $redirect);
    exit();
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token. Please try again.';
    } else {
        $username = sanitize($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);
        
        if (empty($username) || empty($password)) {
            $error = 'Please enter both username and password.';
        } else {
            $db = getDB();
            
            // Get user by username or email - include approval_status
            $stmt = $db->prepare("
                SELECT user_id, username, email, password_hash, full_name, user_type, is_active, approval_status 
                FROM users 
                WHERE (username = ? OR email = ?) AND is_active = 1
            ");
            $stmt->bind_param("ss", $username, $username);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows === 1) {
                $user = $result->fetch_assoc();
                
                if (verifyPassword($password, $user['password_hash'])) {
                    
                    // Check approval status for agents, recyclers, and station staff - FIXED: added station_staff
                    if (in_array($user['user_type'], ['agent', 'recycler', 'station_staff'])) {
                        if ($user['approval_status'] == 'pending') {
                            $error = 'Your account is pending approval. Please wait for admin confirmation.';
                            logActivity(0, 'LOGIN_BLOCKED', "User $username blocked: pending approval");
                        } elseif ($user['approval_status'] == 'rejected') {
                            $error = 'Your account has been rejected. Please contact admin for more information.';
                            logActivity(0, 'LOGIN_BLOCKED', "User $username blocked: rejected");
                        } else {
                            // Only proceed with login if approved
                            // Login successful
                            startSession();
                            
                            // Set session variables
                            $_SESSION['user_id'] = $user['user_id'];
                            $_SESSION['username'] = $user['username'];
                            $_SESSION['full_name'] = $user['full_name'];
                            $_SESSION['user_type'] = $user['user_type'];
                            
                            // Update last login
                            $update_stmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
                            $update_stmt->bind_param("i", $user['user_id']);
                            $update_stmt->execute();
                            $update_stmt->close();
                            
                            // Set remember me cookie if requested
                            if ($remember) {
                                $token = bin2hex(random_bytes(32));
                                // Store token in database (you'd need a remember_me_tokens table)
                                setcookie('remember_token', $token, time() + (86400 * 30), '/', '', false, true); // 30 days
                            }
                            
                            // Log the login
                            logActivity($user['user_id'], 'LOGIN', "User logged in from IP: " . $_SERVER['REMOTE_ADDR']);
                            
                            // Redirect to appropriate dashboard - FIXED: added station_staff case
                            switch ($user['user_type']) {
                                case 'admin':
                                    header('Location: admin/dashboard.php');
                                    break;
                                case 'agent':
                                    header('Location: agents/dashboard.php');
                                    break;
                                case 'recycler':
                                    header('Location: recyclers/dashboard.php');
                                    break;
                                case 'station_staff':
                                    header('Location: station_staff/dashboard.php');
                                    break;
                                default:
                                    header('Location: users/dashboard.php');
                            }
                            exit();
                        }
                    } else {
                        // For household users (don't need approval)
                        // Login successful
                        startSession();
                        
                        // Set session variables
                        $_SESSION['user_id'] = $user['user_id'];
                        $_SESSION['username'] = $user['username'];
                        $_SESSION['full_name'] = $user['full_name'];
                        $_SESSION['user_type'] = $user['user_type'];
                        
                        // Update last login
                        $update_stmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE user_id = ?");
                        $update_stmt->bind_param("i", $user['user_id']);
                        $update_stmt->execute();
                        $update_stmt->close();
                        
                        // Set remember me cookie if requested
                        if ($remember) {
                            $token = bin2hex(random_bytes(32));
                            // Store token in database (you'd need a remember_me_tokens table)
                            setcookie('remember_token', $token, time() + (86400 * 30), '/', '', false, true); // 30 days
                        }
                        
                        // Log the login
                        logActivity($user['user_id'], 'LOGIN', "User logged in from IP: " . $_SERVER['REMOTE_ADDR']);
                        
                        // Redirect to appropriate dashboard - FIXED: added station_staff case
                        switch ($user['user_type']) {
                            case 'admin':
                                header('Location: admin/dashboard.php');
                                break;
                            case 'agent':
                                header('Location: agents/dashboard.php');
                                break;
                            case 'recycler':
                                header('Location: recyclers/dashboard.php');
                                break;
                            case 'station_staff':
                                header('Location: station_staff/dashboard.php');
                                break;
                            default:
                                header('Location: users/dashboard.php');
                        }
                        exit();
                    }
                } else {
                    $error = 'Invalid username or password.';
                    logActivity(0, 'LOGIN_FAILED', "Failed login attempt for username: $username");
                }
            } else {
                $error = 'Invalid username or password.';
                logActivity(0, 'LOGIN_FAILED', "Failed login attempt for username: $username (user not found)");
            }
            $stmt->close();
        }
    }
}

// Generate CSRF token
$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
</head>
<body class="bg-light">
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-success">
        <div class="container">
            <a class="navbar-brand" href="index.php"><?php echo APP_NAME; ?></a>
        </div>
    </nav>

    <div class="container">
        <div class="row justify-content-center mt-5">
            <div class="col-md-6 col-lg-5">
                <div class="card shadow">
                    <div class="card-header bg-success text-white">
                        <h4 class="mb-0"><i class="fas fa-sign-in-alt me-2"></i>Login</h4>
                    </div>
                    <div class="card-body">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="" id="loginForm">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <div class="mb-3">
                                <label for="username" class="form-label">Username or Email</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                                    <input type="text" class="form-control" id="username" name="username" 
                                           value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" 
                                           required autofocus>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                    <input type="password" class="form-control" id="password" name="password" required>
                                    <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" id="remember" name="remember">
                                <label class="form-check-label" for="remember">Remember me</label>
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-success btn-lg">
                                    <i class="fas fa-sign-in-alt me-2"></i>Login
                                </button>
                            </div>
                        </form>

                        <hr class="my-4">

                        <div class="text-center">
                            <p>Don't have an account? <a href="register.php" class="text-success">Register here</a></p>
                            <p><a href="forgot_password.php" class="text-muted">Forgot Password?</a></p>
                        </div>
                    </div>
                </div>
                
                <!-- Info Alert for Agents/Recyclers/Station Staff -->
                <div class="alert alert-info mt-3">
                    <i class="fas fa-info-circle me-2"></i>
                    <strong>Note:</strong> Agents, Recyclers, and Station Staff require admin approval before accessing the system.
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/login.js"></script>
</body>
</html>