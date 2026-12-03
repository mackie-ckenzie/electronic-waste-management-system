<?php
require_once '../includes/functions.php';
requireRole('agent');

$page_title = 'My Assignments';
$user = getUserById($_SESSION['user_id']);
$db = getDB();

// Get filter parameters
$status_filter = isset($_GET['status']) ? sanitize($_GET['status']) : '';
$hazard_filter = isset($_GET['hazard']) ? sanitize($_GET['hazard']) : '';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Build query
$where_clauses = ["a.agent_id = ?"];
$params = [$_SESSION['user_id']];
$types = "i";

if ($status_filter && $status_filter != 'all') {
    $where_clauses[] = "a.status = ?";
    $params[] = $status_filter;
    $types .= "s";
}

if ($hazard_filter) {
    $where_clauses[] = "c.hazard_level = ?";
    $params[] = $hazard_filter;
    $types .= "s";
}

if ($search) {
    $where_clauses[] = "(c.category_name LIKE ? OR u.full_name LIKE ? OR u.phone LIKE ? OR r.pickup_address LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
    $types .= "ssss";
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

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
$count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$total_assignments = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_assignments / $limit);

// Get assignments
$sql = "
    SELECT 
        a.*,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        r.description,
        r.pickup_address,
        r.preferred_date,
        r.preferred_time,
        c.category_name,
        c.hazard_level,
        u.full_name as reporter_name,
        u.phone as reporter_phone,
        u.address as reporter_address,
        DATEDIFF(NOW(), a.assigned_date) as days_old,
        TIMESTAMPDIFF(HOUR, a.assigned_date, NOW()) as hours_old
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    $where_sql
    ORDER BY 
        CASE a.status
            WHEN 'pending' THEN 1
            WHEN 'in_progress' THEN 2
            WHEN 'completed' THEN 3
            WHEN 'failed' THEN 4
        END,
        CASE c.hazard_level
            WHEN 'high' THEN 1
            WHEN 'medium' THEN 2
            WHEN 'low' THEN 3
        END,
        a.scheduled_date ASC,
        a.assigned_date ASC
    LIMIT ? OFFSET ?
";

