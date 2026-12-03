<?php
require_once '../includes/functions.php';
requireRole('admin');

$page_title = 'Manage Reports';
$db = getDB();

// Handle status filter
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Build query
$where_clauses = [];
$params = [];
$types = "";

if ($status_filter && $status_filter != 'all') {
    $where_clauses[] = "r.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if ($search) {
    $where_clauses[] = "(u.full_name LIKE ? OR u.username LIKE ? OR r.pickup_address LIKE ? OR r.description LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
    $types .= "ssss";
}

$where_sql = !empty($where_clauses) ? "WHERE " . implode(" AND ", $where_clauses) : "";

// Get total count
$count_sql = "SELECT COUNT(*) as total FROM e_waste_reports r JOIN users u ON r.user_id = u.user_id $where_sql";
$count_stmt = $db->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_reports = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_reports / $limit);

// Get reports
$sql = "
    SELECT r.*, u.username, u.full_name, u.email, u.phone,
           c.category_name, c.hazard_level,
           a.assignment_id, a.status as assignment_status, a.scheduled_date,
           ag.full_name as agent_name
    FROM e_waste_reports r
    JOIN users u ON r.user_id = u.user_id
    JOIN categories c ON r.category_id = c.category_id
    LEFT JOIN assignments a ON r.report_id = a.report_id
    LEFT JOIN users ag ON a.agent_id = ag.user_id
    $where_sql
    ORDER BY 
        CASE r.status
            WHEN 'pending' THEN 1
            WHEN 'assigned' THEN 2
            WHEN 'collected' THEN 3
            WHEN 'processed' THEN 4
            ELSE 5
        END,
        r.created_at DESC
    LIMIT ? OFFSET ?
";

$stmt = $db->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types . "ii", ...array_merge($params, [$limit, $offset]));
} else {
    $stmt->bind_param("ii", $limit, $offset);
}
$stmt->execute();
$reports = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Get statistics for cards
$stats = [];
$result = $db->query("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END) as assigned,
        SUM(CASE WHEN status = 'collected' THEN 1 ELSE 0 END) as collected,
        SUM(CASE WHEN status = 'processed' THEN 1 ELSE 0 END) as processed
    FROM e_waste_reports
");
$stats = $result->fetch_assoc();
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
                    <h1 class="h2">Manage E-Waste Reports</h1>
                </div>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-2">
                        <div class="card text-white bg-primary mb-3">
                            <div class="card-body">
                                <h6 class="card-title">Total</h6>
                                <h3><?php echo $stats['total']; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-warning mb-3">
                            <div class="card-body">
                                <h6 class="card-title">Pending</h6>
                                <h3><?php echo $stats['pending']; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-info mb-3">
                            <div class="card-body">
                                <h6 class="card-title">Assigned</h6>
                                <h3><?php echo $stats['assigned']; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-primary mb-3">
                            <div class="card-body">
                                <h6 class="card-title">Collected</h6>
                                <h3><?php echo $stats['collected']; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="card text-white bg-success mb-3">
                            <div class="card-body">
                                <h6 class="card-title">Processed</h6>
                                <h3><?php echo $stats['processed']; ?></h3>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="card mb-4">
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <label for="status" class="form-label">Filter by Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="all">All Reports</option>
                                    <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="assigned" <?php echo $status_filter == 'assigned' ? 'selected' : ''; ?>>Assigned</option>
                                    <option value="collected" <?php echo $status_filter == 'collected' ? 'selected' : ''; ?>>Collected</option>
                                    <option value="processed" <?php echo $status_filter == 'processed' ? 'selected' : ''; ?>>Processed</option>
                                    <option value="cancelled" <?php echo $status_filter == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="search" class="form-label">Search</label>
                                <input type="text" class="form-control" id="search" name="search" 
                                       value="<?php echo htmlspecialchars($search); ?>" 
                                       placeholder="Search by reporter name, address, description...">
                            </div>
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-filter"></i> Apply Filters
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Reports Table -->
                <div class="card">
                    <div class="card-body">
                        <?php if (empty($reports)): ?>
                            <p class="text-muted text-center">No reports found.</p>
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
                                            <th>Status</th>
                                            <th>Assignment</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($reports as $report): ?>
                                        <tr>
                                            <td>#<?php echo $report['report_id']; ?></td>
                                            <td>
                                                <?php echo formatDate($report['created_at'], 'd M Y'); ?>
                                                <br><small><?php echo formatDate($report['created_at'], 'h:i A'); ?></small>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($report['full_name']); ?></strong>
                                                <br><small><?php echo htmlspecialchars($report['email']); ?></small>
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
                                                <span class="badge bg-<?php echo getStatusBadgeClass($report['status']); ?>">
                                                    <?php echo ucfirst($report['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($report['assignment_id']): ?>
                                                    <span class="badge bg-<?php echo getStatusBadgeClass($report['assignment_status']); ?>">
                                                        <?php echo ucfirst($report['assignment_status']); ?>
                                                    </span>
                                                    <?php if ($report['agent_name']): ?>
                                                        <br><small>Agent: <?php echo htmlspecialchars($report['agent_name']); ?></small>
                                                    <?php endif; ?>
                                                <?php else: ?>
                                                    <span class="badge bg-secondary">Not Assigned</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <a href="view_report.php?id=<?php echo $report['report_id']; ?>" 
                                                       class="btn btn-sm btn-outline-primary" title="View Details">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    
                                                    <?php if ($report['status'] == 'pending'): ?>
                                                        <a href="assign_collection.php?report_id=<?php echo $report['report_id']; ?>" 
                                                           class="btn btn-sm btn-outline-success" title="Assign to Agent">
                                                            <i class="fas fa-user-plus"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($report['assignment_id'] && $report['assignment_status'] == 'pending'): ?>
                                                        <a href="remind_agent.php?assignment_id=<?php echo $report['assignment_id']; ?>" 
                                                           class="btn btn-sm btn-outline-warning" title="Send Reminder">
                                                            <i class="fas fa-bell"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                    
                                                    <button type="button" class="btn btn-sm btn-outline-info" 
                                                            onclick="printReport(<?php echo $report['report_id']; ?>)"
                                                            title="Print Report">
                                                        <i class="fas fa-print"></i>
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Pagination -->
                            <?php if ($total_pages > 1): ?>
                            <nav aria-label="Page navigation" class="mt-4">
                                <ul class="pagination justify-content-center">
                                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>">Previous</a>
                                    </li>
                                    
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $i; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&status=<?php echo $status_filter; ?>&search=<?php echo urlencode($search); ?>">Next</a>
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
    <script>
        function printReport(reportId) {
            // Open report in new window for printing
            window.open('print_report.php?id=' + reportId, '_blank');
        }
    </script>
</body>
</html>