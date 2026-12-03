<?php
require_once '../includes/functions.php';
requireRole('recycler');

$page_title = 'Processing History';
$db = getDB();
$user = getUserById($_SESSION['user_id']);

// Get filter parameters
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$method_filter = isset($_GET['method']) ? sanitize($_GET['method']) : '';
$hazard_filter = isset($_GET['hazard']) ? sanitize($_GET['hazard']) : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$sort_by = isset($_GET['sort_by']) ? $_GET['sort_by'] : 'date_desc';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Build query for WHERE clause
$where_clauses = ["po.recycler_id = ?"];
$params = [$_SESSION['user_id']];
$types = "i";

if (!empty($search)) {
    $where_clauses[] = "(c.category_name LIKE ? OR po.certificate_number LIKE ? OR po.notes LIKE ? OR u.full_name LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "ssss";
}

if (!empty($method_filter)) {
    $where_clauses[] = "po.processing_method = ?";
    $params[] = $method_filter;
    $types .= "s";
}

if (!empty($hazard_filter)) {
    $where_clauses[] = "c.hazard_level = ?";
    $params[] = $hazard_filter;
    $types .= "s";
}

if (!empty($date_from)) {
    $where_clauses[] = "DATE(po.processed_date) >= ?";
    $params[] = $date_from;
    $types .= "s";
}