$stmt = $db->prepare($sql);
$params[] = $limit;
$params[] = $offset;
$stmt->bind_param($types . "ii", ...$params);
$stmt->execute();
$assignments = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get status counts for tabs
$status_counts = [];
$status_result = $db->prepare("
    SELECT 
        status,
        COUNT(*) as count
    FROM assignments
    WHERE agent_id = ?
    GROUP BY status
");
$status_result->bind_param("i", $_SESSION['user_id']);
$status_result->execute();
$counts = $status_result->get_result()->fetch_all(MYSQLI_ASSOC);
foreach ($counts as $count) {
    $status_counts[$count['status']] = $count['count'];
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
                            <a class="nav-link active" href="my_assignments.php">
                                <i class="fas fa-tasks me-2"></i>My Assignments
                                <?php if (($status_counts['pending'] ?? 0) > 0): ?>
                                    <span class="badge bg-danger float-end"><?php echo $status_counts['pending']; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="collection_history.php">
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
                    <h1 class="h2">My Assignments</h1>
                    <span class="badge bg-primary p-2">Total: <?php echo $total_assignments; ?></span>
                </div>

                <!-- Status Tabs -->
                <ul class="nav nav-tabs mb-4">
                    <li class="nav-item">
                        <a class="nav-link <?php echo !$status_filter ? 'active' : ''; ?>" href="my_assignments.php">
                            All <span class="badge bg-secondary"><?php echo array_sum($status_counts); ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $status_filter == 'pending' ? 'active' : ''; ?>" href="?status=pending">
                            Pending <span class="badge bg-warning"><?php echo $status_counts['pending'] ?? 0; ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $status_filter == 'in_progress' ? 'active' : ''; ?>" href="?status=in_progress">
                            In Progress <span class="badge bg-info"><?php echo $status_counts['in_progress'] ?? 0; ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $status_filter == 'completed' ? 'active' : ''; ?>" href="?status=completed">
                            Completed <span class="badge bg-success"><?php echo $status_counts['completed'] ?? 0; ?></span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?php echo $status_filter == 'failed' ? 'active' : ''; ?>" href="?status=failed">
                            Failed <span class="badge bg-danger"><?php echo $status_counts['failed'] ?? 0; ?></span>
                        </a>
                    </li>
                </ul>

                <!-- Filters -->
                <div class="card mb-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filter Assignments</h5>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-4">
                                <label for="search" class="form-label">Search</label>
                                <input type="text" class="form-control" id="search" name="search" 
                                       value="<?php echo htmlspecialchars($search); ?>" 
                                       placeholder="Category, reporter, address...">
                            </div>
                            
                            <div class="col-md-3">
                                <label for="hazard" class="form-label">Hazard Level</label>
                                <select class="form-select" id="hazard" name="hazard">
                                    <option value="">All Levels</option>
                                    <option value="low" <?php echo $hazard_filter == 'low' ? 'selected' : ''; ?>>Low</option>
                                    <option value="medium" <?php echo $hazard_filter == 'medium' ? 'selected' : ''; ?>>Medium</option>
                                    <option value="high" <?php echo $hazard_filter == 'high' ? 'selected' : ''; ?>>High</option>
                                </select>
                            </div>
                            
                            <div class="col-md-3">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="">All Statuses</option>
                                    <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="in_progress" <?php echo $status_filter == 'in_progress' ? 'selected' : ''; ?>>In Progress</option>
                                    <option value="completed" <?php echo $status_filter == 'completed' ? 'selected' : ''; ?>>Completed</option>
                                    <option value="failed" <?php echo $status_filter == 'failed' ? 'selected' : ''; ?>>Failed</option>
                                </select>
                            </div>
                            
                            <div class="col-md-2 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search"></i> Apply
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Assignments Table -->
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>Assignment List</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($assignments)): ?>
                            <p class="text-muted text-center py-4">No assignments found.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Category</th>
                                            <th>Hazard</th>
                                            <th>Reporter</th>
                                            <th>Contact</th>
                                            <th>Address</th>
                                            <th>Quantity</th>
                                            <th>Status</th>
                                            <th>Age</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($assignments as $assignment): ?>
                                        <tr class="<?php 
                                            echo $assignment['days_old'] > 7 ? 'table-danger' : 
                                                ($assignment['days_old'] > 3 ? 'table-warning' : ''); 
                                        ?>">
                                            <td>#<?php echo $assignment['assignment_id']; ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($assignment['category_name']); ?></strong>
                                                <?php if ($assignment['description']): ?>
                                                    <br><small><?php echo htmlspecialchars(substr($assignment['description'], 0, 30)); ?>...</small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $assignment['hazard_level'] == 'high' ? 'danger' : 
                                                        ($assignment['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($assignment['hazard_level']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo htmlspecialchars($assignment['reporter_name']); ?></td>
                                            <td>
                                                <a href="tel:<?php echo $assignment['reporter_phone']; ?>">
                                                    <?php echo $assignment['reporter_phone']; ?>
                                                </a>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars(substr($assignment['pickup_address'], 0, 25)); ?>...</small>
                                            </td>
                                            <td><?php echo $assignment['quantity'] . ' ' . $assignment['quantity_unit']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo getStatusBadgeClass($assignment['status']); ?>">
                                                    <?php echo ucfirst($assignment['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php 
                                                if ($assignment['status'] == 'completed') {
                                                    echo 'Completed';
                                                } else {
                                                    echo $assignment['days_old'] . ' days';
                                                }
                                                ?>
                                            </td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <?php if ($assignment['status'] != 'completed' && $assignment['status'] != 'failed'): ?>
                                                        <a href="update_status.php?id=<?php echo $assignment['assignment_id']; ?>" 
                                                           class="btn btn-sm btn-success" title="Update Status">
                                                            <i class="fas fa-edit"></i>
                                                        </a>
                                                    <?php endif; ?>
                                                    <a href="view_assignment.php?id=<?php echo $assignment['assignment_id']; ?>" 
                                                       class="btn btn-sm btn-outline-info" title="View Details">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <a href="tel:<?php echo $assignment['reporter_phone']; ?>" 
                                                       class="btn btn-sm btn-outline-primary" title="Call Reporter">
                                                        <i class="fas fa-phone"></i>
                                                    </a>
                                                    <?php if ($assignment['status'] == 'completed'): ?>
                                                        <a href="../recyclers/record_outcome.php?assignment_id=<?php echo $assignment['assignment_id']; ?>" 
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
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&status=<?php echo urlencode($status_filter); ?>&hazard=<?php echo urlencode($hazard_filter); ?>&search=<?php echo urlencode($search); ?>">Previous</a>
                                    </li>
                                    
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $i; ?>&status=<?php echo urlencode($status_filter); ?>&hazard=<?php echo urlencode($hazard_filter); ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&status=<?php echo urlencode($status_filter); ?>&hazard=<?php echo urlencode($hazard_filter); ?>&search=<?php echo urlencode($search); ?>">Next</a>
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