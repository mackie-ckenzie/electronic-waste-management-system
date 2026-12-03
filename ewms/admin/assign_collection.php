<?php
require_once '../includes/functions.php';
requireRole('admin');

$page_title = 'Assign Collection';
$db = getDB();
$error = '';
$success = '';

// Get all pending reports
$pending_reports = $db->query("
    SELECT r.*, u.full_name, u.phone, u.address,
           c.category_name, c.hazard_level
    FROM e_waste_reports r
    JOIN users u ON r.user_id = u.user_id
    JOIN categories c ON r.category_id = c.category_id
    WHERE r.status = 'pending'
    ORDER BY r.created_at ASC
")->fetch_all(MYSQLI_ASSOC);

// Get all active agents
$agents = getCollectionAgents();

// Handle assignment submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $report_id = (int)$_POST['report_id'];
        $agent_id = (int)$_POST['agent_id'];
        $scheduled_date = $_POST['scheduled_date'];
        $scheduled_time = $_POST['scheduled_time'];
        $notes = sanitize($_POST['notes'] ?? '');
        
        // Begin transaction
        $db->begin_transaction();
        
        try {
            // Create assignment
            $stmt = $db->prepare("
                INSERT INTO assignments (report_id, agent_id, assigned_by, scheduled_date, scheduled_time, status)
                VALUES (?, ?, ?, ?, ?, 'pending')
            ");
            $stmt->bind_param("iiiss", $report_id, $agent_id, $_SESSION['user_id'], $scheduled_date, $scheduled_time);
            $stmt->execute();
            $assignment_id = $db->insert_id;
            
            // Update report status
            $stmt = $db->prepare("UPDATE e_waste_reports SET status = 'assigned', updated_at = NOW() WHERE report_id = ?");
            $stmt->bind_param("i", $report_id);
            $stmt->execute();
            
            // Log activity
            logActivity($_SESSION['user_id'], 'ASSIGNMENT_CREATED', "Assigned report #$report_id to agent #$agent_id");
            
            $db->commit();
            $success = "Report #$report_id has been assigned successfully!";
            
            // Refresh pending reports list
            $pending_reports = $db->query("
                SELECT r.*, u.full_name, u.phone, u.address,
                       c.category_name, c.hazard_level
                FROM e_waste_reports r
                JOIN users u ON r.user_id = u.user_id
                JOIN categories c ON r.category_id = c.category_id
                WHERE r.status = 'pending'
                ORDER BY r.created_at ASC
            ")->fetch_all(MYSQLI_ASSOC);
            
        } catch (Exception $e) {
            $db->rollback();
            $error = "Failed to assign report: " . $e->getMessage();
        }
    }
}

// Handle single report assignment (from manage_reports page)
$selected_report = null;
if (isset($_GET['report_id'])) {
    $report_id = (int)$_GET['report_id'];
    $selected_report = getReportDetails($report_id);
}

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
                            <a class="nav-link" href="manage_reports.php">
                                <i class="fas fa-file-alt me-2"></i>All Reports
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="assign_collection.php">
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
                            <a class="nav-link" href="profile.php">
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
                    <h1 class="h2">Assign Collection Tasks</h1>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>

                <?php if ($selected_report): ?>
                    <!-- Quick Assignment Form -->
                    <div class="card mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">Quick Assignment for Report #<?php echo $selected_report['report_id']; ?></h5>
                        </div>
                        <div class="card-body">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <strong>Reporter:</strong> <?php echo htmlspecialchars($selected_report['full_name']); ?><br>
                                    <strong>Contact:</strong> <?php echo htmlspecialchars($selected_report['phone']); ?><br>
                                    <strong>Category:</strong> <?php echo htmlspecialchars($selected_report['category_name']); ?>
                                </div>
                                <div class="col-md-6">
                                    <strong>Quantity:</strong> <?php echo $selected_report['quantity'] . ' ' . $selected_report['quantity_unit']; ?><br>
                                    <strong>Address:</strong> <?php echo htmlspecialchars($selected_report['pickup_address']); ?><br>
                                    <strong>Preferred Date:</strong> <?php echo $selected_report['preferred_date'] ?: 'Not specified'; ?>
                                </div>
                            </div>
                            
                            <form method="POST">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                <input type="hidden" name="report_id" value="<?php echo $selected_report['report_id']; ?>">
                                
                                <div class="row">
                                    <div class="col-md-6 mb-3">
                                        <label for="agent_id" class="form-label">Select Agent <span class="text-danger">*</span></label>
                                        <select class="form-select" id="agent_id" name="agent_id" required>
                                            <option value="">Choose Agent</option>
                                            <?php foreach ($agents as $agent): ?>
                                                <option value="<?php echo $agent['user_id']; ?>">
                                                    <?php echo htmlspecialchars($agent['full_name']); ?> - 
                                                    <?php echo htmlspecialchars($agent['phone']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    
                                    <div class="col-md-3 mb-3">
                                        <label for="scheduled_date" class="form-label">Scheduled Date</label>
                                        <input type="date" class="form-control" id="scheduled_date" name="scheduled_date" 
                                               value="<?php echo date('Y-m-d', strtotime('+1 day')); ?>"
                                               min="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                    
                                    <div class="col-md-3 mb-3">
                                        <label for="scheduled_time" class="form-label">Scheduled Time</label>
                                        <input type="time" class="form-control" id="scheduled_time" name="scheduled_time">
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="notes" class="form-label">Assignment Notes</label>
                                    <textarea class="form-control" id="notes" name="notes" rows="2"></textarea>
                                </div>
                                
                                <button type="submit" name="assign" class="btn btn-success">
                                    <i class="fas fa-check-circle"></i> Assign Now
                                </button>
                                <a href="assign_collection.php" class="btn btn-outline-secondary">Cancel</a>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Pending Reports List -->
                <div class="card">
                    <div class="card-header bg-warning text-white">
                        <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Pending Reports (<?php echo count($pending_reports); ?>)</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($pending_reports)): ?>
                            <p class="text-muted">No pending reports to assign.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Date</th>
                                            <th>Reporter</th>
                                            <th>Category</th>
                                            <th>Quantity</th>
                                            <th>Location</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pending_reports as $report): ?>
                                        <tr>
                                            <td>#<?php echo $report['report_id']; ?></td>
                                            <td><?php echo formatDate($report['created_at'], 'd M Y'); ?></td>
                                            <td>
                                                <?php echo htmlspecialchars($report['full_name']); ?>
                                                <br><small><?php echo htmlspecialchars($report['phone']); ?></small>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($report['category_name']); ?>
                                                <br>
                                                <span class="badge bg-<?php 
                                                    echo $report['hazard_level'] == 'high' ? 'danger' : 
                                                        ($report['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($report['hazard_level']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $report['quantity'] . ' ' . $report['quantity_unit']; ?></td>
                                            <td>
                                                <small><?php echo htmlspecialchars(substr($report['pickup_address'], 0, 30)) . '...'; ?></small>
                                            </td>
                                            <td>
                                                <button type="button" class="btn btn-sm btn-success" 
                                                        onclick="showAssignmentForm(<?php echo $report['report_id']; ?>)">
                                                    <i class="fas fa-user-plus"></i> Assign
                                                </button>
                                                <a href="view_report.php?id=<?php echo $report['report_id']; ?>" 
                                                   class="btn btn-sm btn-outline-info">
                                                    <i class="fas fa-eye"></i>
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

                <!-- Assignment Modal -->
                <div class="modal fade" id="assignmentModal" tabindex="-1">
                    <div class="modal-dialog modal-lg">
                        <div class="modal-content">
                            <div class="modal-header bg-success text-white">
                                <h5 class="modal-title">Assign Collection Task</h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body" id="assignmentModalBody">
                                <!-- Loaded via JavaScript -->
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showAssignmentForm(reportId) {
            // In a real implementation, you'd load the form via AJAX
            // For now, redirect to the assignment page with report_id
            window.location.href = 'assign_collection.php?report_id=' + reportId;
        }
    </script>
</body>
</html>