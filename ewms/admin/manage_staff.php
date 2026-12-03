<?php
require_once '../includes/functions.php';
requireRole('admin');

if (!isset($_GET['station_id']) || !is_numeric($_GET['station_id'])) {
    header('Location: manage_stations.php');
    exit();
}

$station_id = (int)$_GET['station_id'];
$db = getDB();

// Get station details
$station = $db->prepare("SELECT station_name FROM recycling_stations WHERE station_id = ?");
$station->bind_param("i", $station_id);
$station->execute();
$station_name = $station->get_result()->fetch_assoc()['station_name'];

// Handle staff deletion
if (isset($_GET['remove_staff']) && is_numeric($_GET['remove_staff'])) {
    $user_id = (int)$_GET['remove_staff'];
    $stmt = $db->prepare("
        UPDATE users SET 
            station_id = NULL, 
            position = NULL, 
            employee_id = NULL, 
            hire_date = NULL 
        WHERE user_id = ? AND station_id = ?
    ");
    $stmt->bind_param("ii", $user_id, $station_id);
    if ($stmt->execute()) {
        $_SESSION['success'] = "Staff member removed from station.";
    }
    header("Location: manage_staff.php?station_id=$station_id");
    exit();
}

// Handle staff role update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_staff'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $user_id = (int)$_POST['user_id'];
        $position = sanitize($_POST['position']);
        $employee_id = sanitize($_POST['employee_id']);
        
        $stmt = $db->prepare("
            UPDATE users SET 
                position = ?,
                employee_id = ?
            WHERE user_id = ? AND station_id = ?
        ");
        $stmt->bind_param("ssii", $position, $employee_id, $user_id, $station_id);
        
        if ($stmt->execute()) {
            $_SESSION['success'] = "Staff details updated successfully!";
        } else {
            $_SESSION['error'] = "Failed to update staff.";
        }
        header("Location: manage_staff.php?station_id=$station_id");
        exit();
    }
}

// Handle add existing user as staff
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_staff'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $user_id = (int)$_POST['user_id'];
        $position = sanitize($_POST['position']);
        $employee_id = sanitize($_POST['employee_id']);
        $hire_date = $_POST['hire_date'];
        
        // Check if user already assigned to a station
        $check = $db->prepare("SELECT station_id FROM users WHERE user_id = ?");
        $check->bind_param("i", $user_id);
        $check->execute();
        $existing = $check->get_result()->fetch_assoc();
        
        if ($existing && $existing['station_id']) {
            $_SESSION['error'] = "This user is already assigned to another station.";
        } else {
            $stmt = $db->prepare("
                UPDATE users SET 
                    station_id = ?,
                    position = ?,
                    employee_id = ?,
                    hire_date = ?,
                    user_type = 'station_staff'
                WHERE user_id = ?
            ");
            $stmt->bind_param("isssi", $station_id, $position, $employee_id, $hire_date, $user_id);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = "Staff added successfully!";
            } else {
                $_SESSION['error'] = "Failed to add staff.";
            }
        }
        header("Location: manage_staff.php?station_id=$station_id");
        exit();
    }
}

