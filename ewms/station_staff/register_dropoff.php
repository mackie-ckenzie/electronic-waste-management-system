<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'Register Drop-off';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);

// Check if user has permission to register drop-offs
if (!can('can_register_dropoffs', $position)) {
    header('Location: dashboard.php');
    exit();
}

$db = getDB();
$station_id = $user['station_id'];
$success = '';
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        // Get form data
        $reporter_name = sanitize($_POST['reporter_name']);
        $reporter_email = sanitize($_POST['reporter_email']);
        $reporter_phone = sanitize($_POST['reporter_phone']);
        $category_id = (int)$_POST['category_id'];
        $quantity = (float)$_POST['quantity'];
        $quantity_unit = sanitize($_POST['quantity_unit']);
        $description = sanitize($_POST['description']);
        $pickup_address = sanitize($_POST['pickup_address']);
        $preferred_date = !empty($_POST['preferred_date']) ? sanitize($_POST['preferred_date']) : null;
        $preferred_time = !empty($_POST['preferred_time']) ? sanitize($_POST['preferred_time']) : null;
        $is_walk_in = isset($_POST['is_walk_in']) ? 1 : 0;
        
        // Validate
        if (empty($reporter_name) || empty($reporter_phone) || empty($category_id) || $quantity <= 0) {
            $error = 'Please fill in all required fields.';
        } else {
            // Start transaction
            $db->begin_transaction();
            
            try {
                // Check if user exists or create new one
                $user_id = null;
                if (!empty($reporter_email)) {
                    $user_check = $db->prepare("SELECT user_id FROM users WHERE email = ?");
                    $user_check->bind_param("s", $reporter_email);
                    $user_check->execute();
                    $result = $user_check->get_result();
                    
                    if ($result->num_rows > 0) {
                        $user_id = $result->fetch_assoc()['user_id'];
                    }
                }
                
                if (!$user_id) {
                    $username = 'walkin_' . time();
                    $temp_password = bin2hex(random_bytes(4));
                    $password_hash = hashPassword($temp_password);
                    
                    $insert_user = $db->prepare("
                        INSERT INTO users (username, email, full_name, phone, password_hash, user_type, approval_status, is_active)
                        VALUES (?, ?, ?, ?, ?, 'household', 'approved', 1)
                    ");
                    $insert_user->bind_param("sssss", $username, $reporter_email, $reporter_name, $reporter_phone, $password_hash);
                    $insert_user->execute();
                    $user_id = $insert_user->insert_id;
                }
                
                // Create the report
                $report_status = $is_walk_in ? 'collected' : 'pending';
                
                $insert_report = $db->prepare("
                    INSERT INTO e_waste_reports (user_id, station_id, category_id, quantity, quantity_unit, description, pickup_address, preferred_date, preferred_time, status, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
                ");
                $insert_report->bind_param("iiidssssss", $user_id, $station_id, $category_id, $quantity, $quantity_unit, $description, $pickup_address, $preferred_date, $preferred_time, $report_status);
                $insert_report->execute();
                $report_id = $insert_report->insert_id;
                
                // If walk-in, create assignment directly to this station
                if ($is_walk_in) {
                    $system_agent_id = 33;
                    $insert_assignment = $db->prepare("
                        INSERT INTO assignments (report_id, station_id, agent_id, assigned_by, status, assigned_date, scheduled_date)
                        VALUES (?, ?, ?, ?, 'completed', NOW(), NOW())
                    ");
                    $insert_assignment->bind_param("iiii", $report_id, $station_id, $system_agent_id, $_SESSION['user_id']);
                    $insert_assignment->execute();
                }
                
                $db->commit();
                
                logActivity($_SESSION['user_id'], 'DROP_OFF_REGISTERED', "Registered drop-off for $reporter_name");
                
                $_SESSION['success'] = "Drop-off registered successfully. Report ID: #$report_id";
                header("Location: register_dropoff.php?success=1");
                exit();
                
            } catch (Exception $e) {
                $db->rollback();
                $error = "Failed to register drop-off: " . $e->getMessage();
                error_log("Drop-off registration error: " . $e->getMessage());
            }
        }
    }
}

// Get categories for dropdown
$categories = $db->query("SELECT category_id, category_name FROM categories ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);

$csrf_token = generateCSRFToken();
$current_page_file = basename($_SERVER['PHP_SELF']);

if (isset($_GET['success'])) {
    $success = $_SESSION['success'] ?? '';
    unset($_SESSION['success']);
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
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .form-card {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
        }
        .info-box {
            background: #e8f5e9;
            border-left: 4px solid #1b8368;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <?php include 'sidebar.php'; ?>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Register Walk-in Drop-off</h1>
                </div>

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

                <div class="info-box">
                    <i class="fas fa-info-circle text-success me-2"></i>
                    <strong>Walk-in Drop-off:</strong> Use this form to register items brought directly to the station by households.
                </div>

                <div class="form-card">
                    <form method="POST" id="dropoffForm">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        
                        <h5 class="mb-4"><i class="fas fa-user text-success me-2"></i>Reporter Information</h5>
                        
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label">Full Name <span class="text-danger">*</span></label>
                                <input type="text" name="reporter_name" class="form-control" required 
                                       value="<?php echo htmlspecialchars($_POST['reporter_name'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Phone Number <span class="text-danger">*</span></label>
                                <input type="tel" name="reporter_phone" class="form-control" required 
                                       value="<?php echo htmlspecialchars($_POST['reporter_phone'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-md-12">
                                <label class="form-label">Email Address</label>
                                <input type="email" name="reporter_email" class="form-control" 
                                       value="<?php echo htmlspecialchars($_POST['reporter_email'] ?? ''); ?>">
                                <small class="text-muted">Optional - will be used to create/identify account</small>
                            </div>
                        </div>
                        
                        <h5 class="mb-4"><i class="fas fa-recycle text-success me-2"></i>Item Details</h5>
                        
                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label class="form-label">Category <span class="text-danger">*</span></label>
                                <select name="category_id" class="form-select" required>
                                    <option value="">Select Category</option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo $cat['category_id']; ?>"
                                            <?php echo ($_POST['category_id'] ?? '') == $cat['category_id'] ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat['category_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label">Quantity <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" name="quantity" class="form-control" required 
                                       value="<?php echo htmlspecialchars($_POST['quantity'] ?? ''); ?>">
                            </div>
                            
                            <div class="col-md-3">
                                <label class="form-label">Unit</label>
                                <select name="quantity_unit" class="form-select">
                                    <option value="kg" <?php echo ($_POST['quantity_unit'] ?? 'kg') == 'kg' ? 'selected' : ''; ?>>Kilograms (kg)</option>
                                    <option value="pieces" <?php echo ($_POST['quantity_unit'] ?? '') == 'pieces' ? 'selected' : ''; ?>>Pieces (pcs)</option>
                                    <option value="grams" <?php echo ($_POST['quantity_unit'] ?? '') == 'grams' ? 'selected' : ''; ?>>Grams (g)</option>
                                    <option value="tonnes" <?php echo ($_POST['quantity_unit'] ?? '') == 'tonnes' ? 'selected' : ''; ?>>Tonnes (t)</option>
                                </select>
                            </div>
                            
                            <div class="col-md-12">
                                <label class="form-label">Pickup Address <span class="text-danger">*</span></label>
                                <textarea name="pickup_address" class="form-control" rows="2" required 
                                          placeholder="Enter the address where items were dropped off..."><?php echo htmlspecialchars($_POST['pickup_address'] ?? ''); ?></textarea>
                            </div>
                            
                            <div class="col-md-12">
                                <label class="form-label">Description</label>
                                <textarea name="description" class="form-control" rows="2" 
                                          placeholder="Describe the items being dropped off..."><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Preferred Date</label>
                                <input type="date" name="preferred_date" class="form-control" 
                                       value="<?php echo htmlspecialchars($_POST['preferred_date'] ?? date('Y-m-d')); ?>">
                            </div>
                            
                            <div class="col-md-6">
                                <label class="form-label">Preferred Time</label>
                                <input type="time" name="preferred_time" class="form-control" 
                                       value="<?php echo htmlspecialchars($_POST['preferred_time'] ?? '10:00'); ?>">
                            </div>
                            
                            <div class="col-md-6">
                                <div class="form-check mt-4">
                                    <input type="checkbox" name="is_walk_in" class="form-check-input" id="isWalkIn" checked>
                                    <label class="form-check-label" for="isWalkIn">
                                        <strong>Mark as received</strong> - Item is already at the station
                                    </label>
                                    <small class="d-block text-muted">Uncheck if this is a future scheduled drop-off</small>
                                </div>
                            </div>
                        </div>
                        
                        <hr class="my-4">
                        
                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <button type="reset" class="btn btn-outline-secondary me-md-2">
                                <i class="fas fa-undo me-2"></i>Reset
                            </button>
                            <button type="submit" class="btn btn-primary-ewms">
                                <i class="fas fa-save me-2"></i>Register Drop-off
                            </button>
                        </div>
                    </form>
                </div>

                <div class="row mt-4">
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6><i class="fas fa-check-circle text-success me-2"></i>Walk-in Process</h6>
                                <p class="small text-muted mb-0">Items checked as "received" will be marked as collected immediately.</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6><i class="fas fa-user-plus text-success me-2"></i>New Customers</h6>
                                <p class="small text-muted mb-0">System automatically creates accounts for new reporters.</p>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6><i class="fas fa-phone text-success me-2"></i>Contact Info</h6>
                                <p class="small text-muted mb-0">Always verify phone number for important updates.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('dropoffForm').addEventListener('submit', function(e) {
            const quantity = document.querySelector('input[name="quantity"]').value;
            if (quantity <= 0) {
                e.preventDefault();
                alert('Quantity must be greater than 0');
            }
            const address = document.querySelector('textarea[name="pickup_address"]').value;
            if (!address.trim()) {
                e.preventDefault();
                alert('Please enter a pickup address');
            }
        });
    </script>
</body>
</html>