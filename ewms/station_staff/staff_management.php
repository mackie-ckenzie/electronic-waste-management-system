<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'Staff Management';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);

// Check if user has permission to manage staff
if (!can('can_manage_staff', $position)) {
    header('Location: dashboard.php');
    exit();
}

$db = getDB();
$station_id = $user['station_id'];

// Handle staff actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'add_staff') {
            $full_name = sanitize($_POST['full_name']);
            $email = sanitize($_POST['email']);
            $phone = sanitize($_POST['phone']);
            $staff_position = sanitize($_POST['position']);
            $employee_id = sanitize($_POST['employee_id']);
            $hire_date = sanitize($_POST['hire_date']);
            
            $username = explode('@', $email)[0];
            $temp_password = bin2hex(random_bytes(4));
            $password_hash = hashPassword($temp_password);
            
            $insert = $db->prepare("
                INSERT INTO users (username, email, full_name, phone, password_hash, user_type, station_id, position, employee_id, hire_date, approval_status, is_active)
                VALUES (?, ?, ?, ?, ?, 'station_staff', ?, ?, ?, ?, 'approved', 1)
            ");
            $insert->bind_param("sssssisss", $username, $email, $full_name, $phone, $password_hash, $station_id, $staff_position, $employee_id, $hire_date);
            
            if ($insert->execute()) {
                logActivity($_SESSION['user_id'], 'STAFF_ADDED', "Added staff member: $full_name");
                $_SESSION['success'] = "Staff member added successfully. Temporary password: $temp_password";
            } else {
                $_SESSION['error'] = "Failed to add staff member: " . $db->error;
            }
            
        } elseif ($action === 'remove_staff') {
            $staff_id = (int)$_POST['staff_id'];
            
            if ($staff_id == $_SESSION['user_id']) {
                $_SESSION['error'] = "You cannot remove yourself.";
            } else {
                $delete = $db->prepare("DELETE FROM users WHERE user_id = ? AND station_id = ? AND user_type = 'station_staff'");
                $delete->bind_param("ii", $staff_id, $station_id);
                
                if ($delete->execute()) {
                    logActivity($_SESSION['user_id'], 'STAFF_REMOVED', "Removed staff member ID: $staff_id");
                    $_SESSION['success'] = "Staff member removed successfully.";
                } else {
                    $_SESSION['error'] = "Failed to remove staff member.";
                }
            }
        }
        
        header("Location: staff_management.php");
        exit();
    }
}