if (!empty($date_to)) {
    $where_clauses[] = "DATE(po.processed_date) <= ?";
    $params[] = $date_to;
    $types .= "s";
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Determine sort order
switch ($sort_by) {
    case 'date_asc':
        $order_by = "po.processed_date ASC";
        break;
    case 'weight_desc':
        $order_by = "po.weight_processed DESC";
        break;
    case 'weight_asc':
        $order_by = "po.weight_processed ASC";
        break;
    case 'category':
        $order_by = "c.category_name ASC";
        break;
    case 'date_desc':
    default:
        $order_by = "po.processed_date DESC";
}

// Get total count
$count_sql = "
    SELECT COUNT(*) as total
    FROM processing_outcomes po
    JOIN assignments a ON po.assignment_id = a.assignment_id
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

// Get processing history
$sql = "
    SELECT 
        po.*,
        a.assignment_id,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        r.description,
        r.pickup_address,
        c.category_name,
        c.hazard_level,
        u.full_name as reporter_name,
        u.email as reporter_email,
        u.phone as reporter_phone,
        agent.full_name as collector_name,
        DATE(po.processed_date) as processed_date_only,
        TIME(po.processed_date) as processed_time
    FROM processing_outcomes po
    JOIN assignments a ON po.assignment_id = a.assignment_id
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    JOIN users agent ON a.agent_id = agent.user_id
    $where_sql
    ORDER BY $order_by
    LIMIT ? OFFSET ?
";

$stmt = $db->prepare($sql);

// Create new arrays for binding with pagination parameters
$bind_params = $params;
$bind_types = $types;

// Add pagination parameters
$bind_params[] = $limit;
$bind_params[] = $offset;
$bind_types .= "ii";

// Bind parameters dynamically
if (!empty($bind_params)) {
    $stmt->bind_param($bind_types, ...$bind_params);
}

$stmt->execute();
$history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get summary statistics for the filtered results
$summary = [];
$summary['total_weight'] = 0;
$summary['by_method'] = [];
$summary['by_hazard'] = [];

// Only calculate summaries if we have records
if ($total_records > 0) {
    // Total weight processed
    $weight_sql = "
        SELECT COALESCE(SUM(po.weight_processed), 0) as total_weight
        FROM processing_outcomes po
        JOIN assignments a ON po.assignment_id = a.assignment_id
        JOIN e_waste_reports r ON a.report_id = r.report_id
        JOIN categories c ON r.category_id = c.category_id
        $where_sql
    ";
    $weight_stmt = $db->prepare($weight_sql);
    if (!empty($params)) {
        $weight_stmt->bind_param($types, ...$params);
    }
    $weight_stmt->execute();
    $summary['total_weight'] = $weight_stmt->get_result()->fetch_assoc()['total_weight'] ?? 0;

    // Method breakdown
    $method_sql = "
        SELECT 
            po.processing_method,
            COUNT(*) as count,
            COALESCE(SUM(po.weight_processed), 0) as weight
        FROM processing_outcomes po
        JOIN assignments a ON po.assignment_id = a.assignment_id
        JOIN e_waste_reports r ON a.report_id = r.report_id
        JOIN categories c ON r.category_id = c.category_id
        $where_sql
        GROUP BY po.processing_method
    ";
    $method_stmt = $db->prepare($method_sql);
    if (!empty($params)) {
        $method_stmt->bind_param($types, ...$params);
    }
    $method_stmt->execute();
    $summary['by_method'] = $method_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    // Hazard level breakdown
    $hazard_sql = "
        SELECT 
            c.hazard_level,
            COUNT(*) as count
        FROM processing_outcomes po
        JOIN assignments a ON po.assignment_id = a.assignment_id
        JOIN e_waste_reports r ON a.report_id = r.report_id
        JOIN categories c ON r.category_id = c.category_id
        $where_sql
        GROUP BY c.hazard_level
    ";
    $hazard_stmt = $db->prepare($hazard_sql);
    if (!empty($params)) {
        $hazard_stmt->bind_param($types, ...$params);
    }
    $hazard_stmt->execute();
    $summary['by_hazard'] = $hazard_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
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
                        <small>Welcome, <?php echo htmlspecialchars($user['full_name']); ?></small>
                    </div>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="pending_processing.php">
                                <i class="fas fa-clock me-2"></i>Pending Processing
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="record_outcome.php">
                                <i class="fas fa-check-circle me-2"></i>Record Outcome
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="processing_history.php">
                                <i class="fas fa-history me-2"></i>Processing History
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="certificates.php">
                                <i class="fas fa-certificate me-2"></i>Certificates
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
                    <h1 class="h2">Processing History</h1>
                    <div class="btn-group">
                        <button class="btn btn-outline-success" onclick="exportToCSV()">
                            <i class="fas fa-file-csv"></i> Export CSV
                        </button>
                        <button class="btn btn-outline-primary" onclick="window.print()">
                            <i class="fas fa-print"></i> Print
                        </button>
                    </div>
                </div>

                <!-- Summary Cards -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6 class="card-title text-muted">Total Records</h6>
                                <h3><?php echo $total_records; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6 class="card-title text-muted">Total Weight</h6>
                                <h3><?php echo round($summary['total_weight'], 1); ?> kg</h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6 class="card-title text-muted">Avg Weight/Item</h6>
                                <h3><?php echo $total_records > 0 ? round($summary['total_weight'] / $total_records, 1) : 0; ?> kg</h3>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Method Breakdown -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h6 class="mb-0">Processing Method Breakdown</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php if (!empty($summary['by_method'])): ?>
                                        <?php foreach ($summary['by_method'] as $method): ?>
                                            <div class="col-6 mb-2">
                                                <span class="badge bg-<?php 
                                                    echo $method['processing_method'] == 'recycled' ? 'success' : 
                                                        ($method['processing_method'] == 'refurbished' ? 'info' : 
                                                        ($method['processing_method'] == 'donated' ? 'primary' : 'warning')); 
                                                ?> p-2">
                                                    <?php echo ucfirst($method['processing_method']); ?>
                                                </span>
                                                <br>
                                                <small><?php echo $method['count']; ?> items (<?php echo round($method['weight'], 1); ?> kg)</small>
                                            </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <div class="col-12">
                                            <p class="text-muted">No data available</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h6 class="mb-0">Hazard Level Breakdown</h6>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php 
                                    $hazard_colors = ['high' => 'danger', 'medium' => 'warning', 'low' => 'success'];
                                    if (!empty($summary['by_hazard'])):
                                        foreach ($summary['by_hazard'] as $hazard): 
                                    ?>
                                        <div class="col-4 mb-2">
                                            <span class="badge bg-<?php echo $hazard_colors[$hazard['hazard_level']]; ?> p-2">
                                                <?php echo ucfirst($hazard['hazard_level']); ?>
                                            </span>
                                            <br>
                                            <small><?php echo $hazard['count']; ?> items</small>
                                        </div>
                                    <?php 
                                        endforeach;
                                    else:
                                    ?>
                                        <div class="col-12">
                                            <p class="text-muted">No data available</p>
                                        </div>
                                    <?php endif; ?>
                                </div>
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
                                       placeholder="Category, certificate, reporter...">
                            </div>
                            
                            <div class="col-md-2">
                                <label for="method" class="form-label">Processing Method</label>
                                <select class="form-select" id="method" name="method">
                                    <option value="">All Methods</option>
                                    <option value="recycled" <?php echo $method_filter == 'recycled' ? 'selected' : ''; ?>>Recycled</option>
                                    <option value="refurbished" <?php echo $method_filter == 'refurbished' ? 'selected' : ''; ?>>Refurbished</option>
                                    <option value="disposed" <?php echo $method_filter == 'disposed' ? 'selected' : ''; ?>>Disposed</option>
                                    <option value="donated" <?php echo $method_filter == 'donated' ? 'selected' : ''; ?>>Donated</option>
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
                                    <option value="weight_desc" <?php echo $sort_by == 'weight_desc' ? 'selected' : ''; ?>>Heaviest</option>
                                    <option value="weight_asc" <?php echo $sort_by == 'weight_asc' ? 'selected' : ''; ?>>Lightest</option>
                                    <option value="category" <?php echo $sort_by == 'category' ? 'selected' : ''; ?>>Category</option>
                                </select>
                            </div>
                            
                            <div class="col-12 mt-3">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-search"></i> Apply Filters
                                </button>
                                <a href="processing_history.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-times"></i> Clear Filters
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- History Table -->
                <div class="card">
                    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>Processing Records</h5>
                        <span class="badge bg-light text-dark">Showing <?php echo count($history); ?> of <?php echo $total_records; ?></span>
                    </div>
                    <div class="card-body">
                        <?php if (empty($history)): ?>
                            <p class="text-muted text-center py-4">No processing history found.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date & Time</th>
                                            <th>Category</th>
                                            <th>Method</th>
                                            <th>Hazard</th>
                                            <th>Quantity</th>
                                            <th>Weight</th>
                                            <th>Reporter</th>
                                            <th>Collector</th>
                                            <th>Certificate</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($history as $record): ?>
                                        <tr>
                                            <td>
                                                <?php echo formatDate($record['processed_date'], 'd M Y'); ?>
                                                <br><small class="text-muted"><?php echo $record['processed_time']; ?></small>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($record['category_name']); ?></strong>
                                                <?php if ($record['description']): ?>
                                                    <br><small><?php echo htmlspecialchars(substr($record['description'], 0, 30)); ?>...</small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $record['processing_method'] == 'recycled' ? 'success' : 
                                                        ($record['processing_method'] == 'refurbished' ? 'info' : 
                                                        ($record['processing_method'] == 'donated' ? 'primary' : 'warning')); 
                                                ?> p-2">
                                                    <i class="fas fa-<?php 
                                                        echo $record['processing_method'] == 'recycled' ? 'recycle' : 
                                                            ($record['processing_method'] == 'refurbished' ? 'tools' : 
                                                            ($record['processing_method'] == 'donated' ? 'gift' : 'trash')); 
                                                    ?> me-1"></i>
                                                    <?php echo ucfirst($record['processing_method']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $record['hazard_level'] == 'high' ? 'danger' : 
                                                        ($record['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($record['hazard_level']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $record['quantity'] . ' ' . $record['quantity_unit']; ?></td>
                                            <td>
                                                <?php if ($record['weight_processed']): ?>
                                                    <strong><?php echo $record['weight_processed']; ?> kg</strong>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($record['reporter_name']); ?>
                                                <br><small><?php echo $record['reporter_phone']; ?></small>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars($record['collector_name']); ?></small>
                                            </td>
                                            <td>
                                                <?php if ($record['certificate_number']): ?>
                                                    <span class="badge bg-success">Issued</span>
                                                    <br><small><?php echo htmlspecialchars($record['certificate_number']); ?></small>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Pending</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <a href="view_processing.php?id=<?php echo $record['outcome_id']; ?>" 
                                                       class="btn btn-sm btn-outline-primary" title="View Details">
                                                        <i class="fas fa-eye"></i>
                                                    </a>
                                                    <?php if ($record['certificate_number']): ?>
                                                        <a href="view_certificate.php?id=<?php echo $record['outcome_id']; ?>" 
                                                           class="btn btn-sm btn-outline-success" title="View Certificate">
                                                            <i class="fas fa-certificate"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <a href="certificates.php?generate=<?php echo $record['outcome_id']; ?>" 
                                                           class="btn btn-sm btn-outline-warning" title="Generate Certificate">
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

                            <!-- Pagination -->
                            <?php if ($total_pages > 1): ?>
                            <nav aria-label="Page navigation" class="mt-4">
                                <ul class="pagination justify-content-center">
                                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&method=<?php echo urlencode($method_filter); ?>&hazard=<?php echo urlencode($hazard_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&sort_by=<?php echo urlencode($sort_by); ?>">Previous</a>
                                    </li>
                                    
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&method=<?php echo urlencode($method_filter); ?>&hazard=<?php echo urlencode($hazard_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&sort_by=<?php echo urlencode($sort_by); ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&method=<?php echo urlencode($method_filter); ?>&hazard=<?php echo urlencode($hazard_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>&sort_by=<?php echo urlencode($sort_by); ?>">Next</a>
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
        function exportToCSV() {
            const params = new URLSearchParams(window.location.search);
            params.set('export', 'csv');
            window.location.href = 'export_history.php?' + params.toString();
        }
    </script>
</body>
</html>