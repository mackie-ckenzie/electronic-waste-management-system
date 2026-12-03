<?php
require_once '../includes/functions.php';
requireRole('household'); // Only households can access this

$page_title = 'User Dashboard';
$user = getUserById($_SESSION['user_id']);

// Get user's recent reports
$db = getDB();

// Check if user has rated the system
$rated_check = $db->prepare("SELECT system_rating_id FROM system_ratings WHERE user_id = ?");
$rated_check->bind_param("i", $_SESSION['user_id']);
$rated_check->execute();
$has_rated = $rated_check->get_result()->num_rows > 0;

$stmt = $db->prepare("
    SELECT r.*, c.category_name 
    FROM e_waste_reports r
    JOIN categories c ON r.category_id = c.category_id
    WHERE r.user_id = ?
    ORDER BY r.created_at DESC
    LIMIT 5
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$recent_reports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get statistics
$stats = [];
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
                        <small>Welcome, <?php echo htmlspecialchars($user['full_name']); ?></small>
                    </div>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link active" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="submit_report.php">
                                <i class="fas fa-plus-circle me-2"></i>Report E-Waste
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="my_reports.php">
                                <i class="fas fa-list me-2"></i>My Reports
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="track_status.php">
                                <i class="fas fa-truck me-2"></i>Track Collections
                            </a>
                        </li>
                        <!-- Recycling Stations Link -->
                        <li class="nav-item">
                            <a class="nav-link" href="../stations.php">
                                <i class="fas fa-building me-2"></i>Recycling Stations
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="rate_system.php">
                                <i class="fas fa-star me-2"></i>Rate System
                                <?php if (!$has_rated): ?>
                                    <span class="badge bg-warning float-end">+20</span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="referrals.php">
                                <i class="fas fa-users me-2"></i>Refer & Earn
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="points.php">
                                <i class="fas fa-coins me-2"></i>My Points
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
                    <h1 class="h2">Dashboard</h1>
                </div>

                <!-- Rating Banner -->
                <?php if (!$has_rated): ?>
                <div class="alert alert-info alert-dismissible fade show mb-4" role="alert">
                    <i class="fas fa-star me-2"></i>
                    <strong>Help us improve!</strong> 
                    <a href="rate_system.php" class="alert-link">Rate the EWMS system</a> and earn 20 points!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card text-white bg-primary mb-3">
                            <div class="card-body">
                                <h5 class="card-title">Total Reports</h5>
                                <h2><?php echo $stats['total_reports'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-warning mb-3">
                            <div class="card-body">
                                <h5 class="card-title">Pending</h5>
                                <h2><?php echo $stats['pending'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-info mb-3">
                            <div class="card-body">
                                <h5 class="card-title">Assigned</h5>
                                <h2><?php echo $stats['assigned'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-success mb-3">
                            <div class="card-body">
                                <h5 class="card-title">Processed</h5>
                                <h2><?php echo $stats['processed'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Reports -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5>Recent Reports</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recent_reports)): ?>
                            <p class="text-muted">No reports yet. <a href="submit_report.php">Report your first e-waste</a></p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Category</th>
                                            <th>Quantity</th>
                                            <th>Status</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_reports as $report): ?>
                                        <tr>
                                            <td><?php echo formatDate($report['created_at'], 'd M Y'); ?></td>
                                            <td><?php echo htmlspecialchars($report['category_name']); ?></td>
                                            <td><?php echo $report['quantity'] . ' ' . $report['quantity_unit']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo getStatusBadgeClass($report['status']); ?>">
                                                    <?php echo ucfirst($report['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <a href="view_report.php?id=<?php echo $report['report_id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary">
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

                <!-- Quick Actions -->
                <div class="row">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-body">
                                <h5 class="card-title">Report New E-Waste</h5>
                                <p class="card-text">Submit a new e-waste report for collection.</p>
                                <a href="submit_report.php" class="btn btn-success">
                                    <i class="fas fa-plus-circle"></i> New Report
                                </a>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-body">
                                <h5 class="card-title">Track Collections</h5>
                                <p class="card-text">Check the status of your pending collections.</p>
                                <a href="track_status.php" class="btn btn-info text-white">
                                    <i class="fas fa-truck"></i> Track Now
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>