// Get all staff at this station
$staff_query = $db->prepare("
    SELECT user_id, full_name, email, phone, position, employee_id, hire_date, created_at
    FROM users
    WHERE station_id = ? AND user_type = 'station_staff' AND is_active = 1
    ORDER BY 
        CASE position
            WHEN 'station_manager' THEN 1
            WHEN 'supervisor' THEN 2
            WHEN 'technician' THEN 3
            WHEN 'receptionist' THEN 4
            WHEN 'driver' THEN 5
            ELSE 6
        END,
        full_name
");
$staff_query->bind_param("i", $station_id);
$staff_query->execute();
$staff_members = $staff_query->get_result()->fetch_all(MYSQLI_ASSOC);

$positions = ['station_manager', 'supervisor', 'technician', 'receptionist', 'driver', 'staff'];

$csrf_token = generateCSRFToken();
$current_page_file = basename($_SERVER['PHP_SELF']);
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
        .staff-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            border-left: 4px solid #1b8368;
        }
        .staff-card.manager {
            border-left-color: #ffc107;
        }
        .position-badge {
            font-size: 0.7rem;
            padding: 3px 10px;
            border-radius: 15px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <?php include 'sidebar.php'; ?>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Staff Management</h1>
                    <div>
                        <span class="badge bg-success p-2">Total Staff: <?php echo count($staff_members); ?></span>
                        <button type="button" class="btn btn-primary-ewms ms-2" data-bs-toggle="modal" data-bs-target="#addStaffModal">
                            <i class="fas fa-plus-circle me-2"></i>Add Staff
                        </button>
                    </div>
                </div>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="row">
                    <?php if (empty($staff_members)): ?>
                        <div class="col-12 text-center py-5">
                            <img src="https://cdn-icons-png.flaticon.com/512/7486/7486754.png" alt="No staff" style="width: 150px; opacity: 0.5;">
                            <h5 class="mt-4">No staff members</h5>
                            <p class="text-muted">Click "Add Staff" to add team members.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($staff_members as $staff): ?>
                            <div class="col-md-6">
                                <div class="staff-card <?php echo $staff['position'] == 'station_manager' ? 'manager' : ''; ?>">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h5 class="mb-1">
                                                <?php echo htmlspecialchars($staff['full_name']); ?>
                                                <?php if ($staff['user_id'] == $_SESSION['user_id']): ?>
                                                    <span class="badge bg-success ms-2">You</span>
                                                <?php endif; ?>
                                            </h5>
                                            <span class="position-badge badge bg-<?php 
                                                echo $staff['position'] == 'station_manager' ? 'warning' : 
                                                    ($staff['position'] == 'supervisor' ? 'info' : 'secondary'); 
                                            ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $staff['position'])); ?>
                                            </span>
                                        </div>
                                        <div>
                                            <?php if ($staff['user_id'] != $_SESSION['user_id']): ?>
                                                <button class="btn btn-sm btn-outline-danger" 
                                                        onclick="removeStaff(<?php echo $staff['user_id']; ?>, '<?php echo addslashes($staff['full_name']); ?>')">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <hr class="my-2">
                                    <div class="row small">
                                        <div class="col-md-6">
                                            <p class="mb-1"><i class="fas fa-envelope me-2 text-muted"></i><?php echo htmlspecialchars($staff['email']); ?></p>
                                            <p class="mb-1"><i class="fas fa-phone me-2 text-muted"></i><?php echo htmlspecialchars($staff['phone'] ?? 'Not provided'); ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <?php if ($staff['employee_id']): ?>
                                                <p class="mb-1"><i class="fas fa-id-card me-2 text-muted"></i>ID: <?php echo htmlspecialchars($staff['employee_id']); ?></p>
                                            <?php endif; ?>
                                            <?php if ($staff['hire_date']): ?>
                                                <p class="mb-1"><i class="fas fa-calendar me-2 text-muted"></i>Hired: <?php echo formatDate($staff['hire_date'], 'd M Y'); ?></p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>

    <!-- Add Staff Modal -->
    <div class="modal fade" id="addStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-user-plus me-2"></i>Add Staff Member</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action" value="add_staff">
                        
                        <div class="mb-3">
                            <label class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text" name="full_name" class="form-control" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email" name="email" class="form-control" required>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Phone</label>
                            <input type="tel" name="phone" class="form-control">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Position <span class="text-danger">*</span></label>
                            <select name="position" class="form-select" required>
                                <option value="">Select Position</option>
                                <?php foreach ($positions as $pos): ?>
                                    <option value="<?php echo $pos; ?>"><?php echo ucfirst(str_replace('_', ' ', $pos)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Employee ID</label>
                            <input type="text" name="employee_id" class="form-control" placeholder="e.g., EMP-2025-001">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Hire Date</label>
                            <input type="date" name="hire_date" class="form-control">
                        </div>
                        
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            A temporary password will be generated and shown after adding.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save me-2"></i>Add Staff
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Remove Staff Modal -->
    <div class="modal fade" id="removeStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Remove Staff Member</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action" value="remove_staff">
                        <input type="hidden" name="staff_id" id="remove_staff_id">
                        
                        <p>Are you sure you want to remove <strong id="remove_staff_name"></strong> from the station?</p>
                        <p class="text-danger">This action cannot be undone.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-trash me-2"></i>Remove Staff
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function removeStaff(staffId, staffName) {
            document.getElementById('remove_staff_id').value = staffId;
            document.getElementById('remove_staff_name').textContent = staffName;
            new bootstrap.Modal(document.getElementById('removeStaffModal')).show();
        }
    </script>
</body>
</html>