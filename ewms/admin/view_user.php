<?php
require_once '../includes/functions.php';
requireRole('admin');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: manage_users.php');
    exit();
}

$user_id = (int)$_GET['id'];
$db = getDB();

// Handle approval/rejection directly from view page
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $action = $_POST['action'];
        $rejection_reason = sanitize($_POST['rejection_reason'] ?? '');
        
        if ($action == 'approve') {
            $stmt = $db->prepare("
                UPDATE users 
                SET approval_status = 'approved', 
                    approved_by = ?, 
                    approved_at = NOW(),
                    rejection_reason = NULL
                WHERE user_id = ? AND user_type IN ('agent', 'recycler')
            ");
            $stmt->bind_param("ii", $_SESSION['user_id'], $user_id);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = "User has been approved successfully!";
                logActivity($_SESSION['user_id'], 'USER_APPROVED', "Approved user ID: $user_id from view page");
                header("Location: view_user.php?id=$user_id");
                exit();
            }
        } elseif ($action == 'reject') {
            if (empty($rejection_reason)) {
                $error = 'Please provide a reason for rejection.';
            } else {
                $stmt = $db->prepare("
                    UPDATE users 
                    SET approval_status = 'rejected', 
                        rejection_reason = ?,
                        approved_by = ?,
                        approved_at = NOW()
                    WHERE user_id = ? AND user_type IN ('agent', 'recycler')
                ");
                $stmt->bind_param("sii", $rejection_reason, $_SESSION['user_id'], $user_id);
                
                if ($stmt->execute()) {
                    $_SESSION['success'] = "User has been rejected.";
                    logActivity($_SESSION['user_id'], 'USER_REJECTED', "Rejected user ID: $user_id from view page");
                    header("Location: view_user.php?id=$user_id");
                    exit();
                }
            }
        }
    }
}

