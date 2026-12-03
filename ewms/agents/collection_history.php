<?php
require_once '../includes/functions.php';
requireRole('agent');

$page_title = 'Collection History';
$user = getUserById($_SESSION['user_id']);
$db = getDB();

// Get filter parameters
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$hazard_filter = isset($_GET['hazard']) ? sanitize($_GET['hazard']) : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'date_desc';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Build query
$where_clauses = ["a.agent_id = ?"];
$params = [$_SESSION['user_id']];
$types = "i";

if (!empty($search)) {
    $where_clauses[] = "(c.category_name LIKE ? OR u.full_name LIKE ? OR u.phone LIKE ? OR r.pickup_address LIKE ? OR a.completion_notes LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term, $search_term]);
    $types .= "sssss";
}

if (!empty($status_filter)) {
    $where_clauses[] = "a.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if (!empty($hazard_filter)) {
    $where_clauses[] = "c.hazard_level = ?";
    $params[] = $hazard_filter;
    $types .= "s";
}

if (!empty($date_from)) {
    $where_clauses[] = "DATE(a.completed_date) >= ?";
    $params[] = $date_from;
    $types .= "s";
}

if (!empty($date_to)) {
    $where_clauses[] = "DATE(a.completed_date) <= ?";
    $params[] = $date_to;
    $types .= "s";
}

// Only show completed and failed assignments in history
$where_clauses[] = "a.status IN ('completed', 'failed')";

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Determine sort order
switch ($sort_by) {
    case 'date_asc':
        $order_by = "a.completed_date ASC";
        break;
    case 'category':
        $order_by = "c.category_name ASC";
        break;
    case 'reporter':
        $order_by = "u.full_name ASC";
        break;
    case 'date_desc':
    default:
        $order_by = "a.completed_date DESC";
}

// Get total count
$count_sql = "
    SELECT COUNT(*) as total
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    $where_sql
";
$count_stmt = $db->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);

// Get history records
$sql = "
    SELECT 
        a.*,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        r.description,
        r.pickup_address,
        c.category_name,
        c.hazard_level,
        u.full_name as reporter_name,
        u.phone as reporter_phone,
        u.email as reporter_email,
        u.address as reporter_address,
        DATE(a.completed_date) as completed_date_only,
        TIME(a.completed_date) as completed_time,
        DATEDIFF(a.completed_date, a.assigned_date) as days_to_complete,
        TIMESTAMPDIFF(HOUR, a.assigned_date, a.completed_date) as hours_to_complete,
        po.outcome_id,
        po.processing_method,
        po.certificate_number
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    LEFT JOIN processing_outcomes po ON a.assignment_id = po.assignment_id
    $where_sql
    ORDER BY $order_by
    LIMIT ? OFFSET ?
";

$stmt = $db->prepare($sql);
$history_params = $params;
$history_types = $types;
$history_params[] = $limit;
$history_params[] = $offset;
$history_types .= "ii";

if (!empty($history_params)) {
    $stmt->bind_param($history_types, ...$history_params);
}
$stmt->execute();
$history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get summary statistics
$summary = [];

// Total collections
$summary['total_collections'] = $total_records;

// Success rate
$success_sql = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as successful
    FROM assignments a
    $where_sql
";
$success_stmt = $db->prepare($success_sql);
if (!empty($params)) {
    $success_stmt->bind_param($types, ...$params);
}
$success_stmt->execute();
$success_data = $success_stmt->get_result()->fetch_assoc();
$summary['success_rate'] = $success_data['total'] > 0 
    ? round(($success_data['successful'] / $success_data['total']) * 100, 1) 
    : 0;

// Average completion time
$avg_time_sql = "
    SELECT AVG(TIMESTAMPDIFF(HOUR, a.assigned_date, a.completed_date)) as avg_time
    FROM assignments a
    WHERE a.agent_id = ? AND a.status = 'completed' AND a.completed_date IS NOT NULL
";
$avg_time_stmt = $db->prepare($avg_time_sql);
$avg_time_stmt->bind_param("i", $_SESSION['user_id']);
$avg_time_stmt->execute();
$summary['avg_completion_time'] = $avg_time_stmt->get_result()->fetch_assoc()['avg_time'];

