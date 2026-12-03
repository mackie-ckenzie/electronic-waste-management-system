<?php
require_once '../includes/functions.php';
requireRole('recycler');

$page_title = 'Recycler Dashboard';
$user = getUserById($_SESSION['user_id']);
$db = getDB();

// Check if user has rated the system
$rated_check = $db->prepare("SELECT system_rating_id FROM system_ratings WHERE user_id = ?");
$rated_check->bind_param("i", $_SESSION['user_id']);
$rated_check->execute();
$has_rated = $rated_check->get_result()->num_rows > 0;

// Get statistics
$stats = [];

// Items ready for processing
$stmt = $db->prepare("
    SELECT COUNT(*) as count 
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    WHERE a.status = 'collected' AND r.status = 'collected'
");
$stmt->execute();
$stats['ready_for_processing'] = $stmt->get_result()->fetch_assoc()['count'];
$stmt->close();

// Total processed
$stmt = $db->prepare("
    SELECT COUNT(*) as count 
    FROM processing_outcomes 
    WHERE recycler_id = ?
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$stats['total_processed'] = $stmt->get_result()->fetch_assoc()['count'];
$stmt->close();

// Processing by method
$stmt = $db->prepare("
    SELECT 
        SUM(CASE WHEN processing_method = 'recycled' THEN 1 ELSE 0 END) as recycled,
        SUM(CASE WHEN processing_method = 'refurbished' THEN 1 ELSE 0 END) as refurbished,
        SUM(CASE WHEN processing_method = 'disposed' THEN 1 ELSE 0 END) as disposed,
        SUM(CASE WHEN processing_method = 'donated' THEN 1 ELSE 0 END) as donated
    FROM processing_outcomes 
    WHERE recycler_id = ?
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$stats['by_method'] = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Total weight processed
$stmt = $db->prepare("
    SELECT SUM(weight_processed) as total_weight 
    FROM processing_outcomes 
    WHERE recycler_id = ?
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$stats['total_weight'] = $stmt->get_result()->fetch_assoc()['total_weight'] ?? 0;
$stmt->close();

// Get items ready for processing
$ready_items = $db->prepare("
    SELECT 
        a.assignment_id,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        r.description,
        r.pickup_address,
        c.category_name,
        c.hazard_level,
        u.full_name as collector_name,
        u.phone as collector_phone,
        reporter.full_name as reporter_name,
        reporter.phone as reporter_phone,
        a.completed_date as collection_date
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON a.agent_id = u.user_id
    JOIN users reporter ON r.user_id = reporter.user_id
    WHERE a.status = 'collected' AND r.status = 'collected'
    ORDER BY a.completed_date ASC
    LIMIT 10
");
$ready_items->execute();
$ready_for_processing = $ready_items->get_result()->fetch_all(MYSQLI_ASSOC);

// Get recent processing history
$recent_processing = $db->prepare("
    SELECT 
        po.*,
        a.assignment_id,
        r.quantity,
        r.quantity_unit,
        c.category_name,
        u.full_name as agent_name,
        reporter.full_name as reporter_name
    FROM processing_outcomes po
    JOIN assignments a ON po.assignment_id = a.assignment_id
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON a.agent_id = u.user_id
    JOIN users reporter ON r.user_id = reporter.user_id
    WHERE po.recycler_id = ?
    ORDER BY po.processed_date DESC
    LIMIT 5
");
$recent_processing->bind_param("i", $_SESSION['user_id']);
$recent_processing->execute();
$processing_history = $recent_processing->get_result()->fetch_all(MYSQLI_ASSOC);

// Get monthly trend
$monthly_trend = $db->prepare("
    SELECT 
        DATE_FORMAT(processed_date, '%Y-%m') as month,
        COUNT(*) as count,
        SUM(weight_processed) as total_weight
    FROM processing_outcomes
    WHERE recycler_id = ? AND processed_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(processed_date, '%Y-%m')
    ORDER BY month DESC
");
$monthly_trend->bind_param("i", $_SESSION['user_id']);
$monthly_trend->execute();
$trend_data = $monthly_trend->get_result()->fetch_all(MYSQLI_ASSOC);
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
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
                            <a class="nav-link" href="pending_processing.php">
                                <i class="fas fa-clock me-2"></i>Pending Processing
                                <?php if ($stats['ready_for_processing'] > 0): ?>
                                    <span class="badge bg-danger float-end"><?php echo $stats['ready_for_processing']; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="record_outcome.php">
                                <i class="fas fa-check-circle me-2"></i>Record Outcome
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="processing_history.php">
                                <i class="fas fa-history me-2"></i>Processing History
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="certificates.php">
                                <i class="fas fa-certificate me-2"></i>Certificates
                            </a>
                        </li>
                        <!-- Recycling Stations Link -->
                        <li class="nav-item">
                            <a class="nav-link" href="../stations.php">
                                <i class="fas fa-building me-2"></i>Recycling Stations
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../users/rate_system.php">
                                <i class="fas fa-star me-2"></i>Rate System
                                <?php if (!$has_rated): ?>
                                    <span class="badge bg-warning float-end">+20</span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../users/referrals.php">
                                <i class="fas fa-users me-2"></i>Refer & Earn
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../users/points.php">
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
                    <h1 class="h2">Recycler Dashboard</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <a href="record_outcome.php" class="btn btn-sm btn-success me-2">
                            <i class="fas fa-plus-circle"></i> Record Processing
                        </a>
                        <a href="certificates.php" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-certificate"></i> View Certificates
                        </a>
                    </div>
                </div>

                <!-- Rating Banner -->
                <?php if (!$has_rated): ?>
                <div class="alert alert-info alert-dismissible fade show mb-4" role="alert">
                    <i class="fas fa-star me-2"></i>
                    <strong>Help us improve!</strong> 
                    <a href="../users/rate_system.php" class="alert-link">Rate the EWMS system</a> and earn 20 points!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card text-white bg-primary">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Ready for Processing</h6>
                                        <h2 class="mb-0"><?php echo $stats['ready_for_processing']; ?></h2>
                                    </div>
                                    <i class="fas fa-clock fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-success">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Total Processed</h6>
                                        <h2 class="mb-0"><?php echo $stats['total_processed']; ?></h2>
                                    </div>
                                    <i class="fas fa-check-circle fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-info">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Total Weight</h6>
                                        <h2 class="mb-0"><?php echo round($stats['total_weight'], 1); ?> kg</h2>
                                    </div>
                                    <i class="fas fa-weight fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-warning">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Recycled Rate</h6>
                                        <?php 
                                        $recycled_rate = $stats['total_processed'] > 0 
                                            ? round(($stats['by_method']['recycled'] / $stats['total_processed']) * 100, 1) 
                                            : 0;
                                        ?>
                                        <h2 class="mb-0"><?php echo $recycled_rate; ?>%</h2>
                                    </div>
                                    <i class="fas fa-recycle fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Processing Method Breakdown -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Processing Method Breakdown</h5>
                            </div>
                            <div class="card-body">
                                <canvas id="methodChart" style="height: 250px;"></canvas>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Monthly Processing Trend</h5>
                            </div>
                            <div class="card-body">
                                <canvas id="trendChart" style="height: 250px;"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Items Ready for Processing -->
                <div class="card mb-4">
                    <div class="card-header bg-warning text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Items Ready for Processing</h5>
                        <a href="pending_processing.php" class="btn btn-sm btn-light">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($ready_for_processing)): ?>
                            <p class="text-muted text-center py-3">No items ready for processing at the moment.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Collected</th>
                                            <th>Category</th>
                                            <th>Quantity</th>
                                            <th>Hazard Level</th>
                                            <th>Collected By</th>
                                            <th>Reporter</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($ready_for_processing as $item): ?>
                                        <tr>
                                            <td><?php echo formatDate($item['collection_date'], 'd M Y'); ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($item['category_name']); ?></strong>
                                                <?php if ($item['description']): ?>
                                                    <br><small><?php echo htmlspecialchars(substr($item['description'], 0, 30)) . '...'; ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo $item['quantity'] . ' ' . $item['quantity_unit']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $item['hazard_level'] == 'high' ? 'danger' : 
                                                        ($item['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($item['hazard_level']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($item['collector_name']); ?>
                                                <br><small><?php echo $item['collector_phone']; ?></small>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars($item['reporter_name']); ?></small>
                                            </td>
                                            <td>
                                                <a href="record_outcome.php?assignment_id=<?php echo $item['assignment_id']; ?>" 
                                                   class="btn btn-sm btn-success">
                                                    <i class="fas fa-check"></i> Process
                                                </a>
                                                <button type="button" class="btn btn-sm btn-outline-info" 
                                                        onclick="viewDetails(<?php echo $item['assignment_id']; ?>)">
                                                    <i class="fas fa-info-circle"></i>
                                                </button>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Recent Processing History -->
                <div class="card">
                    <div class="card-header bg-info text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-history me-2"></i>Recent Processing History</h5>
                        <a href="processing_history.php" class="btn btn-sm btn-light">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($processing_history)): ?>
                            <p class="text-muted text-center py-3">No processing history yet.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date Processed</th>
                                            <th>Category</th>
                                            <th>Method</th>
                                            <th>Weight</th>
                                            <th>Certificate</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($processing_history as $history): ?>
                                        <tr>
                                            <td><?php echo formatDate($history['processed_date']); ?></td>
                                            <td><?php echo htmlspecialchars($history['category_name']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $history['processing_method'] == 'recycled' ? 'success' : 
                                                        ($history['processing_method'] == 'refurbished' ? 'info' : 
                                                        ($history['processing_method'] == 'donated' ? 'primary' : 'warning')); 
                                                ?> p-2">
                                                    <i class="fas fa-<?php 
                                                        echo $history['processing_method'] == 'recycled' ? 'recycle' : 
                                                            ($history['processing_method'] == 'refurbished' ? 'tools' : 
                                                            ($history['processing_method'] == 'donated' ? 'gift' : 'trash')); 
                                                    ?> me-1"></i>
                                                    <?php echo ucfirst($history['processing_method']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($history['weight_processed']): ?>
                                                    <strong><?php echo $history['weight_processed']; ?> kg</strong>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($history['certificate_number']): ?>
                                                    <a href="view_certificate.php?id=<?php echo $history['outcome_id']; ?>" 
                                                       class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-certificate"></i> View
                                                    </a>
                                                <?php else: ?>
                                                    <span class="text-muted">No certificate</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group">
                                                    <a href="view_processing.php?id=<?php echo $history['outcome_id']; ?>" 
                                                       class="btn btn-sm btn-outline-secondary">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <?php if (!$history['certificate_number']): ?>
                                                        <a href="generate_certificate.php?id=<?php echo $history['outcome_id']; ?>" 
                                                           class="btn btn-sm btn-outline-success">
                                                            <i class="fas fa-certificate"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                </div>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Method Breakdown Chart
        new Chart(document.getElementById('methodChart'), {
            type: 'doughnut',
            data: {
                labels: ['Recycled', 'Refurbished', 'Disposed', 'Donated'],
                datasets: [{
                    data: [
                        <?php echo $stats['by_method']['recycled'] ?? 0; ?>,
                        <?php echo $stats['by_method']['refurbished'] ?? 0; ?>,
                        <?php echo $stats['by_method']['disposed'] ?? 0; ?>,
                        <?php echo $stats['by_method']['donated'] ?? 0; ?>
                    ],
                    backgroundColor: ['#28a745', '#17a2b8', '#ffc107', '#007bff']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });

        // Trend Chart
        new Chart(document.getElementById('trendChart'), {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_reverse(array_column($trend_data, 'month'))); ?>,
                datasets: [{
                    label: 'Items Processed',
                    data: <?php echo json_encode(array_reverse(array_column($trend_data, 'count'))); ?>,
                    borderColor: '#28a745',
                    backgroundColor: 'rgba(40, 167, 69, 0.1)',
                    tension: 0.1,
                    fill: true
                }, {
                    label: 'Weight (kg)',
                    data: <?php echo json_encode(array_reverse(array_column($trend_data, 'total_weight'))); ?>,
                    borderColor: '#17a2b8',
                    backgroundColor: 'rgba(23, 162, 184, 0.1)',
                    tension: 0.1,
                    fill: true,
                    yAxisID: 'y1'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        title: {
                            display: true,
                            text: 'Number of Items'
                        }
                    },
                    y1: {
                        beginAtZero: true,
                        position: 'right',
                        title: {
                            display: true,
                            text: 'Weight (kg)'
                        },
                        grid: {
                            drawOnChartArea: false
                        }
                    }
                }
            }
        });

        function viewDetails(assignmentId) {
            window.location.href = 'view_assignment.php?id=' + assignmentId;
        }
    </script>
</body>
</html>