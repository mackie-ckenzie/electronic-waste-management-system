<?php
require_once '../includes/functions.php';
requireRole('household');

$page_title = 'Track Collections';
$user = getUserById($_SESSION['user_id']);
$db = getDB();

// Get filter parameters
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Build query
$where_clauses = ["r.user_id = ?"];
$params = [$_SESSION['user_id']];
$types = "i";

if ($status_filter && $status_filter != 'all') {
    $where_clauses[] = "r.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if ($date_from) {
    $where_clauses[] = "DATE(r.created_at) >= ?";
    $params[] = $date_from;
    $types .= "s";
}

if ($date_to) {
    $where_clauses[] = "DATE(r.created_at) <= ?";
    $params[] = $date_to;
    $types .= "s";
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Get total count
$count_sql = "
    SELECT COUNT(*) as total 
    FROM e_waste_reports r
    $where_sql
";
$count_stmt = $db->prepare($count_sql);
$count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$total_reports = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_reports / $limit);

// Get reports with tracking information
$sql = "
    SELECT 
        r.*,
        c.category_name,
        c.hazard_level,
        a.assignment_id,
        a.status as assignment_status,
        a.assigned_date,
        a.scheduled_date,
        a.scheduled_time,
        a.completed_date,
        a.completion_notes,
        u.full_name as agent_name,
        u.phone as agent_phone,
        po.outcome_id,
        po.processing_method,
        po.weight_processed,
        po.certificate_number,
        po.processed_date,
        recycler.full_name as recycler_name,
        CASE 
            WHEN r.quantity_unit = 'grams' THEN CONCAT(FORMAT(r.quantity, 1), ' g')
            WHEN r.quantity_unit = 'kg' THEN CONCAT(FORMAT(r.quantity, 2), ' kg')
            WHEN r.quantity_unit = 'tonnes' THEN CONCAT(FORMAT(r.quantity, 3), ' t')
            WHEN r.quantity_unit = 'pieces' THEN CONCAT(FLOOR(r.quantity), ' ', IF(FLOOR(r.quantity) = 1, 'piece', 'pieces'))
            ELSE CONCAT(r.quantity, ' ', r.quantity_unit)
        END as formatted_quantity
    FROM e_waste_reports r
    JOIN categories c ON r.category_id = c.category_id
    LEFT JOIN assignments a ON r.report_id = a.report_id
    LEFT JOIN users u ON a.agent_id = u.user_id
    LEFT JOIN processing_outcomes po ON a.assignment_id = po.assignment_id
    LEFT JOIN users recycler ON po.recycler_id = recycler.user_id
    $where_sql
    ORDER BY 
        CASE r.status
            WHEN 'pending' THEN 1
            WHEN 'assigned' THEN 2
            WHEN 'collected' THEN 3
            WHEN 'processed' THEN 4
            WHEN 'cancelled' THEN 5
        END,
        r.created_at DESC
    LIMIT ? OFFSET ?
";

$stmt = $db->prepare($sql);
$params[] = $limit;
$params[] = $offset;
$stmt->bind_param($types . "ii", ...$params);
$stmt->execute();
$reports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get status counts for the current user
$counts = [];
$counts_sql = "
    SELECT 
        status,
        COUNT(*) as count
    FROM e_waste_reports
    WHERE user_id = ?
    GROUP BY status
