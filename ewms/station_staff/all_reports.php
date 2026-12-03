<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'All Reports';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);

// Check if user has permission to view all reports
if (!can('can_view_all_reports', $position)) {
    header('Location: dashboard.php');
    exit();
}

$db = getDB();
$station_id = $user['station_id'];

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Filter parameters
$status = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$date_from = isset($_GET['date_from']) ? sanitize($_GET['date_from']) : '';
$date_to = isset($_GET['date_to']) ? sanitize($_GET['date_to']) : '';

// Build query - ONLY show reports for this station
$where = ["r.station_id = ?"];
$params = [$station_id];
$types = "i";

if (!empty($status) && $status != 'all') {
    $where[] = "r.status = ?";
    $params[] = $status;
    $types .= "s";
}

if (!empty($date_from)) {
    $where[] = "r.created_at >= ?";
    $params[] = $date_from . " 00:00:00";
    $types .= "s";
}

if (!empty($date_to)) {
    $where[] = "r.created_at <= ?";
    $params[] = $date_to . " 23:59:59";
    $types .= "s";
}

$where_clause = "WHERE " . implode(" AND ", $where);

// Get total count
$count_sql = "
    SELECT COUNT(*) as total
    FROM e_waste_reports r
    $where_clause
";
$count_stmt = $db->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_reports = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_reports / $limit);

// Get reports
$sql = "
    SELECT 
        r.report_id,
        r.quantity,
        r.quantity_unit,
        r.status,
        r.created_at,
        r.preferred_date,
        r.preferred_time,
        r.description,
        r.pickup_address,
        u.full_name as reporter_name,
        u.phone as reporter_phone,
        c.category_name
    FROM e_waste_reports r
    JOIN users u ON r.user_id = u.user_id
    JOIN categories c ON r.category_id = c.category_id
    $where_clause
    ORDER BY r.created_at DESC
    LIMIT ? OFFSET ?
";

$all_params = $params;
$all_types = $types;
$all_params[] = $limit;
$all_params[] = $offset;
$all_types .= "ii";

$stmt = $db->prepare($sql);
if (!empty($all_params)) {
    $stmt->bind_param($all_types, ...$all_params);
}
$stmt->execute();
$reports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get status counts for THIS station only
$status_counts = [];
$counts_query = "
    SELECT r.status, COUNT(*) as count 
    FROM e_waste_reports r 
    WHERE r.station_id = ? 
    GROUP BY r.status
";
$counts_stmt = $db->prepare($counts_query);
$counts_stmt->bind_param("i", $station_id);
$counts_stmt->execute();
$counts_result = $counts_stmt->get_result();
while ($row = $counts_result->fetch_assoc()) {
    $status_counts[$row['status']] = $row['count'];
}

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
        .filter-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .status-badge {
            font-size: 0.85rem;
            padding: 5px 10px;
        }
        .count-badge {
            background: #1b8368;
            color: white;
            border-radius: 20px;
            padding: 2px 10px;
            font-size: 0.8rem;
            margin-left: 5px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <?php include 'sidebar.php'; ?>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">All Reports</h1>
                    <div>
                        <span class="badge bg-info p-2">Total: <?php echo $total_reports; ?></span>
                    </div>
                </div>

                <!-- Status Summary -->
                <div class="row mb-4">
                    <div class="col-md-2">
                        <div class="card text-white bg-primary">
                            <div class="card-body py-2">
                                <small>Pending</small>
                                <h5><?php echo $status_counts['pending'] ?? 0; ?></h5>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-info">
                            <div class="card-body py-2">
                                <small>Assigned</small>
                                <h5><?php echo $status_counts['assigned'] ?? 0; ?></h5>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-warning">
                            <div class="card-body py-2">
                                <small>Collected</small>
                                <h5><?php echo $status_counts['collected'] ?? 0; ?></h5>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-success">
                            <div class="card-body py-2">
                                <small>Processed</small>
                                <h5><?php echo $status_counts['processed'] ?? 0; ?></h5>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-secondary">
                            <div class="card-body py-2">
                                <small>Cancelled</small>
                                <h5><?php echo $status_counts['cancelled'] ?? 0; ?></h5>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="filter-card">
                    <form method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <option value="">All Status</option>
                                <option value="pending" <?php echo $status == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                <option value="assigned" <?php echo $status == 'assigned' ? 'selected' : ''; ?>>Assigned</option>
                                <option value="collected" <?php echo $status == 'collected' ? 'selected' : ''; ?>>Collected</option>
                                <option value="processed" <?php echo $status == 'processed' ? 'selected' : ''; ?>>Processed</option>
                                <option value="cancelled" <?php echo $status == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">From Date</label>
                            <input type="date" name="date_from" class="form-control" value="<?php echo $date_from; ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">To Date</label>
                            <input type="date" name="date_to" class="form-control" value="<?php echo $date_to; ?>">
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary-ewms me-2">Apply Filters</button>
                            <a href="all_reports.php" class="btn btn-outline-secondary">Clear</a>
                        </div>
                    </form>
                </div>

                <!-- Reports Table -->
                <div class="card">
                    <div class="card-body">
                        <?php if (empty($reports)): ?>
                            <p class="text-muted text-center py-4">No reports found for your station.</p>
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
                                            <th>Pickup Address</th>
                                            <th>Preferred Date</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </thead>
                                    <tbody>
                                        <?php foreach ($reports as $report): ?>
                                         <tr>
                                            <td>#<?php echo $report['report_id']; ?></td>
                                            <td><?php echo formatDate($report['created_at'], 'd M Y'); ?></td>
                                            <td>
                                                <?php echo htmlspecialchars($report['reporter_name']); ?>
                                                <br><small><?php echo htmlspecialchars($report['reporter_phone']); ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars($report['category_name']); ?></td>
                                            <td><?php echo $report['quantity'] . ' ' . $report['quantity_unit']; ?></td>
                                            <td><small><?php echo htmlspecialchars(substr($report['pickup_address'], 0, 50)) . '...'; ?></small></td>
                                            <td><?php echo $report['preferred_date'] ? date('d M Y', strtotime($report['preferred_date'])) : '-'; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo getStatusBadgeClass($report['status']); ?> status-badge">
                                                    <?php echo ucfirst($report['status']); ?>
                                                </span>
                                            </td>
                                            <td>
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

                            <!-- Pagination -->
                            <?php if ($total_pages > 1): ?>
                            <nav class="mt-4">
                                <ul class="pagination justify-content-center">
                                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&status=<?php echo urlencode($status); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">Previous</a>
                                    </li>
                                    
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $i; ?>&status=<?php echo urlencode($status); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&status=<?php echo urlencode($status); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">Next</a>
                                    </li>
                                </ul>
                            </nav>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>