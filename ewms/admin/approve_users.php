<?php
require_once '../includes/functions.php';
requireRole('admin');

$page_title = 'Approve Users';
$db = getDB();

// Handle approval/rejection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $user_id = (int)$_POST['user_id'];
        $action = $_POST['action'];
        $rejection_reason = sanitize($_POST['rejection_reason'] ?? '');
        
        if ($action == 'approve') {
            // First, get the user's details to check if they are station staff
            $user_check = $db->prepare("SELECT user_type, station_id FROM users WHERE user_id = ?");
            $user_check->bind_param("i", $user_id);
            $user_check->execute();
            $user_data = $user_check->get_result()->fetch_assoc();
            
            // If this is station staff and they don't have a station_id, assign default
            if ($user_data['user_type'] == 'station_staff' && empty($user_data['station_id'])) {
                // Get the first available station or default station
                $station_result = $db->query("SELECT station_id FROM recycling_stations LIMIT 1");
                if ($station_result->num_rows > 0) {
                    $default_station = $station_result->fetch_assoc();
                    $default_station_id = $default_station['station_id'];
                    
                    $stmt = $db->prepare("
                        UPDATE users 
                        SET approval_status = 'approved', 
                            station_id = ?,
                            approved_by = ?, 
                            approved_at = NOW(),
                            rejection_reason = NULL
                        WHERE user_id = ? AND user_type IN ('agent', 'recycler', 'station_staff')
                    ");
                    $stmt->bind_param("iii", $default_station_id, $_SESSION['user_id'], $user_id);
                } else {
                    $_SESSION['error'] = "No stations available. Please create a station first.";
                    header('Location: approve_users.php');
                    exit();
                }
            } else {
                // Regular approval for other user types or station staff with station already assigned
                $stmt = $db->prepare("
                    UPDATE users 
                    SET approval_status = 'approved', 
                        approved_by = ?, 
                        approved_at = NOW(),
                        rejection_reason = NULL
                    WHERE user_id = ? AND user_type IN ('agent', 'recycler', 'station_staff')
                ");
                $stmt->bind_param("ii", $_SESSION['user_id'], $user_id);
            }
            
            if ($stmt->execute()) {
                // Get user details for notification
                $user = getUserById($user_id);
                $_SESSION['success'] = "User " . $user['full_name'] . " has been approved.";
                logActivity($_SESSION['user_id'], 'USER_APPROVED', "Approved user ID: $user_id");
            }
            $stmt->close();
        } elseif ($action == 'reject') {
            if (empty($rejection_reason)) {
                $_SESSION['error'] = 'Please provide a reason for rejection.';
            } else {
                $stmt = $db->prepare("
                    UPDATE users 
                    SET approval_status = 'rejected', 
                        rejection_reason = ?,
                        approved_by = ?,
                        approved_at = NOW()
                    WHERE user_id = ? AND user_type IN ('agent', 'recycler', 'station_staff')
                ");
                $stmt->bind_param("sii", $rejection_reason, $_SESSION['user_id'], $user_id);
                
                if ($stmt->execute()) {
                    $user = getUserById($user_id);
                    $_SESSION['success'] = "User " . $user['full_name'] . " has been rejected.";
                    logActivity($_SESSION['user_id'], 'USER_REJECTED', "Rejected user ID: $user_id");
                }
                $stmt->close();
            }
        }
        header('Location: approve_users.php');
        exit();
    }
}

// Get stations for reference
$stations = $db->query("SELECT station_id, station_name FROM recycling_stations")->fetch_all(MYSQLI_ASSOC);
$station_map = [];
foreach ($stations as $station) {
    $station_map[$station['station_id']] = $station['station_name'];
}

// Get pending users
$pending_users = $db->query("
    SELECT user_id, username, full_name, email, phone, user_type, created_at, station_id, position
    FROM users
    WHERE user_type IN ('agent', 'recycler', 'station_staff') AND approval_status = 'pending'
    ORDER BY 
        CASE user_type 
            WHEN 'station_staff' THEN 1 
            WHEN 'agent' THEN 2 
            WHEN 'recycler' THEN 3 
        END,
        created_at ASC
")->fetch_all(MYSQLI_ASSOC);

// Get recently approved/rejected
$recent_actions = $db->query("
    SELECT u.user_id, u.full_name, u.email, u.user_type, u.approval_status, 
           u.rejection_reason, u.approved_at, a.full_name as approved_by_name,
           u.station_id, u.position
    FROM users u
    LEFT JOIN users a ON u.approved_by = a.user_id
    WHERE u.user_type IN ('agent', 'recycler', 'station_staff') AND u.approval_status != 'pending'
    ORDER BY u.approved_at DESC
    LIMIT 20
")->fetch_all(MYSQLI_ASSOC);

$csrf_token = generateCSRFToken();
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
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-dark sidebar">
                <div class="position-sticky pt-3">
                    <div class="text-center text-white mb-4">
                        <h5><?php echo APP_NAME; ?></h5>
                        <small>Admin Panel</small>
                    </div>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_users.php">
                                <i class="fas fa-users me-2"></i>Manage Users
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="approve_users.php">
                                <i class="fas fa-check-circle me-2"></i>Approve Users
                                <?php if (count($pending_users) > 0): ?>
                                    <span class="badge bg-danger float-end"><?php echo count($pending_users); ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_reports.php">
                                <i class="fas fa-file-alt me-2"></i>All Reports
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="assign_collection.php">
                                <i class="fas fa-tasks me-2"></i>Assign Collections
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="categories.php">
                                <i class="fas fa-tags me-2"></i>Categories
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="reports_analytics.php">
                                <i class="fas fa-chart-bar me-2"></i>Analytics
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="system_logs.php">
                                <i class="fas fa-history me-2"></i>System Logs
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../profile.php">
                                <i class="fas fa-user me-2"></i>Profile
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Approve Users</h1>
                    <?php if (empty($stations)): ?>
                        <div class="alert alert-warning py-1 px-3 mb-0">
                            <i class="fas fa-exclamation-triangle me-1"></i>
                            No stations configured! <a href="manage_stations.php" class="alert-link">Add Station</a>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Messages -->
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

                <!-- Pending Approvals -->
                <div class="card mb-4">
                    <div class="card-header bg-warning text-white">
                        <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Pending Approvals (<?php echo count($pending_users); ?>)</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($pending_users)): ?>
                            <p class="text-muted text-center py-3">No pending approvals.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Registered</th>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>Phone</th>
                                            <th>Type</th>
                                            <th>Station/Position</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pending_users as $user): ?>
                                        <tr>
                                            <td><?php echo formatDate($user['created_at'], 'd M Y'); ?></td>
                                            <td><strong><?php echo htmlspecialchars($user['full_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                                            <td><?php echo htmlspecialchars($user['phone'] ?: '-'); ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $user['user_type'] == 'agent' ? 'warning' : 
                                                        ($user['user_type'] == 'recycler' ? 'success' : 'info'); 
                                                ?>">
                                                    <?php 
                                                    if ($user['user_type'] == 'station_staff') {
                                                        echo 'Station Staff';
                                                    } else {
                                                        echo ucfirst($user['user_type']); 
                                                    }
                                                    ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($user['user_type'] == 'station_staff'): ?>
                                                    <?php if (!empty($user['station_id'])): ?>
                                                        <small>
                                                            Station: <?php echo $station_map[$user['station_id']] ?? 'Unknown'; ?><br>
                                                            Position: <?php echo ucfirst(str_replace('_', ' ', $user['position'] ?? 'staff')); ?>
                                                        </small>
                                                    <?php else: ?>
                                                        <small class="text-warning">
                                                            <i class="fas fa-exclamation-triangle"></i>
                                                            No station assigned - will be auto-assigned
                                                        </small>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <button type="button" class="btn btn-sm btn-success" 
                                                        onclick="approveUser(<?php echo $user['user_id']; ?>, '<?php echo htmlspecialchars(addslashes($user['full_name'])); ?>')"
                                                        <?php echo (empty($stations) && $user['user_type'] == 'station_staff') ? 'disabled title="No stations available"' : ''; ?>>
                                                    <i class="fas fa-check"></i> Approve
                                                </button>
                                                <button type="button" class="btn btn-sm btn-danger" 
                                                        onclick="rejectUser(<?php echo $user['user_id']; ?>, '<?php echo htmlspecialchars(addslashes($user['full_name'])); ?>')">
                                                    <i class="fas fa-times"></i> Reject
                                                </button>
                                                <a href="view_user.php?id=<?php echo $user['user_id']; ?>" class="btn btn-sm btn-outline-info">
                                                    <i class="fas fa-eye"></i> View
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

                <!-- Recent Actions -->
                <?php if (!empty($recent_actions)): ?>
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-history me-2"></i>Recent Approvals/Rejections</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Type</th>
                                        <th>Station/Position</th>
                                        <th>Status</th>
                                        <th>Processed By</th>
                                        <th>Reason</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_actions as $action): ?>
                                    <tr>
                                        <td><?php echo formatDate($action['approved_at'], 'd M Y H:i'); ?></td>
                                        <td><?php echo htmlspecialchars($action['full_name']); ?></td>
                                        <td><?php echo htmlspecialchars($action['email']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $action['user_type'] == 'agent' ? 'warning' : 
                                                    ($action['user_type'] == 'recycler' ? 'success' : 'info'); 
                                            ?>">
                                                <?php 
                                                if ($action['user_type'] == 'station_staff') {
                                                    echo 'Station Staff';
                                                } else {
                                                    echo ucfirst($action['user_type']); 
                                                }
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php if ($action['user_type'] == 'station_staff'): ?>
                                                <small>
                                                    Station: <?php echo $station_map[$action['station_id']] ?? 'Unknown'; ?><br>
                                                    Position: <?php echo ucfirst(str_replace('_', ' ', $action['position'] ?? 'staff')); ?>
                                                </small>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php echo $action['approval_status'] == 'approved' ? 'success' : 'danger'; ?>">
                                                <?php echo ucfirst($action['approval_status']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($action['approved_by_name'] ?: 'System'); ?></td>
                                        <td>
                                            <?php if ($action['rejection_reason']): ?>
                                                <small class="text-danger"><?php echo htmlspecialchars($action['rejection_reason']); ?></small>
                                            <?php else: ?>
                                                -
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <!-- Approve Modal -->
    <div class="modal fade" id="approveModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Approve User</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="user_id" id="approve_user_id">
                        <input type="hidden" name="action" value="approve">
                        
                        <p>Are you sure you want to approve <strong id="approve_user_name"></strong>?</p>
                        
                        <?php if (empty($stations)): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                No stations available. Please <a href="manage_stations.php" class="alert-link">add a station</a> first.
                            </div>
                        <?php else: ?>
                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <span id="approve_message">Once approved, this user will be able to login and access the system.</span>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success" <?php echo empty($stations) ? 'disabled' : ''; ?>>
                            <i class="fas fa-check me-2"></i>Approve User
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Reject Modal -->
    <div class="modal fade" id="rejectModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-times-circle me-2"></i>Reject User</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="user_id" id="reject_user_id">
                        <input type="hidden" name="action" value="reject">
                        
                        <p>Reject <strong id="reject_user_name"></strong></p>
                        
                        <div class="mb-3">
                            <label for="rejection_reason" class="form-label">Reason for Rejection <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="rejection_reason" name="rejection_reason" rows="3" 
                                      placeholder="Please explain why this user is being rejected..." required></textarea>
                            <small class="text-muted">This reason will be visible to the user when they try to login.</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-times me-2"></i>Reject User
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function approveUser(userId, userName) {
            document.getElementById('approve_user_id').value = userId;
            document.getElementById('approve_user_name').textContent = userName;
            
            // Check if this is a station staff user without station
            <?php 
            // This is a simplification - in production, you'd want to check the actual user type
            ?>
            
            new bootstrap.Modal(document.getElementById('approveModal')).show();
        }

        function rejectUser(userId, userName) {
            document.getElementById('reject_user_id').value = userId;
            document.getElementById('reject_user_name').textContent = userName;
            new bootstrap.Modal(document.getElementById('rejectModal')).show();
        }
    </script>
</body>
</html>