// Category breakdown
$category_sql = "
    SELECT 
        c.category_name,
        COUNT(*) as count,
        SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as completed
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    WHERE a.agent_id = ? AND a.status IN ('completed', 'failed')
    GROUP BY c.category_id
    ORDER BY count DESC
    LIMIT 5
";
$category_stmt = $db->prepare($category_sql);
$category_stmt->bind_param("i", $_SESSION['user_id']);
$category_stmt->execute();
$summary['category_breakdown'] = $category_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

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
                        <small>Welcome, <?php echo htmlspecialchars($user['full_name']); ?></small>
                    </div>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="my_assignments.php">
                                <i class="fas fa-tasks me-2"></i>My Assignments
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="collection_history.php">
                                <i class="fas fa-history me-2"></i>Collection History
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
                    <h1 class="h2">Collection History</h1>
                    <div class="btn-group">
                        <a href="export_history.php?<?php echo $_SERVER['QUERY_STRING']; ?>" class="btn btn-outline-success">
                            <i class="fas fa-file-csv"></i> Export CSV
                        </a>
                        <button class="btn btn-outline-primary" onclick="window.print()">
                            <i class="fas fa-print"></i> Print
                        </button>
                    </div>
                </div>

                <!-- Summary Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6 class="card-title text-muted">Total Collections</h6>
                                <h3><?php echo $summary['total_collections']; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6 class="card-title text-muted">Success Rate</h6>
                                <h3><?php echo $summary['success_rate']; ?>%</h3>
                                <div class="progress mt-2">
                                    <div class="progress-bar bg-success" style="width: <?php echo $summary['success_rate']; ?>%"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6 class="card-title text-muted">Avg Completion Time</h6>
                                <h3><?php echo $summary['avg_completion_time'] ? round($summary['avg_completion_time'], 1) . ' hrs' : 'N/A'; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6 class="card-title text-muted">Most Collected</h6>
                                <h5><?php echo $summary['category_breakdown'][0]['category_name'] ?? 'N/A'; ?></h5>
                                <small><?php echo $summary['category_breakdown'][0]['count'] ?? 0; ?> items</small>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="card mb-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filter History</h5>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="row g-3" id="filterForm">
                            <div class="col-md-3">
                                <label for="search" class="form-label">Search</label>
                                <input type="text" class="form-control" id="search" name="search" 
                                       value="<?php echo htmlspecialchars($search); ?>" 
                                       placeholder="Category, reporter, address...">
                            </div>
                            
                            <div class="col-md-2">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="">All</option>
                                    <option value="completed" <?php echo $status_filter == 'completed' ? 'selected' : ''; ?>>Completed</option>
                                    <option value="failed" <?php echo $status_filter == 'failed' ? 'selected' : ''; ?>>Failed</option>
                                </select>
                            </div>
                            
                            <div class="col-md-2">
                                <label for="hazard" class="form-label">Hazard Level</label>
                                <select class="form-select" id="hazard" name="hazard">
                                    <option value="">All Levels</option>
                                    <option value="low" <?php echo $hazard_filter == 'low' ? 'selected' : ''; ?>>Low</option>
                                    <option value="medium" <?php echo $hazard_filter == 'medium' ? 'selected' : ''; ?>>Medium</option>
                                    <option value="high" <?php echo $hazard_filter == 'high' ? 'selected' : ''; ?>>High</option>
                                </select>
                            </div>
                            
                            <div class="col-md-2">
                                <label for="date_from" class="form-label">Date From</label>
                                <input type="date" class="form-control" id="date_from" name="date_from" 
                                       value="<?php echo $date_from; ?>">
                            </div>
                            
                            <div class="col-md-2">
                                <label for="date_to" class="form-label">Date To</label>
                                <input type="date" class="form-control" id="date_to" name="date_to" 
                                       value="<?php echo $date_to; ?>">
                            </div>
                            
                            <div class="col-md-1">
                                <label for="sort_by" class="form-label">Sort By</label>
                                <select class="form-select" id="sort_by" name="sort_by">
                                    <option value="date_desc" <?php echo $sort_by == 'date_desc' ? 'selected' : ''; ?>>Newest</option>
                                    <option value="date_asc" <?php echo $sort_by == 'date_asc' ? 'selected' : ''; ?>>Oldest</option>
                                    <option value="category" <?php echo $sort_by == 'category' ? 'selected' : ''; ?>>Category</option>
                                    <option value="reporter" <?php echo $sort_by == 'reporter' ? 'selected' : ''; ?>>Reporter</option>
                                </select>
                            </div>
                            
                            <div class="col-12 mt-3">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search"></i> Apply Filters
                                </button>
                                <a href="collection_history.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-times"></i> Clear Filters
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- History Table -->
                <div class="card">
                    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>Collection Records</h5>
                        <span class="badge bg-light text-dark">Showing <?php echo count($history); ?> of <?php echo $total_records; ?></span>
                    </div>
                    <div class="card-body">
                        <?php if (empty($history)): ?>
                            <p class="text-muted text-center py-4">No collection history found.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date Completed</th>
                                            <th>Category</th>
                                            <th>Hazard</th>
                                            <th>Reporter</th>
                                            <th>Address</th>
                                            <th>Quantity</th>
                                            <th>Status</th>
                                            <th>Time Taken</th>
                                            <th>Processing</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($history as $record): ?>
                                        <tr>
                                            <td>
                                                <?php echo formatDate($record['completed_date'], 'd M Y'); ?>
                                                <br><small class="text-muted"><?php echo $record['completed_time']; ?></small>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($record['category_name']); ?></strong>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $record['hazard_level'] == 'high' ? 'danger' : 
                                                        ($record['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($record['hazard_level']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($record['reporter_name']); ?>
                                                <br><small><?php echo $record['reporter_phone']; ?></small>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars(substr($record['pickup_address'], 0, 25)); ?>...</small>
                                            </td>
                                            <td><?php echo $record['quantity'] . ' ' . $record['quantity_unit']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo getStatusBadgeClass($record['status']); ?>">
                                                    <?php echo ucfirst($record['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($record['status'] == 'completed'): ?>
                                                    <?php echo round($record['hours_to_complete'], 1); ?> hrs
                                                    <br><small><?php echo $record['days_to_complete']; ?> days</small>
                                                <?php else: ?>
                                                    -
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($record['outcome_id']): ?>
                                                    <span class="badge bg-success">Processed</span>
                                                    <br><small><?php echo ucfirst($record['processing_method']); ?></small>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Pending</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <a href="view_assignment.php?id=<?php echo $record['assignment_id']; ?>" 
                                                       class="btn btn-sm btn-outline-info" title="View Details">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <?php if ($record['completion_notes']): ?>
                                                        <button type="button" class="btn btn-sm btn-outline-secondary" 
                                                                onclick="showNotes(<?php echo $record['assignment_id']; ?>)"
                                                                title="View Notes">
                                                            <i class="fas fa-sticky-note"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                    <?php if (!$record['outcome_id'] && $record['status'] == 'completed'): ?>
                                                        <a href="../recyclers/record_outcome.php?assignment_id=<?php echo $record['assignment_id']; ?>" 
                                                           class="btn btn-sm btn-outline-warning" title="Track Processing">
                                                            <i class="fas fa-recycle"></i>
                                                        </a>
                                                    <?php endif; ?>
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
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&hazard=<?php echo urlencode($hazard_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&sort_by=<?php echo urlencode($sort_by); ?>">Previous</a>
                                    </li>
                                    
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&hazard=<?php echo urlencode($hazard_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&sort_by=<?php echo urlencode($sort_by); ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&status=<?php echo urlencode($status_filter); ?>&hazard=<?php echo urlencode($hazard_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&sort_by=<?php echo urlencode($sort_by); ?>">Next</a>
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

    <!-- Notes Modal -->
    <div class="modal fade" id="notesModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title">Collection Notes</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="notesContent">
                    <!-- Loaded via JavaScript -->
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showNotes(assignmentId) {
            // In a real implementation, you'd fetch notes via AJAX
            // For now, we'll redirect to view assignment
            window.location.href = 'view_assignment.php?id=' + assignmentId + '#notes';
        }
    </script>
</body>
</html>