// Get current staff
$staff = $db->prepare("
    SELECT user_id, username, full_name, email, phone, position, employee_id, hire_date
    FROM users
    WHERE station_id = ?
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
$staff->bind_param("i", $station_id);
$staff->execute();
$station_staff = $staff->get_result()->fetch_all(MYSQLI_ASSOC);

// Get available users (not assigned to any station)
$available = $db->query("
    SELECT user_id, username, full_name, email, user_type 
    FROM users 
    WHERE (station_id IS NULL OR station_id = 0) 
    AND user_type IN ('household', 'agent', 'recycler')
    ORDER BY full_name
")->fetch_all(MYSQLI_ASSOC);

// Staff roles for dropdown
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

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Staff - <?php echo htmlspecialchars($station_name); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-dark sidebar">
                <!-- ... sidebar content ... -->
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Manage Staff: <?php echo htmlspecialchars($station_name); ?></h1>
                    <div>
                        <a href="manage_stations.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> Back to Stations
                        </a>
                        <button class="btn btn-success ms-2" data-bs-toggle="modal" data-bs-target="#addStaffModal">
                            <i class="fas fa-user-plus"></i> Add Staff
                        </button>
                    </div>
                </div>

                <!-- Messages -->
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Current Staff List -->
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-users me-2"></i>Current Staff (<?php echo count($station_staff); ?>)</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($station_staff)): ?>
                            <p class="text-muted text-center py-3">No staff assigned to this station yet.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>Phone</th>
                                            <th>Position</th>
                                            <th>Employee ID</th>
                                            <th>Hire Date</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($station_staff as $staff): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($staff['full_name']); ?></strong>
                                                <br><small><?php echo htmlspecialchars($staff['username']); ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars($staff['email']); ?></td>
                                            <td><?php echo htmlspecialchars($staff['phone'] ?? 'N/A'); ?></td>
                                            <td>
                                                <span class="badge bg-info">
                                                    <?php 
                                                    $pos = str_replace('_', ' ', $staff['position']);
                                                    echo ucwords($pos); 
                                                    ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($staff['employee_id'] ?? 'Not set'); ?></td>
                                            <td><?php echo $staff['hire_date'] ? formatDate($staff['hire_date'], 'd M Y') : 'Not set'; ?></td>
                                            <td>
                                                <button class="btn btn-sm btn-outline-primary" 
                                                        onclick="editStaff(<?php echo $staff['user_id']; ?>, '<?php echo htmlspecialchars(addslashes($staff['full_name'])); ?>', '<?php echo $staff['position']; ?>', '<?php echo $staff['employee_id']; ?>')"
                                                        title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                <a href="?station_id=<?php echo $station_id; ?>&remove_staff=<?php echo $staff['user_id']; ?>" 
                                                   class="btn btn-sm btn-outline-danger"
                                                   onclick="return confirm('Remove <?php echo htmlspecialchars(addslashes($staff['full_name'])); ?> from this station?')"
                                                   title="Remove from station">
                                                    <i class="fas fa-user-minus"></i>
                                                </a>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Add Staff Modal -->
    <div class="modal fade" id="addStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-user-plus me-2"></i>Add Staff to Station</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="add_staff" value="1">
                        
                        <div class="mb-3">
                            <label for="user_id" class="form-label">Select User</label>
                            <select class="form-select" id="user_id" name="user_id" required>
                                <option value="">Choose user...</option>
                                <?php foreach ($available as $user): ?>
                                    <option value="<?php echo $user['user_id']; ?>">
                                        <?php echo htmlspecialchars($user['full_name']); ?> (<?php echo $user['user_type']; ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="position" class="form-label">Position/Role</label>
                            <select class="form-select" id="position" name="position" required>
                                <option value="">Select position...</option>
                                <?php foreach ($staff_roles as $key => $role): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $role; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="employee_id" class="form-label">Employee ID</label>
                            <input type="text" class="form-control" id="employee_id" name="employee_id" 
                                   placeholder="e.g., EMP001">
                        </div>
                        
                        <div class="mb-3">
                            <label for="hire_date" class="form-label">Hire Date</label>
                            <input type="date" class="form-control" id="hire_date" name="hire_date" 
                                   value="<?php echo date('Y-m-d'); ?>">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">Add Staff</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Staff Modal -->
    <div class="modal fade" id="editStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Staff</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="update_staff" value="1">
                        <input type="hidden" name="user_id" id="edit_user_id">
                        
                        <p>Editing: <strong id="edit_user_name"></strong></p>
                        
                        <div class="mb-3">
                            <label for="edit_position" class="form-label">Position/Role</label>
                            <select class="form-select" id="edit_position" name="position" required>
                                <option value="">Select position...</option>
                                <?php foreach ($staff_roles as $key => $role): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $role; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="edit_employee_id" class="form-label">Employee ID</label>
                            <input type="text" class="form-control" id="edit_employee_id" name="employee_id" 
                                   placeholder="e.g., EMP001">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update Staff</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editStaff(userId, userName, position, employeeId) {
            document.getElementById('edit_user_id').value = userId;
            document.getElementById('edit_user_name').textContent = userName;
            document.getElementById('edit_position').value = position;
            document.getElementById('edit_employee_id').value = employeeId || '';
            
            new bootstrap.Modal(document.getElementById('editStaffModal')).show();
        }
    </script>
</body>
</html>