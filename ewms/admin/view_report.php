<?php
require_once '../includes/functions.php';
requireRole('admin');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: manage_reports.php');
    exit();
}

$report_id = (int)$_GET['id'];
$db = getDB();

// Get report details
$report = getReportDetails($report_id);

if (!$report) {
    header('Location: manage_reports.php');
    exit();
}

// Get assignment history
$assignments = $db->prepare("
    SELECT a.*, u.full_name as agent_name, u.email as agent_email, u.phone as agent_phone,
           adm.full_name as assigned_by_name
    FROM assignments a
    LEFT JOIN users u ON a.agent_id = u.user_id
    LEFT JOIN users adm ON a.assigned_by = adm.user_id
    WHERE a.report_id = ?
    ORDER BY a.assigned_date DESC
");
$assignments->bind_param("i", $report_id);
$assignments->execute();
$assignment_history = $assignments->get_result()->fetch_all(MYSQLI_ASSOC);

// Get processing outcomes
$outcomes = $db->prepare("
    SELECT po.*, u.full_name as recycler_name, a.assignment_id
    FROM processing_outcomes po
    JOIN assignments a ON po.assignment_id = a.assignment_id
    JOIN users u ON po.recycler_id = u.user_id
    WHERE a.report_id = ?
    ORDER BY po.processed_date DESC
");
$outcomes->bind_param("i", $report_id);
$outcomes->execute();
$processing_history = $outcomes->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Report #<?php echo $report_id; ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-dark sidebar">
                <!-- Same sidebar as before -->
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
                            <a class="nav-link active" href="manage_reports.php">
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
                    <h1 class="h2">Report Details #<?php echo $report_id; ?></h1>
                    <div>
                        <span class="badge bg-<?php echo getStatusBadgeClass($report['status']); ?> p-2 me-2">
                            <?php echo ucfirst($report['status']); ?>
                        </span>
                        <a href="manage_reports.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> Back
                        </a>
                    </div>
                </div>

                <div class="row">
                    <!-- Report Information -->
                    <div class="col-md-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Report Information</h5>
                            </div>
                            <div class="card-body">
                                <table class="table table-borderless">
                                    <tr>
                                        <th width="40%">Report ID:</th>
                                        <td><strong>#<?php echo $report['report_id']; ?></strong></td>
                                    </tr>
                                    <tr>
                                        <th>Date Submitted:</th>
                                        <td><?php echo formatDate($report['created_at']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Last Updated:</th>
                                        <td><?php echo $report['updated_at'] ? formatDate($report['updated_at']) : 'Never'; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Category:</th>
                                        <td>
                                            <?php echo htmlspecialchars($report['category_name']); ?>
                                            <span class="badge bg-<?php 
                                                echo $report['hazard_level'] == 'high' ? 'danger' : 
                                                    ($report['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                            ?>">
                                                <?php echo ucfirst($report['hazard_level']); ?> hazard
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th>Quantity:</th>
                                        <td><?php echo $report['quantity'] . ' ' . $report['quantity_unit']; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Description:</th>
                                        <td><?php echo nl2br(htmlspecialchars($report['description'] ?: 'No description provided')); ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Reporter Information -->
                    <div class="col-md-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-user me-2"></i>Reporter Information</h5>
                            </div>
                            <div class="card-body">
                                <table class="table table-borderless">
                                    <tr>
                                        <th width="40%">Name:</th>
                                        <td><strong><?php echo htmlspecialchars($report['full_name']); ?></strong></td>
                                    </tr>
                                    <tr>
                                        <th>Email:</th>
                                        <td><?php echo htmlspecialchars($report['email']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Phone:</th>
                                        <td><?php echo htmlspecialchars($report['phone'] ?: 'Not provided'); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Address:</th>
                                        <td><?php echo nl2br(htmlspecialchars($report['user_address'] ?: 'Not provided')); ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Collection Details -->
                    <div class="col-md-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0"><i class="fas fa-truck me-2"></i>Collection Details</h5>
                            </div>
                            <div class="card-body">
                                <table class="table table-borderless">
                                    <tr>
                                        <th width="40%">Pickup Address:</th>
                                        <td><?php echo nl2br(htmlspecialchars($report['pickup_address'])); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Preferred Date:</th>
                                        <td><?php echo $report['preferred_date'] ? formatDate($report['preferred_date'], 'd M Y') : 'Not specified'; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Preferred Time:</th>
                                        <td><?php echo $report['preferred_time'] ?: 'Not specified'; ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Quick Actions -->
                    <div class="col-md-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-bolt me-2"></i>Quick Actions</h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <?php if ($report['status'] == 'pending'): ?>
                                        <a href="assign_collection.php?report_id=<?php echo $report['report_id']; ?>" 
                                           class="btn btn-success">
                                            <i class="fas fa-user-plus"></i> Assign to Agent
                                        </a>
                                    <?php endif; ?>
                                    
                                    <button onclick="window.print()" class="btn btn-outline-primary">
                                        <i class="fas fa-print"></i> Print Report
                                    </button>
                                    
                                    <a href="export_report.php?id=<?php echo $report['report_id']; ?>" 
                                       class="btn btn-outline-success">
                                        <i class="fas fa-download"></i> Export as PDF
                                    </a>
                                    
                                    <?php if ($report['status'] == 'cancelled'): ?>
                                        <button class="btn btn-warning" disabled>
                                            <i class="fas fa-exclamation-triangle"></i> Report Cancelled
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Assignment History -->
                <?php if (!empty($assignment_history)): ?>
                <div class="card mb-4">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0"><i class="fas fa-history me-2"></i>Assignment History</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Date Assigned</th>
                                        <th>Agent</th>
                                        <th>Assigned By</th>
                                        <th>Scheduled</th>
                                        <th>Status</th>
                                        <th>Completed</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($assignment_history as $assignment): ?>
                                    <tr>
                                        <td><?php echo formatDate($assignment['assigned_date']); ?></td>
                                        <td>
                                            <?php echo htmlspecialchars($assignment['agent_name']); ?>
                                            <br><small><?php echo $assignment['agent_phone']; ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($assignment['assigned_by_name']); ?></td>
                                        <td>
                                            <?php 
                                            if ($assignment['scheduled_date']) {
                                                echo formatDate($assignment['scheduled_date'], 'd M Y');
                                                if ($assignment['scheduled_time']) {
                                                    echo '<br>' . $assignment['scheduled_time'];
                                                }
                                            } else {
                                                echo 'Not scheduled';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-<?php echo getStatusBadgeClass($assignment['status']); ?>">
                                                <?php echo ucfirst($assignment['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php echo $assignment['completed_date'] ? formatDate($assignment['completed_date']) : '-'; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Processing History -->
                <?php if (!empty($processing_history)): ?>
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-recycle me-2"></i>Processing History</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Date Processed</th>
                                        <th>Recycler</th>
                                        <th>Method</th>
                                        <th>Weight</th>
                                        <th>Certificate</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($processing_history as $process): ?>
                                    <tr>
                                        <td><?php echo formatDate($process['processed_date']); ?></td>
                                        <td><?php echo htmlspecialchars($process['recycler_name']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $process['processing_method'] == 'recycled' ? 'success' : 
                                                    ($process['processing_method'] == 'refurbished' ? 'info' : 
                                                    ($process['processing_method'] == 'donated' ? 'primary' : 'warning')); 
                                            ?>">
                                                <?php echo ucfirst($process['processing_method']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo $process['weight_processed'] ? $process['weight_processed'] . ' kg' : '-'; ?></td>
                                        <td>
                                            <?php if ($process['certificate_number']): ?>
                                                <a href="view_certificate.php?id=<?php echo $process['outcome_id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary">
                                                    <i class="fas fa-certificate"></i> View
                                                </a>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>