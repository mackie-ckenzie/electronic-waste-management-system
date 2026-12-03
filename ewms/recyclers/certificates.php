<?php
require_once '../includes/functions.php';
requireRole('recycler');

$page_title = 'Certificates Management';
$db = getDB();
$user = getUserById($_SESSION['user_id']);

// Handle certificate generation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['generate_certificate'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $outcome_id = (int)$_POST['outcome_id'];
        $certificate_number = sanitize($_POST['certificate_number']);
        $issue_date = $_POST['issue_date'];
        
        // Update certificate - using certificate_issued if column exists, otherwise use processed_date
        $stmt = $db->prepare("
            UPDATE processing_outcomes 
            SET certificate_number = ?, processed_date = NOW()
            WHERE outcome_id = ? AND recycler_id = ?
        ");
        $stmt->bind_param("sii", $certificate_number, $outcome_id, $_SESSION['user_id']);
        
        if ($stmt->execute()) {
            $_SESSION['success'] = 'Certificate generated successfully!';
            logActivity($_SESSION['user_id'], 'CERTIFICATE_GENERATED', 
                "Generated certificate $certificate_number for outcome #$outcome_id");
        } else {
            $_SESSION['error'] = 'Failed to generate certificate.';
        }
        $stmt->close();
        header("Location: certificates.php");
        exit();
    }
}

// Get filter parameters
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$method_filter = isset($_GET['method']) ? sanitize($_GET['method']) : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : '';
$certificate_status = isset($_GET['certificate_status']) ? $_GET['certificate_status'] : '';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10;
$offset = ($page - 1) * $limit;

// Build query
$where_clauses = ["po.recycler_id = ?"];
$params = [$_SESSION['user_id']];
$types = "i";

if ($search) {
    $where_clauses[] = "(c.category_name LIKE ? OR po.certificate_number LIKE ? OR po.notes LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term]);
    $types .= "sss";
}

if ($method_filter) {
    $where_clauses[] = "po.processing_method = ?";
    $params[] = $method_filter;
    $types .= "s";
}

if ($certificate_status === 'issued') {
    $where_clauses[] = "po.certificate_number IS NOT NULL";
} elseif ($certificate_status === 'pending') {
    $where_clauses[] = "po.certificate_number IS NULL";
}

if ($date_from) {
    $where_clauses[] = "DATE(po.processed_date) >= ?";
    $params[] = $date_from;
    $types .= "s";
}

if ($date_to) {
    $where_clauses[] = "DATE(po.processed_date) <= ?";
    $params[] = $date_to;
    $types .= "s";
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Get total count
$count_sql = "
    SELECT COUNT(*) as total
    FROM processing_outcomes po
    JOIN assignments a ON po.assignment_id = a.assignment_id
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    $where_sql
";
$count_stmt = $db->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_certificates = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_certificates / $limit);

// Get certificates
$sql = "
    SELECT 
        po.*,
        a.assignment_id,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        c.category_name,
        c.hazard_level,
        u.full_name as reporter_name,
        u.address as reporter_address,
        agent.full_name as collector_name,
        DATE(po.processed_date) as processed_date_only,
        CASE 
            WHEN r.quantity_unit = 'grams' THEN CONCAT(FORMAT(r.quantity, 1), ' g')
            WHEN r.quantity_unit = 'kg' THEN CONCAT(FORMAT(r.quantity, 2), ' kg')
            WHEN r.quantity_unit = 'tonnes' THEN CONCAT(FORMAT(r.quantity, 3), ' t')
            WHEN r.quantity_unit = 'pieces' THEN CONCAT(FLOOR(r.quantity), ' ', IF(FLOOR(r.quantity) = 1, 'piece', 'pieces'))
            ELSE CONCAT(r.quantity, ' ', r.quantity_unit)
        END as formatted_quantity
    FROM processing_outcomes po
    JOIN assignments a ON po.assignment_id = a.assignment_id
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    JOIN users agent ON a.agent_id = agent.user_id
    $where_sql
    ORDER BY 
        CASE WHEN po.certificate_number IS NULL THEN 0 ELSE 1 END,
        po.processed_date DESC
    LIMIT ? OFFSET ?
";

$stmt = $db->prepare($sql);
$params[] = $limit;
$params[] = $offset;
if (!empty($params)) {
    $stmt->bind_param($types . "ii", ...$params);
}
$stmt->execute();
$certificates = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get statistics
$stats = [];

