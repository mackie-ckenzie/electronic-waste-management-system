<?php
require_once '../includes/functions.php';
requireRole('recycler');

$page_title = 'Pending Processing';
$db = getDB();
$user = getUserById($_SESSION['user_id']);

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 15;
$offset = ($page - 1) * $limit;

// Get total count - FIXED: a.status = 'completed' NOT 'collected'
$count_sql = "
    SELECT COUNT(*) as total
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    WHERE a.status = 'completed' AND r.status = 'collected'
";
$total_items = $db->query($count_sql)->fetch_assoc()['total'];
$total_pages = ceil($total_items / $limit);

// Get pending items - FIXED: a.status = 'completed' NOT 'collected'
$items = $db->prepare("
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
        a.completed_date as collection_date,
        DATEDIFF(NOW(), a.completed_date) as days_waiting,
        CASE 
            WHEN r.quantity_unit = 'grams' THEN CONCAT(FORMAT(r.quantity, 1), ' g')
            WHEN r.quantity_unit = 'kg' THEN CONCAT(FORMAT(r.quantity, 2), ' kg')
            WHEN r.quantity_unit = 'tonnes' THEN CONCAT(FORMAT(r.quantity, 3), ' t')
            WHEN r.quantity_unit = 'pieces' THEN CONCAT(FLOOR(r.quantity), ' ', IF(FLOOR(r.quantity) = 1, 'piece', 'pieces'))
            ELSE CONCAT(r.quantity, ' ', r.quantity_unit)
        END as formatted_quantity,
        -- Conversion to kg for sorting/understanding
        CASE 
            WHEN r.quantity_unit = 'grams' THEN r.quantity / 1000
            WHEN r.quantity_unit = 'kg' THEN r.quantity
            WHEN r.quantity_unit = 'tonnes' THEN r.quantity * 1000
            WHEN r.quantity_unit = 'pieces' THEN NULL
            ELSE r.quantity
        END as quantity_in_kg
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON a.agent_id = u.user_id
    JOIN users reporter ON r.user_id = reporter.user_id
    WHERE a.status = 'completed' AND r.status = 'collected'
    ORDER BY 
        CASE c.hazard_level
            WHEN 'high' THEN 1
            WHEN 'medium' THEN 2
            WHEN 'low' THEN 3
        END,
        a.completed_date ASC
    LIMIT ? OFFSET ?
");
$items->bind_param("ii", $limit, $offset);
$items->execute();
$pending_items = $items->get_result()->fetch_all(MYSQLI_ASSOC);

// Calculate total weight in kg for summary
$total_weight_kg = 0;
$total_pieces = 0;
foreach ($pending_items as $item) {
    if ($item['quantity_unit'] != 'pieces' && $item['quantity_in_kg']) {
        $total_weight_kg += $item['quantity_in_kg'];
    } elseif ($item['quantity_unit'] == 'pieces') {
        $total_pieces += $item['quantity'];
    }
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
    <style>
        .summary-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
        }
        .unit-badge {
            font-size: 0.8rem;
            padding: 3px 10px;
            border-radius: 20px;
            background: #e9ecef;
            color: #495057;
            display: inline-block;
            margin-left: 5px;
        }
        .pieces-badge {
            background: #17a2b8;
            color: white;
        }
        .weight-badge {
            background: #28a745;
            color: white;
        }
    </style>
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
                            <a class="nav-link active" href="pending_processing.php">
                                <i class="fas fa-clock me-2"></i>Pending Processing
                                <?php if ($total_items > 0): ?>
                                    <span class="badge bg-danger float-end"><?php echo $total_items; ?></span>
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
                    <h1 class="h2">Pending Processing</h1>
                    <div>
                        <span class="badge bg-warning p-2 me-2">Total Items: <?php echo $total_items; ?></span>
                        <?php if ($total_weight_kg > 0): ?>
                            <span class="badge bg-info p-2">Total Weight: <?php echo round($total_weight_kg, 2); ?> kg</span>
                        <?php endif; ?>
                        <?php if ($total_pieces > 0): ?>
                            <span class="badge bg-primary p-2">Total Pieces: <?php echo $total_pieces; ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if (empty($pending_items)): ?>
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        No items pending processing. Great job!
                    </div>
                <?php else: ?>
                    <!-- Quick Stats Row -->
                    <div class="row mb-4">
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body">
                                    <h6 class="card-title text-muted">High Priority</h6>
                                    <h3><?php echo count(array_filter($pending_items, function($item) { return $item['hazard_level'] == 'high'; })); ?></h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body">
                                    <h6 class="card-title text-muted">Medium Priority</h6>
                                    <h3><?php echo count(array_filter($pending_items, function($item) { return $item['hazard_level'] == 'medium'; })); ?></h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body">
                                    <h6 class="card-title text-muted">Low Priority</h6>
                                    <h3><?php echo count(array_filter($pending_items, function($item) { return $item['hazard_level'] == 'low'; })); ?></h3>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card bg-light">
                                <div class="card-body">
                                    <h6 class="card-title text-muted">Avg Wait Time</h6>
                                    <h3><?php 
                                        $avg_wait = count($pending_items) > 0 ? array_sum(array_column($pending_items, 'days_waiting')) / count($pending_items) : 0;
                                        echo round($avg_wait, 1) . ' days';
                                    ?></h3>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Priority</th>
                                            <th>Collection Date</th>
                                            <th>Category</th>
                                            <th>Quantity</th>
                                            <th>Unit Type</th>
                                            <th>Hazard Level</th>
                                            <th>Waiting Time</th>
                                            <th>Collected By</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pending_items as $item): ?>
                                        <tr class="<?php 
                                            echo $item['days_waiting'] > 7 ? 'table-danger' : 
                                                ($item['days_waiting'] > 3 ? 'table-warning' : ''); 
                                        ?>">
                                            <td>
                                                <?php if ($item['hazard_level'] == 'high'): ?>
                                                    <span class="badge bg-danger">High Priority</span>
                                                <?php elseif ($item['hazard_level'] == 'medium'): ?>
                                                    <span class="badge bg-warning">Medium</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">Low</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo formatDate($item['collection_date'], 'd M Y'); ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($item['category_name']); ?></strong>
                                                <?php if ($item['description']): ?>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars(substr($item['description'], 0, 30)); ?>...</small>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong><?php echo $item['formatted_quantity']; ?></strong>
                                            </td>
                                            <td>
                                                <?php if ($item['quantity_unit'] == 'pieces'): ?>
                                                    <span class="badge pieces-badge">
                                                        <i class="fas fa-cube me-1"></i> Pieces
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge weight-badge">
                                                        <i class="fas fa-weight me-1"></i> 
                                                        <?php 
                                                        if ($item['quantity_unit'] == 'grams') echo 'Weight (g)';
                                                        elseif ($item['quantity_unit'] == 'kg') echo 'Weight (kg)';
                                                        elseif ($item['quantity_unit'] == 'tonnes') echo 'Weight (t)';
                                                        ?>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $item['hazard_level'] == 'high' ? 'danger' : 
                                                        ($item['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($item['hazard_level']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="<?php echo $item['days_waiting'] > 7 ? 'text-danger fw-bold' : ''; ?>">
                                                    <?php echo $item['days_waiting']; ?> days
                                                </span>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($item['collector_name']); ?>
                                                <br><small class="text-muted"><?php echo $item['collector_phone']; ?></small>
                                            </td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <a href="record_outcome.php?assignment_id=<?php echo $item['assignment_id']; ?>" 
                                                       class="btn btn-sm btn-success" title="Process Now">
                                                        <i class="fas fa-check"></i> Process
                                                    </a>
                                                    <a href="view_assignment.php?id=<?php echo $item['assignment_id']; ?>" 
                                                       class="btn btn-sm btn-outline-info" title="View Details">
                                                        <i class="fas fa-info-circle"></i>
                                                    </a>
                                                    <?php if ($item['quantity_unit'] == 'pieces'): ?>
                                                        <span class="btn btn-sm btn-outline-secondary" title="Items counted in pieces">
                                                            <i class="fas fa-cubes"></i>
                                                        </span>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Unit Conversion Legend -->
                            <div class="alert alert-light mt-3 small">
                                <div class="row">
                                    <div class="col-md-3">
                                        <i class="fas fa-circle text-success me-1"></i> 1 kg = 1000 g
                                    </div>
                                    <div class="col-md-3">
                                        <i class="fas fa-circle text-info me-1"></i> 1 tonne = 1000 kg
                                    </div>
                                    <div class="col-md-3">
                                        <i class="fas fa-circle text-warning me-1"></i> Pieces are counted individually
                                    </div>
                                    <div class="col-md-3">
                                        <i class="fas fa-circle text-danger me-1"></i> High hazard items first
                                    </div>
                                </div>
                            </div>

                            <!-- Pagination -->
                            <?php if ($total_pages > 1): ?>
                            <nav aria-label="Page navigation" class="mt-4">
                                <ul class="pagination justify-content-center">
                                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>">Previous</a>
                                    </li>
                                    
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>">Next</a>
                                    </li>
                                </ul>
                            </nav>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function viewDetails(assignmentId) {
            window.location.href = 'view_assignment.php?id=' + assignmentId;
        }
    </script>
</body>
</html>