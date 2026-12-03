<?php
require_once 'includes/functions.php';

// Redirect if already logged in
if (isLoggedIn()) {
    header('Location: index.php');
    exit();
}

// Check for referral code in URL
$referral_code = isset($_GET['ref']) ? sanitize($_GET['ref']) : '';

// Get active stations for dropdown - FIXED: removed 'city' column
$db = getDB();
$stations = $db->query("SELECT station_id, station_name, address FROM recycling_stations WHERE status = 'active' ORDER BY station_name")->fetch_all(MYSQLI_ASSOC);

// Define staff roles
$staff_roles = [
    'station_manager' => 'Station Manager',
    'supervisor' => 'Supervisor',
    'technician' => 'Technician',
    'receptionist' => 'Receptionist',
    'driver' => 'Driver',
    'cleaner' => 'Cleaner',
    'security' => 'Security',
    'admin_assistant' => 'Administrative Assistant'
];

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Verify CSRF token
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token. Please try again.';
    } else {
        // Get and sanitize form data
        $username = sanitize($_POST['username'] ?? '');
        $email = sanitize($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        $full_name = sanitize($_POST['full_name'] ?? '');
        $phone = sanitize($_POST['phone'] ?? '');
        $address = sanitize($_POST['address'] ?? '');
        $user_type = sanitize($_POST['user_type'] ?? 'household');
        $referral_code = sanitize($_POST['referral_code'] ?? '');
        
        // Station staff specific fields
        $station_id = isset($_POST['station_id']) ? (int)$_POST['station_id'] : 0;
        $position = isset($_POST['position']) ? sanitize($_POST['position']) : '';
        $employee_id = isset($_POST['employee_id']) ? sanitize($_POST['employee_id']) : '';
        $hire_date = isset($_POST['hire_date']) ? sanitize($_POST['hire_date']) : '';
        
        // Validate input
        if (empty($username) || empty($email) || empty($password) || empty($full_name)) {
            $error = 'Please fill in all required fields.';
        } elseif (!validateEmail($email)) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must be at least 8 characters long.';
        } elseif ($password !== $confirm_password) {
            $error = 'Passwords do not match.';
        } 
        // Validate station staff specific fields
        elseif ($user_type == 'station_staff') {
            if (empty($station_id)) {
                $error = 'Please select a station.';
            } elseif (empty($position)) {
                $error = 'Please select your position/role.';
            } elseif (empty($hire_date)) {
                $error = 'Please enter your hire date.';
            }
        }
        
        if (empty($error)) {
            // Check if username or email already exists
            $db = getDB();
            
            // Check username
            $stmt = $db->prepare("SELECT user_id FROM users WHERE username = ?");
            $stmt->bind_param("s", $username);
            $stmt->execute();
            if ($stmt->get_result()->num_rows > 0) {
                $error = 'Username already taken. Please choose another.';
            } else {
                // Check email
                $stmt = $db->prepare("SELECT user_id FROM users WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                if ($stmt->get_result()->num_rows > 0) {
                    $error = 'Email already registered. Please use another or <a href="login.php">login</a>.';
                } else {
                    // Begin transaction
                    $db->begin_transaction();
                    
                    try {
                        // Hash password
                        $password_hash = hashPassword($password);
                        
                        // Set approval status
                        $approval_status = 'approved'; // Default for households
                        if ($user_type == 'agent' || $user_type == 'recycler' || $user_type == 'station_staff') {
                            $approval_status = 'pending';
                        }
                        
                        // Insert user - include station staff fields if applicable
                        if ($user_type == 'station_staff') {
                            $insert_stmt = $db->prepare("
                                INSERT INTO users (username, email, password_hash, full_name, phone, address, user_type, approval_status, station_id, position, employee_id, hire_date) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            $insert_stmt->bind_param("ssssssssisss", 
                                $username, 
                                $email, 
                                $password_hash, 
                                $full_name, 
                                $phone, 
                                $address, 
                                $user_type,
                                $approval_status,
                                $station_id,
                                $position,
                                $employee_id,
                                $hire_date
                            );
                        } else {
                            $insert_stmt = $db->prepare("
                                INSERT INTO users (username, email, password_hash, full_name, phone, address, user_type, approval_status) 
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                            ");
                            $insert_stmt->bind_param("ssssssss", 
                                $username, 
                                $email, 
                                $password_hash, 
                                $full_name, 
                                $phone, 
                                $address, 
                                $user_type,
                                $approval_status
                            );
                        }
                        
                        $insert_stmt->execute();
                        $user_id = $db->insert_id;
                        
                        // Initialize referral flag
                        $referral_used = false;
                        
                        // Handle referral if code exists
                        if (!empty($referral_code)) {
                            // Find the referral
                            $ref_stmt = $db->prepare("
                                SELECT referral_id, referrer_user_id 
                                FROM referrals 
                                WHERE referral_code = ? AND status = 'pending'
                            ");
                            $ref_stmt->bind_param("s", $referral_code);
                            $ref_stmt->execute();
                            $referral = $ref_stmt->get_result()->fetch_assoc();
                            
                            if ($referral) {
                                $referral_used = true;
                                
                                // Update referral status
                                $update_ref = $db->prepare("
                                    UPDATE referrals 
                                    SET status = 'completed', registered_at = NOW(), points_earned = 50
                                    WHERE referral_id = ?
                                ");
                                $update_ref->bind_param("i", $referral['referral_id']);
                                $update_ref->execute();
                                
                                // Award points to referrer
                                $points_stmt = $db->prepare("
                                    INSERT INTO user_points (user_id, total_points, lifetime_points) 
                                    VALUES (?, 50, 50)
                                    ON DUPLICATE KEY UPDATE 
                                    total_points = total_points + 50,
                                    lifetime_points = lifetime_points + 50
                                ");
                                $points_stmt->bind_param("i", $referral['referrer_user_id']);
                                $points_stmt->execute();
                                
                                // Log points history for referrer
                                $history_stmt = $db->prepare("
                                    INSERT INTO points_history (user_id, points, action, description, reference_id)
                                    VALUES (?, 50, 'REFERRAL_COMPLETED', ?, ?)
                                ");
                                $description = "Referred user: $username";
                                $history_stmt->bind_param("isi", $referral['referrer_user_id'], $description, $user_id);
                                $history_stmt->execute();
                                
                                // Award 10 points to new user for signing up via referral
                                $new_user_points = $db->prepare("
                                    INSERT INTO user_points (user_id, total_points, lifetime_points) 
                                    VALUES (?, 10, 10)
                                    ON DUPLICATE KEY UPDATE 
                                    total_points = total_points + 10,
                                    lifetime_points = lifetime_points + 10
                                ");
                                $new_user_points->bind_param("i", $user_id);
                                $new_user_points->execute();
                                
                                // Log points history for new user
                                $new_history = $db->prepare("
                                    INSERT INTO points_history (user_id, points, action, description)
                                    VALUES (?, 10, 'SIGNUP_BONUS', 'Signed up via referral')
                                ");
                                $new_history->bind_param("i", $user_id);
                                $new_history->execute();
                            }
                        }
                        
                        // Award 5 points for first registration (welcome bonus)
                        $welcome_points = $db->prepare("
                            INSERT INTO user_points (user_id, total_points, lifetime_points) 
                            VALUES (?, 5, 5)
                            ON DUPLICATE KEY UPDATE 
                            total_points = total_points + 5,
                            lifetime_points = lifetime_points + 5
                        ");
                        $welcome_points->bind_param("i", $user_id);
                        $welcome_points->execute();
                        
                        // Log welcome points
                        $welcome_history = $db->prepare("
                            INSERT INTO points_history (user_id, points, action, description)
                            VALUES (?, 5, 'WELCOME_BONUS', 'Welcome to E-Waste Management System')
                        ");
                        $welcome_history->bind_param("i", $user_id);
                        $welcome_history->execute();
                        
                        $db->commit();
                        
                        // Log the registration
                        logActivity($user_id, 'REGISTRATION', "New user registered: $username ($user_type) - Status: $approval_status" . ($referral_used ? " - Referred" : ""));
                        
                        if ($approval_status == 'pending') {
                            $success = 'Registration successful! Your account is pending approval. You will be able to login once an admin approves your account.';
                            if ($referral_used) {
                                $success .= ' You also earned 10 welcome points!';
                            }
                        } else {
                            $success = 'Registration successful! You can now <a href="login.php">login</a>.';
                            if ($referral_used) {
                                $success .= ' You also earned 10 welcome points from your referral!';
                            } else {
                                $success .= ' You earned 5 welcome points!';
                            }
                        }
                        
                        // Clear form data on success
                        $_POST = array();
                        
                    } catch (Exception $e) {
                        $db->rollback();
                        $error = 'Registration failed. Please try again. Error: ' . $e->getMessage();
                    }
                }
            }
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
    <title>Register - <?php echo APP_NAME; ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .referral-badge {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 10px 20px;
            border-radius: 30px;
            font-weight: bold;
            margin-bottom: 20px;
        }
        .staff-fields {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin-top: 15px;
            display: none;
        }
        .staff-fields.active {
            display: block;
        }
    </style>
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
            <div class="col-md-8">
                <?php if (!empty($referral_code)): ?>
                    <div class="referral-badge text-center">
                        <i class="fas fa-gift me-2"></i>
                        You've been referred! You'll get 10 bonus points when you register!
                    </div>
                <?php endif; ?>

                <div class="card shadow">
                    <div class="card-header bg-success text-white">
                        <h4 class="mb-0"><i class="fas fa-user-plus me-2"></i>Create an Account</h4>
                    </div>
                    <div class="card-body">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="" id="registrationForm">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            <input type="hidden" name="referral_code" value="<?php echo htmlspecialchars($referral_code); ?>">
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-user"></i></span>
                                        <input type="text" class="form-control" id="username" name="username" 
                                               value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>" required
                                               pattern="[a-zA-Z0-9_]{3,20}" 
                                               title="Username must be 3-20 characters and can contain letters, numbers, and underscores">
                                    </div>
                                    <small class="text-muted">3-20 characters (letters, numbers, underscores only)</small>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="full_name" class="form-label">Full Name <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-id-card"></i></span>
                                        <input type="text" class="form-control" id="full_name" name="full_name" 
                                               value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>" required>
                                    </div>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="email" class="form-label">Email Address <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                        <input type="email" class="form-control" id="email" name="email" 
                                               value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                                    </div>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="phone" class="form-label">Phone Number</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                        <input type="tel" class="form-control" id="phone" name="phone" 
                                               value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                                               placeholder="e.g., 0712345678">
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="address" class="form-label">Physical Address</label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-map-marker-alt"></i></span>
                                    <textarea class="form-control" id="address" name="address" rows="2"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="password" class="form-label">Password <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                        <input type="password" class="form-control" id="password" name="password" required
                                               pattern="(?=.*\d)(?=.*[a-z])(?=.*[A-Z]).{8,}" 
                                               title="Must contain at least one number, one uppercase and lowercase letter, and at least 8 characters">
                                        <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                    <small class="text-muted">Minimum 8 characters with at least 1 number, 1 uppercase, 1 lowercase</small>
                                </div>
                                
                                <div class="col-md-6 mb-3">
                                    <label for="confirm_password" class="form-label">Confirm Password <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-lock"></i></span>
                                        <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                    </div>
                                </div>
                            </div>

                            <div class="mb-4">
                                <label for="user_type" class="form-label">I am registering as: <span class="text-danger">*</span></label>
                                <select class="form-select" id="user_type" name="user_type" required>
                                    <option value="household" <?php echo (isset($_POST['user_type']) && $_POST['user_type'] == 'household') ? 'selected' : ''; ?>>Household (Individual) - Instant Access</option>
                                    <option value="agent" <?php echo (isset($_POST['user_type']) && $_POST['user_type'] == 'agent') ? 'selected' : ''; ?>>Collection Agent - Requires Admin Approval</option>
                                    <option value="recycler" <?php echo (isset($_POST['user_type']) && $_POST['user_type'] == 'recycler') ? 'selected' : ''; ?>>Recycler/Processor - Requires Admin Approval</option>
                                    <option value="station_staff" <?php echo (isset($_POST['user_type']) && $_POST['user_type'] == 'station_staff') ? 'selected' : ''; ?>>Station Staff - Requires Admin Approval</option>
                                </select>
                                <small class="text-muted">
                                    <i class="fas fa-info-circle me-1"></i>
                                    Agents, Recyclers and Station Staff require admin approval before they can access the system.
                                </small>
                            </div>

                            <!-- Station Staff Fields -->
                            <div class="staff-fields <?php echo (isset($_POST['user_type']) && $_POST['user_type'] == 'station_staff') ? 'active' : ''; ?>" id="staffFields">
                                <h5 class="mb-3">Station Staff Information</h5>
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="station_id" class="form-label">Select Station <span class="text-danger">*</span></label>
                                        <select class="form-select" id="station_id" name="station_id">
                                            <option value="">Choose station...</option>
                                            <?php foreach ($stations as $station): ?>
                                                <option value="<?php echo $station['station_id']; ?>" 
                                                    <?php echo (isset($_POST['station_id']) && $_POST['station_id'] == $station['station_id']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($station['station_name']); ?> (<?php echo htmlspecialchars(substr($station['address'], 0, 20)); ?>...)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="position" class="form-label">Position/Role <span class="text-danger">*</span></label>
                                        <select class="form-select" id="position" name="position">
                                            <option value="">Select position...</option>
                                            <?php foreach ($staff_roles as $key => $role): ?>
                                                <option value="<?php echo $key; ?>" 
                                                    <?php echo (isset($_POST['position']) && $_POST['position'] == $key) ? 'selected' : ''; ?>>
                                                    <?php echo $role; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="employee_id" class="form-label">Employee ID (Optional)</label>
                                        <input type="text" class="form-control" id="employee_id" name="employee_id" 
                                               value="<?php echo htmlspecialchars($_POST['employee_id'] ?? ''); ?>"
                                               placeholder="e.g., EMP-2025-001">
                                    </div>
                                    <div class="col-md-6 mb-3">
                                        <label for="hire_date" class="form-label">Hire Date <span class="text-danger">*</span></label>
                                        <input type="date" class="form-control" id="hire_date" name="hire_date" 
                                               value="<?php echo htmlspecialchars($_POST['hire_date'] ?? date('Y-m-d')); ?>"
                                               max="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" id="terms" name="terms" required>
                                <label class="form-check-label" for="terms">
                                    I agree to the <a href="#" data-bs-toggle="modal" data-bs-target="#termsModal">Terms and Conditions</a> and <a href="#" data-bs-toggle="modal" data-bs-target="#privacyModal">Privacy Policy</a>
                                </label>
                            </div>

                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-success btn-lg">
                                    <i class="fas fa-user-plus me-2"></i>Register
                                </button>
                            </div>
                        </form>

                        <hr class="my-4">

                        <div class="text-center">
                            <p>Already have an account? <a href="login.php" class="text-success">Login here</a></p>
                        </div>
                    </div>
                </div>

                <!-- Points Info Card -->
                <div class="card mt-3">
                    <div class="card-body">
                        <h6 class="card-title"><i class="fas fa-coins text-warning me-2"></i>Earn Points When You Join!</h6>
                        <div class="row mt-2">
                            <div class="col-4 text-center">
                                <span class="badge bg-success p-2">+5</span>
                                <small class="d-block">Welcome Bonus</small>
                            </div>
                            <div class="col-4 text-center">
                                <span class="badge bg-success p-2">+10</span>
                                <small class="d-block">Referral Bonus</small>
                            </div>
                            <div class="col-4 text-center">
                                <span class="badge bg-success p-2">+50</span>
                                <small class="d-block">For Referrer</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Terms and Conditions Modal -->
    <div class="modal fade" id="termsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Terms and Conditions</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <h6>1. Acceptance of Terms</h6>
                    <p>By registering for the E-Waste Management System, you agree to comply with these terms...</p>
                    
                    <h6>2. User Responsibilities</h6>
                    <p>You are responsible for providing accurate information and properly reporting e-waste...</p>
                    
                    <h6>3. Privacy</h6>
                    <p>Your data will be handled according to our privacy policy...</p>
                    
                    <h6>4. Compliance</h6>
                    <p>You agree to follow all applicable laws and regulations regarding e-waste disposal...</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Privacy Policy Modal -->
    <div class="modal fade" id="privacyModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">Privacy Policy</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <h6>Data Collection</h6>
                    <p>We collect personal information to provide and improve our e-waste management services...</p>
                    
                    <h6>Data Usage</h6>
                    <p>Your information is used for waste tracking, coordination, and regulatory compliance...</p>
                    
                    <h6>Data Protection</h6>
                    <p>We implement security measures to protect your personal information...</p>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/register.js"></script>
    <script>
        // Show/hide staff fields based on user type selection
        document.getElementById('user_type').addEventListener('change', function() {
            const staffFields = document.getElementById('staffFields');
            if (this.value === 'station_staff') {
                staffFields.classList.add('active');
                // Make fields required
                document.getElementById('station_id').required = true;
                document.getElementById('position').required = true;
                document.getElementById('hire_date').required = true;
            } else {
                staffFields.classList.remove('active');
                // Make fields not required
                document.getElementById('station_id').required = false;
                document.getElementById('position').required = false;
                document.getElementById('hire_date').required = false;
            }
        });

        // Trigger on page load if station_staff is selected
        if (document.getElementById('user_type').value === 'station_staff') {
            document.getElementById('staffFields').classList.add('active');
            document.getElementById('station_id').required = true;
            document.getElementById('position').required = true;
            document.getElementById('hire_date').required = true;
        }
    </script>
</body>
</html>