// Total certificates issued
$stmt = $db->prepare("
    SELECT COUNT(*) as total 
    FROM processing_outcomes 
    WHERE recycler_id = ? AND certificate_number IS NOT NULL
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$stats['issued'] = $stmt->get_result()->fetch_assoc()['total'];

// Pending certificates
$stmt = $db->prepare("
    SELECT COUNT(*) as total 
    FROM processing_outcomes 
    WHERE recycler_id = ? AND certificate_number IS NULL
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$stats['pending'] = $stmt->get_result()->fetch_assoc()['total'];

// Recent certificates (last 30 days)
$stmt = $db->prepare("
    SELECT COUNT(*) as total 
    FROM processing_outcomes 
    WHERE recycler_id = ? 
    AND certificate_number IS NOT NULL
    AND processed_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$stats['recent'] = $stmt->get_result()->fetch_assoc()['total'];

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
                            <a class="nav-link" href="processing_history.php">
                                <i class="fas fa-history me-2"></i>Processing History
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="certificates.php">
                                <i class="fas fa-certificate me-2"></i>Certificates
                                <?php if ($stats['pending'] > 0): ?>
                                    <span class="badge bg-danger float-end"><?php echo $stats['pending']; ?></span>
                                <?php endif; ?>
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
                    <h1 class="h2">Certificates Management</h1>
                    <button class="btn btn-success" onclick="generateBulkCertificates()">
                        <i class="fas fa-layer-group"></i> Generate Bulk Certificates
                    </button>
                </div>

                <!-- Messages -->
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="card text-white bg-success">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Certificates Issued</h6>
                                        <h2 class="mb-0"><?php echo $stats['issued']; ?></h2>
                                    </div>
                                    <i class="fas fa-certificate fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card text-white bg-warning">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Pending Certificates</h6>
                                        <h2 class="mb-0"><?php echo $stats['pending']; ?></h2>
                                    </div>
                                    <i class="fas fa-clock fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card text-white bg-info">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Last 30 Days</h6>
                                        <h2 class="mb-0"><?php echo $stats['recent']; ?></h2>
                                    </div>
                                    <i class="fas fa-calendar fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filters -->
                <div class="card mb-4">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Filter Certificates</h5>
                    </div>
                    <div class="card-body">
                        <form method="GET" class="row g-3">
                            <div class="col-md-3">
                                <label for="search" class="form-label">Search</label>
                                <input type="text" class="form-control" id="search" name="search" 
                                       value="<?php echo htmlspecialchars($search); ?>" 
                                       placeholder="Category, certificate #, notes...">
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
                                <label for="certificate_status" class="form-label">Certificate Status</label>
                                <select class="form-select" id="certificate_status" name="certificate_status">
                                    <option value="">All</option>
                                    <option value="issued" <?php echo $certificate_status == 'issued' ? 'selected' : ''; ?>>Issued</option>
                                    <option value="pending" <?php echo $certificate_status == 'pending' ? 'selected' : ''; ?>>Pending</option>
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
                            
                            <div class="col-md-1 d-flex align-items-end">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="fas fa-search"></i>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Certificates List -->
                <div class="card">
                    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>Certificates</h5>
                        <span class="badge bg-light text-dark">Total: <?php echo $total_certificates; ?></span>
                    </div>
                    <div class="card-body">
                        <?php if (empty($certificates)): ?>
                            <p class="text-muted text-center py-4">No certificates found.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Certificate #</th>
                                            <th>Date Processed</th>
                                            <th>Category</th>
                                            <th>Quantity</th>
                                            <th>Method</th>
                                            <th>Reporter</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($certificates as $cert): ?>
                                        <tr>
                                            <td>
                                                <?php if ($cert['certificate_number']): ?>
                                                    <strong><?php echo htmlspecialchars($cert['certificate_number']); ?></strong>
                                                <?php else: ?>
                                                    <span class="text-muted">Not issued</span>
                                                <?php endif; ?>
                                            </td>
                                            <td><?php echo formatDate($cert['processed_date'], 'd M Y'); ?></td>
                                            <td>
                                                <?php echo htmlspecialchars($cert['category_name']); ?>
                                                <br>
                                                <span class="badge bg-<?php 
                                                    echo $cert['hazard_level'] == 'high' ? 'danger' : 
                                                        ($cert['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($cert['hazard_level']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $cert['formatted_quantity']; ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $cert['processing_method'] == 'recycled' ? 'success' : 
                                                        ($cert['processing_method'] == 'refurbished' ? 'info' : 
                                                        ($cert['processing_method'] == 'donated' ? 'primary' : 'warning')); 
                                                ?>">
                                                    <?php echo ucfirst($cert['processing_method']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars($cert['reporter_name']); ?></small>
                                            </td>
                                            <td>
                                                <?php if ($cert['certificate_number']): ?>
                                                    <span class="badge bg-success">Issued</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Pending</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <?php if ($cert['certificate_number']): ?>
                                                        <a href="view_certificate.php?id=<?php echo $cert['outcome_id']; ?>" 
                                                           class="btn btn-sm btn-outline-primary" title="View Certificate">
                                                            <i class="fas fa-eye"></i>
                                                        </a>
                                                        <a href="download_certificate.php?id=<?php echo $cert['outcome_id']; ?>" 
                                                           class="btn btn-sm btn-outline-success" title="Download PDF">
                                                            <i class="fas fa-download"></i>
                                                        </a>
                                                        <a href="email_certificate.php?id=<?php echo $cert['outcome_id']; ?>" 
                                                           class="btn btn-sm btn-outline-info" title="Email Certificate">
                                                            <i class="fas fa-envelope"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        <button type="button" class="btn btn-sm btn-outline-warning" 
                                                                onclick="showGenerateModal(<?php echo $cert['outcome_id']; ?>, '<?php echo htmlspecialchars($cert['category_name']); ?>')"
                                                                title="Generate Certificate">
                                                            <i class="fas fa-certificate"></i> Generate
                                                        </button>
                                                    <?php endif; ?>
                                                    <a href="view_processing.php?id=<?php echo $cert['outcome_id']; ?>" 
                                                       class="btn btn-sm btn-outline-secondary" title="View Details">
                                                        <i class="fas fa-info-circle"></i>
                                                    </a>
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
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&method=<?php echo $method_filter; ?>&certificate_status=<?php echo $certificate_status; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>">Previous</a>
                                    </li>
                                    
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&method=<?php echo $method_filter; ?>&certificate_status=<?php echo $certificate_status; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&method=<?php echo $method_filter; ?>&certificate_status=<?php echo $certificate_status; ?>&date_from=<?php echo $date_from; ?>&date_to=<?php echo $date_to; ?>">Next</a>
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

    <!-- Generate Certificate Modal -->
    <div class="modal fade" id="generateModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning text-white">
                    <h5 class="modal-title"><i class="fas fa-certificate me-2"></i>Generate Certificate</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="outcome_id" id="modal_outcome_id">
                        
                        <p>Generate certificate for: <strong id="modal_category_name"></strong></p>
                        
                        <div class="mb-3">
                            <label for="certificate_number" class="form-label">Certificate Number</label>
                            <input type="text" class="form-control" id="modal_certificate_number" name="certificate_number" required>
                            <small class="text-muted">Format: CERT-YYYYMMDD-XXXX</small>
                        </div>
                        
                        <div class="mb-3">
                            <label for="issue_date" class="form-label">Issue Date</label>
                            <input type="date" class="form-control" id="modal_issue_date" name="issue_date" 
                                   value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="generate_certificate" class="btn btn-warning">
                            <i class="fas fa-certificate"></i> Generate Certificate
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showGenerateModal(outcomeId, categoryName) {
            document.getElementById('modal_outcome_id').value = outcomeId;
            document.getElementById('modal_category_name').textContent = categoryName;
            
            // Generate suggested certificate number
            const date = new Date();
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');
            const random = Math.floor(Math.random() * 10000).toString().padStart(4, '0');
            document.getElementById('modal_certificate_number').value = `CERT-${year}${month}${day}-${random}`;
            
            new bootstrap.Modal(document.getElementById('generateModal')).show();
        }

        function generateBulkCertificates() {
            if (confirm('Generate certificates for all pending items? This will create certificates for all unassigned processing outcomes.')) {
                window.location.href = 'bulk_generate_certificates.php?csrf_token=<?php echo $csrf_token; ?>';
            }
        }
    </script>
</body>
</html>