// Get user details
$stmt = $db->prepare("
    SELECT u.*, 
           (SELECT COUNT(*) FROM e_waste_reports WHERE user_id = u.user_id) as report_count,
           (SELECT COUNT(*) FROM assignments WHERE agent_id = u.user_id) as assignment_count,
           (SELECT COUNT(*) FROM processing_outcomes WHERE recycler_id = u.user_id) as processing_count,
           (SELECT COUNT(*) FROM agent_ratings WHERE agent_id = u.user_id) as rating_count,
           (SELECT AVG(rating) FROM agent_ratings WHERE agent_id = u.user_id) as avg_rating,
           a.full_name as approved_by_name
    FROM users u
    LEFT JOIN users a ON u.approved_by = a.user_id
    WHERE u.user_id = ?
");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

if (!$user) {
    header('Location: manage_users.php');
    exit();
}

// Get recent activity
$activity = $db->prepare("
    SELECT * FROM system_logs 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 10
");
$activity->bind_param("i", $user_id);
$activity->execute();
$recent_activity = $activity->get_result()->fetch_all(MYSQLI_ASSOC);

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View User - <?php echo htmlspecialchars($user['full_name']); ?></title>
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
                            <a class="nav-link" href="approve_users.php">
                                <i class="fas fa-check-circle me-2"></i>Approve Users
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
                    <h1 class="h2">User Details</h1>
                    <div>
                        <a href="javascript:history.back()" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> Back
                        </a>
                    </div>
                </div>

                <!-- Success/Error Messages -->
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($error)): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <!-- User Info Card -->
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">User Information</h5>
                        <?php if (in_array($user['user_type'], ['agent', 'recycler']) && $user['approval_status'] == 'pending'): ?>
                        <div>
                            <button type="button" class="btn btn-success btn-sm me-2" data-bs-toggle="modal" data-bs-target="#approveModal">
                                <i class="fas fa-check"></i> Approve
                            </button>
                            <button type="button" class="btn btn-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectModal">
                                <i class="fas fa-times"></i> Reject
                            </button>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3">
                                <strong>User ID:</strong>
                                <p>#<?php echo $user['user_id']; ?></p>
                            </div>
                            <div class="col-md-3">
                                <strong>Username:</strong>
                                <p><?php echo htmlspecialchars($user['username']); ?></p>
                            </div>
                            <div class="col-md-3">
                                <strong>Full Name:</strong>
                                <p><?php echo htmlspecialchars($user['full_name']); ?></p>
                            </div>
                            <div class="col-md-3">
                                <strong>User Type:</strong>
                                <p>
                                    <span class="badge bg-<?php 
                                        echo $user['user_type'] == 'admin' ? 'danger' : 
                                            ($user['user_type'] == 'agent' ? 'warning' : 
                                            ($user['user_type'] == 'recycler' ? 'success' : 'info')); 
                                    ?> p-2">
                                        <?php echo ucfirst($user['user_type']); ?>
                                    </span>
                                </p>
                            </div>
                            <div class="col-md-3">
                                <strong>Email:</strong>
                                <p><?php echo htmlspecialchars($user['email']); ?></p>
                            </div>
                            <div class="col-md-3">
                                <strong>Phone:</strong>
                                <p><?php echo htmlspecialchars($user['phone'] ?? 'Not provided'); ?></p>
                            </div>
                            <div class="col-md-3">
                                <strong>Status:</strong>
                                <p>
                                    <?php if ($user['is_active']): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Inactive</span>
                                    <?php endif; ?>
                                </p>
                            </div>
                            <div class="col-md-3">
                                <strong>Approval Status:</strong>
                                <p>
                                    <?php 
                                    $approval_colors = [
                                        'approved' => 'success',
                                        'pending' => 'warning',
                                        'rejected' => 'danger'
                                    ];
                                    $color = $approval_colors[$user['approval_status']] ?? 'secondary';
                                    ?>
                                    <span class="badge bg-<?php echo $color; ?> p-2">
                                        <?php echo ucfirst($user['approval_status']); ?>
                                    </span>
                                </p>
                            </div>
                            <div class="col-md-3">
                                <strong>Registered:</strong>
                                <p><?php echo formatDate($user['created_at'], 'd M Y'); ?></p>
                            </div>
                            <div class="col-md-3">
                                <strong>Last Login:</strong>
                                <p><?php echo $user['last_login'] ? formatDate($user['last_login'], 'd M Y H:i') : 'Never'; ?></p>
                            </div>
                            <?php if ($user['approved_at']): ?>
                            <div class="col-md-3">
                                <strong>Approved/Rejected:</strong>
                                <p><?php echo formatDate($user['approved_at'], 'd M Y H:i'); ?></p>
                            </div>
                            <div class="col-md-3">
                                <strong>Processed By:</strong>
                                <p><?php echo htmlspecialchars($user['approved_by_name'] ?? 'System'); ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                        
                        <?php if ($user['rejection_reason']): ?>
                        <div class="alert alert-danger mt-3">
                            <strong>Rejection Reason:</strong><br>
                            <?php echo nl2br(htmlspecialchars($user['rejection_reason'])); ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card text-white bg-info">
                            <div class="card-body">
                                <h6 class="card-title">Reports</h6>
                                <h2 class="mb-0"><?php echo $user['report_count']; ?></h2>
                            </div>
                        </div>
                    </div>
                    <?php if ($user['user_type'] == 'agent'): ?>
                    <div class="col-md-3">
                        <div class="card text-white bg-warning">
                            <div class="card-body">
                                <h6 class="card-title">Assignments</h6>
                                <h2 class="mb-0"><?php echo $user['assignment_count']; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-success">
                            <div class="card-body">
                                <h6 class="card-title">Reviews</h6>
                                <h2 class="mb-0"><?php echo $user['rating_count']; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-primary">
                            <div class="card-body">
                                <h6 class="card-title">Avg Rating</h6>
                                <h2 class="mb-0"><?php echo number_format($user['avg_rating'] ?? 0, 1); ?></h2>
                            </div>
                        </div>
                    </div>
                    <?php elseif ($user['user_type'] == 'recycler'): ?>
                    <div class="col-md-3">
                        <div class="card text-white bg-success">
                            <div class="card-body">
                                <h6 class="card-title">Processed</h6>
                                <h2 class="mb-0"><?php echo $user['processing_count']; ?></h2>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <!-- Address -->
                <?php if ($user['address']): ?>
                <div class="card mb-4">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0">Address</h5>
                    </div>
                    <div class="card-body">
                        <p><?php echo nl2br(htmlspecialchars($user['address'])); ?></p>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Recent Activity -->
                <div class="card">
                    <div class="card-header bg-dark text-white">
                        <h5 class="mb-0">Recent Activity</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recent_activity)): ?>
                            <p class="text-muted text-center py-3">No recent activity.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm">
                                    <thead>
                                        <tr>
                                            <th>Date/Time</th>
                                            <th>Action</th>
                                            <th>Description</th>
                                            <th>IP Address</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_activity as $log): ?>
                                        <tr>
                                            <td><?php echo formatDate($log['created_at']); ?></td>
                                            <td>
                                                <span class="badge bg-secondary"><?php echo htmlspecialchars($log['action']); ?></span>
                                            </td>
                                            <td><?php echo htmlspecialchars($log['description']); ?></td>
                                            <td><small><?php echo $log['ip_address']; ?></small></td>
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
                        <input type="hidden" name="action" value="approve">
                        
                        <p>Are you sure you want to approve <strong><?php echo htmlspecialchars($user['full_name']); ?></strong>?</p>
                        <p class="text-muted small">Once approved, they will be able to login and access the system.</p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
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
                        <input type="hidden" name="action" value="reject">
                        
                        <p>Reject <strong><?php echo htmlspecialchars($user['full_name']); ?></strong></p>
                        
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
</body>
</html>