";
$counts_stmt = $db->prepare($counts_sql);
$counts_stmt->bind_param("i", $_SESSION['user_id']);
$counts_stmt->execute();
$counts_result = $counts_stmt->get_result();
while ($row = $counts_result->fetch_assoc()) {
    $counts[$row['status']] = $row['count'];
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
                            <a class="nav-link" href="dashboard.php">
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
                            <a class="nav-link active" href="track_status.php">
                                <i class="fas fa-truck me-2"></i>Track Collections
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
                    <h1 class="h2">Track Collections</h1>
                </div>

                <!-- Status Summary Cards -->
                <div class="row mb-4">
                    <div class="col-md-2">
                        <div class="card text-white bg-secondary">
                            <div class="card-body text-center py-2">
                                <h6>Total</h6>
                                <h4><?php echo array_sum($counts); ?></h4>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-warning">
                            <div class="card-body text-center py-2">
                                <h6>Pending</h6>
                                <h4><?php echo $counts['pending'] ?? 0; ?></h4>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-info">
                            <div class="card-body text-center py-2">
                                <h6>Assigned</h6>
                                <h4><?php echo $counts['assigned'] ?? 0; ?></h4>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-primary">
                            <div class="card-body text-center py-2">
                                <h6>Collected</h6>
                                <h4><?php echo $counts['collected'] ?? 0; ?></h4>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-success">
                            <div class="card-body text-center py-2">
                                <h6>Processed</h6>
                                <h4><?php echo $counts['processed'] ?? 0; ?></h4>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-danger">
                            <div class="card-body text-center py-2">
                                <h6>Cancelled</h6>
                                <h4><?php echo $counts['cancelled'] ?? 0; ?></h4>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="card mb-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filter Reports</h5>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="all">All Statuses</option>
                                    <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="assigned" <?php echo $status_filter == 'assigned' ? 'selected' : ''; ?>>Assigned</option>
                                    <option value="collected" <?php echo $status_filter == 'collected' ? 'selected' : ''; ?>>Collected</option>
                                    <option value="processed" <?php echo $status_filter == 'processed' ? 'selected' : ''; ?>>Processed</option>
                                    <option value="cancelled" <?php echo $status_filter == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                </select>
                            </div>
                            
                            <div class="col-md-3">
                                <label for="date_from" class="form-label">Date From</label>
                                <input type="date" class="form-control" id="date_from" name="date_from" 
                                       value="<?php echo $date_from; ?>">
                            </div>
                            
                            <div class="col-md-3">
                                <label for="date_to" class="form-label">Date To</label>
                                <input type="date" class="form-control" id="date_to" name="date_to" 
                                       value="<?php echo $date_to; ?>">
                            </div>
                            
                            <div class="col-md-3 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search"></i> Apply Filters
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Tracking List -->
                <?php if (empty($reports)): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        No reports found. <a href="submit_report.php">Submit your first e-waste report</a>
                    </div>
                <?php else: ?>
                    <?php foreach ($reports as $report): ?>
                        <div class="card mb-4">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <div>
                                    <strong>Report #<?php echo $report['report_id']; ?></strong> - 
                                    <?php echo htmlspecialchars($report['category_name']); ?> - 
                                    <?php echo $report['formatted_quantity']; ?>
                                </div>
                                <span class="badge bg-<?php echo getStatusBadgeClass($report['status']); ?> p-2">
                                    <i class="fas fa-<?php 
                                        echo $report['status'] == 'pending' ? 'clock' : 
                                            ($report['status'] == 'assigned' ? 'user-check' : 
                                            ($report['status'] == 'collected' ? 'truck' : 
                                            ($report['status'] == 'processed' ? 'check-circle' : 'times-circle'))); 
                                    ?> me-1"></i>
                                    <?php echo ucfirst($report['status']); ?>
                                </span>
                            </div>
                            <div class="card-body">
                                <!-- Timeline -->
                                <div class="row mb-4">
                                    <div class="col-12">
                                        <div class="position-relative">
                                            <div class="progress" style="height: 3px;">
                                                <?php
                                                $progress = 0;
                                                switch($report['status']) {
                                                    case 'processed': $progress = 100; break;
                                                    case 'collected': $progress = 75; break;
                                                    case 'assigned': $progress = 50; break;
                                                    case 'pending': $progress = 25; break;
                                                    default: $progress = 0;
                                                }
                                                ?>
                                                <div class="progress-bar bg-success" style="width: <?php echo $progress; ?>%"></div>
                                            </div>
                                            <div class="d-flex justify-content-between mt-2">
                                                <div class="text-center <?php echo $report['status'] != 'cancelled' ? 'text-success' : 'text-muted'; ?>" style="width: 20%;">
                                                    <i class="fas fa-file-alt fa-2x"></i>
                                                    <br><small>Reported</small>
                                                    <br><small class="text-muted"><?php echo formatDate($report['created_at'], 'd M'); ?></small>
                                                </div>
                                                <div class="text-center <?php echo in_array($report['status'], ['assigned', 'collected', 'processed']) ? 'text-success' : 'text-muted'; ?>" style="width: 20%;">
                                                    <i class="fas fa-user-check fa-2x"></i>
                                                    <br><small>Assigned</small>
                                                    <?php if ($report['assigned_date']): ?>
                                                        <br><small class="text-muted"><?php echo formatDate($report['assigned_date'], 'd M'); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-center <?php echo in_array($report['status'], ['collected', 'processed']) ? 'text-success' : 'text-muted'; ?>" style="width: 20%;">
                                                    <i class="fas fa-truck fa-2x"></i>
                                                    <br><small>Collected</small>
                                                    <?php if ($report['completed_date']): ?>
                                                        <br><small class="text-muted"><?php echo formatDate($report['completed_date'], 'd M'); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-center <?php echo $report['status'] == 'processed' ? 'text-success' : 'text-muted'; ?>" style="width: 20%;">
                                                    <i class="fas fa-recycle fa-2x"></i>
                                                    <br><small>Processed</small>
                                                    <?php if ($report['processed_date']): ?>
                                                        <br><small class="text-muted"><?php echo formatDate($report['processed_date'], 'd M'); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Details -->
                                <div class="row">
                                    <div class="col-md-4">
                                        <h6>Report Details</h6>
                                        <table class="table table-sm">
                                            <tr>
                                                <th>Category:</th>
                                                <td><?php echo htmlspecialchars($report['category_name']); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Hazard Level:</th>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        echo $report['hazard_level'] == 'high' ? 'danger' : 
                                                            ($report['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                    ?>">
                                                        <?php echo ucfirst($report['hazard_level']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th>Quantity:</th>
                                                <td><?php echo $report['formatted_quantity']; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Pickup Address:</th>
                                                <td><small><?php echo nl2br(htmlspecialchars($report['pickup_address'])); ?></small></td>
                                            </tr>
                                        </table>
                                    </div>

                                    <div class="col-md-4">
                                        <h6>Collection Information</h6>
                                        <table class="table table-sm">
                                            <?php if ($report['agent_name']): ?>
                                                <tr>
                                                    <th>Agent:</th>
                                                    <td><?php echo htmlspecialchars($report['agent_name']); ?></td>
                                                </tr>
                                                <tr>
                                                    <th>Contact:</th>
                                                    <td><a href="tel:<?php echo $report['agent_phone']; ?>"><?php echo $report['agent_phone']; ?></a></td>
                                                </tr>
                                            <?php endif; ?>
                                            <?php if ($report['scheduled_date']): ?>
                                                <tr>
                                                    <th>Scheduled:</th>
                                                    <td><?php echo formatDate($report['scheduled_date'], 'd M Y'); ?>
                                                    <?php if ($report['scheduled_time']): ?> at <?php echo $report['scheduled_time']; ?><?php endif; ?></td>
                                                </tr>
                                            <?php endif; ?>
                                            <?php if ($report['completion_notes']): ?>
                                                <tr>
                                                    <th>Notes:</th>
                                                    <td><small><?php echo nl2br(htmlspecialchars($report['completion_notes'])); ?></small></td>
                                                </tr>
                                            <?php endif; ?>
                                        </table>
                                    </div>

                                    <div class="col-md-4">
                                        <h6>Processing Information</h6>
                                        <table class="table table-sm">
                                            <?php if ($report['recycler_name']): ?>
                                                <tr>
                                                    <th>Recycler:</th>
                                                    <td><?php echo htmlspecialchars($report['recycler_name']); ?></td>
                                                </tr>
                                            <?php endif; ?>
                                            <?php if ($report['processing_method']): ?>
                                                <tr>
                                                    <th>Method:</th>
                                                    <td>
                                                        <span class="badge bg-<?php 
                                                            echo $report['processing_method'] == 'recycled' ? 'success' : 
                                                                ($report['processing_method'] == 'refurbished' ? 'info' : 
                                                                ($report['processing_method'] == 'donated' ? 'primary' : 'warning')); 
                                                        ?>">
                                                            <?php echo ucfirst($report['processing_method']); ?>
                                                        </span>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                            <?php if ($report['weight_processed']): ?>
                                                <tr>
                                                    <th>Weight:</th>
                                                    <td><?php echo $report['weight_processed']; ?> kg</td>
                                                </tr>
                                            <?php endif; ?>
                                            <?php if ($report['certificate_number']): ?>
                                                <tr>
                                                    <th>Certificate:</th>
                                                    <td>
                                                        <a href="../recyclers/view_certificate.php?id=<?php echo $report['outcome_id']; ?>" class="btn btn-sm btn-outline-success">
                                                            <i class="fas fa-certificate"></i> View
                                                        </a>
                                                    </td>
                                                </tr>
                                            <?php endif; ?>
                                        </table>
                                    </div>
                                </div>

                                <!-- Action Buttons with Rating -->
                                <div class="mt-3 d-flex flex-wrap gap-2">
                                    <?php if ($report['status'] == 'pending'): ?>
                                        <a href="edit_report.php?id=<?php echo $report['report_id']; ?>" class="btn btn-sm btn-warning">
                                            <i class="fas fa-edit"></i> Edit Report
                                        </a>
                                        <a href="cancel_report.php?id=<?php echo $report['report_id']; ?>" class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Are you sure you want to cancel this report?')">
                                            <i class="fas fa-times"></i> Cancel Report
                                        </a>
                                    <?php endif; ?>
                                    
                                    <?php if ($report['agent_phone']): ?>
                                        <a href="tel:<?php echo $report['agent_phone']; ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-phone"></i> Call Agent
                                        </a>
                                    <?php endif; ?>
                                    
                                    <!-- Rating Button for Completed Collections -->
                                    <?php if ($report['status'] == 'collected' || $report['status'] == 'processed'): ?>
                                        <?php
                                        // Check if already rated
                                        $rated_stmt = $db->prepare("SELECT rating_id FROM agent_ratings WHERE assignment_id = ?");
                                        $rated_stmt->bind_param("i", $report['assignment_id']);
                                        $rated_stmt->execute();
                                        $already_rated = $rated_stmt->get_result()->num_rows > 0;
                                        ?>
                                        
                                        <?php if (!$already_rated && $report['assignment_id']): ?>
                                            <a href="rate_service.php?assignment_id=<?php echo $report['assignment_id']; ?>" 
                                               class="btn btn-sm btn-warning">
                                                <i class="fas fa-star"></i> Rate Agent (Earn 10 pts)
                                            </a>
                                        <?php elseif ($already_rated): ?>
                                            <span class="badge bg-success p-2">
                                                <i class="fas fa-check-circle"></i> Agent Rated
                                            </span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    
                                    <a href="view_report.php?id=<?php echo $report['report_id']; ?>" class="btn btn-sm btn-outline-secondary">
                                        <i class="fas fa-eye"></i> View Full Details
                                    </a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <nav aria-label="Page navigation" class="mt-4">
                        <ul class="pagination justify-content-center">
                            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page - 1; ?>&status=<?php echo urlencode($status_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">Previous</a>
                            </li>
                            
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&status=<?php echo urlencode($status_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>
                            
                            <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?>&status=<?php echo urlencode($status_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>