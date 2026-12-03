<?php
require_once '../includes/functions.php';
requireRole('household');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: my_reports.php');
    exit();
}

$report_id = (int)$_GET['id'];
$db = getDB();
$user = getUserById($_SESSION['user_id']);

// Get report details with all related information
$stmt = $db->prepare("
    SELECT 
        r.*,
        c.category_name,
        c.hazard_level,
        c.description as category_description,
        a.assignment_id,
        a.status as assignment_status,
        a.assigned_date,
        a.scheduled_date,
        a.scheduled_time,
        a.completed_date,
        a.completion_notes,
        agent.full_name as agent_name,
        agent.phone as agent_phone,
        agent.email as agent_email,
        po.outcome_id,
        po.processing_method,
        po.weight_processed,
        po.recyclable_material,
        po.hazardous_material,
        po.certificate_number,
        po.processed_date,
        po.notes as processing_notes,
        recycler.full_name as recycler_name,
        CASE 
            WHEN r.quantity_unit = 'grams' THEN CONCAT(FORMAT(r.quantity, 1), ' grams')
            WHEN r.quantity_unit = 'kg' THEN CONCAT(FORMAT(r.quantity, 2), ' kg')
            WHEN r.quantity_unit = 'tonnes' THEN CONCAT(FORMAT(r.quantity, 3), ' tonnes')
            WHEN r.quantity_unit = 'pieces' THEN CONCAT(FLOOR(r.quantity), ' ', IF(FLOOR(r.quantity) = 1, 'piece', 'pieces'))
            ELSE CONCAT(r.quantity, ' ', r.quantity_unit)
        END as formatted_quantity
    FROM e_waste_reports r
    JOIN categories c ON r.category_id = c.category_id
    LEFT JOIN assignments a ON r.report_id = a.report_id
    LEFT JOIN users agent ON a.agent_id = agent.user_id
    LEFT JOIN processing_outcomes po ON a.assignment_id = po.assignment_id
    LEFT JOIN users recycler ON po.recycler_id = recycler.user_id
    WHERE r.report_id = ? AND r.user_id = ?
");
$stmt->bind_param("ii", $report_id, $_SESSION['user_id']);
$stmt->execute();
$report = $stmt->get_result()->fetch_assoc();

if (!$report) {
    header('Location: my_reports.php');
    exit();
}

// Get status history
$status_history = [];

// Initial report
$status_history[] = [
    'status' => 'pending',
    'date' => $report['created_at'],
    'description' => 'Report submitted',
    'icon' => 'fa-file-alt',
    'color' => 'secondary'
];

// If assigned
if ($report['assigned_date']) {
    $status_history[] = [
        'status' => 'assigned',
        'date' => $report['assigned_date'],
        'description' => 'Assigned to collection agent',
        'icon' => 'fa-user-check',
        'color' => 'info'
    ];
}

// If scheduled
if ($report['scheduled_date']) {
    $status_history[] = [
        'status' => 'scheduled',
        'date' => $report['scheduled_date'] . ' ' . ($report['scheduled_time'] ?? ''),
        'description' => 'Collection scheduled',
        'icon' => 'fa-calendar-check',
        'color' => 'primary'
    ];
}

// If collected
if ($report['completed_date'] && $report['assignment_status'] == 'completed') {
    $status_history[] = [
        'status' => 'collected',
        'date' => $report['completed_date'],
        'description' => 'Items collected by agent',
        'icon' => 'fa-truck',
        'color' => 'success'
    ];
}

// If processed
if ($report['processed_date']) {
    $status_history[] = [
        'status' => 'processed',
        'date' => $report['processed_date'],
        'description' => 'Items processed at recycling center',
        'icon' => 'fa-recycle',
        'color' => 'success'
    ];
}

// If cancelled
if ($report['status'] == 'cancelled') {
    $status_history[] = [
        'status' => 'cancelled',
        'date' => $report['updated_at'] ?? $report['created_at'],
        'description' => 'Report cancelled',
        'icon' => 'fa-times-circle',
        'color' => 'danger'
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report #<?php echo $report_id; ?> Details - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .status-timeline {
            position: relative;
            padding-left: 30px;
        }
        .status-timeline::before {
            content: '';
            position: absolute;
            left: 10px;
            top: 10px;
            bottom: 10px;
            width: 2px;
            background: #e9ecef;
        }
        .timeline-item {
            position: relative;
            margin-bottom: 25px;
        }
        .timeline-icon {
            position: absolute;
            left: -30px;
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: white;
            border: 2px solid;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 2;
        }
        .detail-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            height: 100%;
        }
        .info-row {
            display: flex;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e9ecef;
        }
        .info-label {
            width: 140px;
            color: #6c757d;
            font-weight: 500;
        }
        .info-value {
            flex: 1;
            font-weight: 500;
        }
        .badge-hazard {
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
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
                    <h1 class="h2">Report Details #<?php echo $report_id; ?></h1>
                    <div>
                        <span class="badge bg-<?php echo getStatusBadgeClass($report['status']); ?> p-2 me-2">
                            <?php echo ucfirst($report['status']); ?>
                        </span>
                        <a href="my_reports.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> Back to Reports
                        </a>
                    </div>
                </div>

                <div class="row">
                    <!-- Left Column - Report Information -->
                    <div class="col-lg-8">
                        <!-- Report Details Card -->
                        <div class="detail-card mb-4">
                            <h5 class="mb-4"><i class="fas fa-info-circle text-success me-2"></i>Report Information</h5>
                            
                            <div class="info-row">
                                <div class="info-label">Report ID:</div>
                                <div class="info-value">#<?php echo $report['report_id']; ?></div>
                            </div>
                            
                            <div class="info-row">
                                <div class="info-label">Date Submitted:</div>
                                <div class="info-value"><?php echo formatDate($report['created_at']); ?></div>
                            </div>
                            
                            <div class="info-row">
                                <div class="info-label">Category:</div>
                                <div class="info-value">
                                    <?php echo htmlspecialchars($report['category_name']); ?>
                                    <span class="badge-hazard bg-<?php 
                                        echo $report['hazard_level'] == 'high' ? 'danger' : 
                                            ($report['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                    ?> text-white ms-2">
                                        <?php echo ucfirst($report['hazard_level']); ?> Hazard
                                    </span>
                                </div>
                            </div>
                            
                            <div class="info-row">
                                <div class="info-label">Quantity:</div>
                                <div class="info-value"><?php echo $report['formatted_quantity']; ?></div>
                            </div>
                            
                            <?php if ($report['description']): ?>
                            <div class="info-row">
                                <div class="info-label">Description:</div>
                                <div class="info-value"><?php echo nl2br(htmlspecialchars($report['description'])); ?></div>
                            </div>
                            <?php endif; ?>
                            
                            <div class="info-row">
                                <div class="info-label">Pickup Address:</div>
                                <div class="info-value"><?php echo nl2br(htmlspecialchars($report['pickup_address'])); ?></div>
                            </div>
                            
                            <?php if ($report['preferred_date']): ?>
                            <div class="info-row">
                                <div class="info-label">Preferred Date:</div>
                                <div class="info-value">
                                    <?php echo formatDate($report['preferred_date'], 'd M Y'); ?>
                                    <?php if ($report['preferred_time']): ?>
                                        at <?php echo $report['preferred_time']; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>

                        <!-- Collection Information -->
                        <?php if ($report['agent_name']): ?>
                        <div class="detail-card mb-4">
                            <h5 class="mb-4"><i class="fas fa-truck text-success me-2"></i>Collection Information</h5>
                            
                            <div class="info-row">
                                <div class="info-label">Assigned Agent:</div>
                                <div class="info-value">
                                    <?php echo htmlspecialchars($report['agent_name']); ?>
                                    <?php if ($report['agent_phone']): ?>
                                        <br><small class="text-muted">
                                            <i class="fas fa-phone me-1"></i> 
                                            <a href="tel:<?php echo $report['agent_phone']; ?>"><?php echo $report['agent_phone']; ?></a>
                                        </small>
                                    <?php endif; ?>
                                </div>
                            </div>
                            
                            <?php if ($report['scheduled_date']): ?>
                            <div class="info-row">
                                <div class="info-label">Scheduled Date:</div>
                                <div class="info-value">
                                    <?php echo formatDate($report['scheduled_date'], 'd M Y'); ?>
                                    <?php if ($report['scheduled_time']): ?>
                                        at <?php echo $report['scheduled_time']; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($report['completed_date']): ?>
                            <div class="info-row">
                                <div class="info-label">Collection Date:</div>
                                <div class="info-value"><?php echo formatDate($report['completed_date']); ?></div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($report['completion_notes']): ?>
                            <div class="info-row">
                                <div class="info-label">Collection Notes:</div>
                                <div class="info-value"><?php echo nl2br(htmlspecialchars($report['completion_notes'])); ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <!-- Processing Information -->
                        <?php if ($report['outcome_id']): ?>
                        <div class="detail-card mb-4">
                            <h5 class="mb-4"><i class="fas fa-recycle text-success me-2"></i>Processing Information</h5>
                            
                            <div class="info-row">
                                <div class="info-label">Processed By:</div>
                                <div class="info-value"><?php echo htmlspecialchars($report['recycler_name']); ?></div>
                            </div>
                            
                            <div class="info-row">
                                <div class="info-label">Processing Method:</div>
                                <div class="info-value">
                                    <span class="badge bg-<?php 
                                        echo $report['processing_method'] == 'recycled' ? 'success' : 
                                            ($report['processing_method'] == 'refurbished' ? 'info' : 
                                            ($report['processing_method'] == 'donated' ? 'primary' : 'warning')); 
                                    ?> p-2">
                                        <?php echo ucfirst($report['processing_method']); ?>
                                    </span>
                                </div>
                            </div>
                            
                            <div class="info-row">
                                <div class="info-label">Processed Date:</div>
                                <div class="info-value"><?php echo formatDate($report['processed_date']); ?></div>
                            </div>
                            
                            <?php if ($report['weight_processed']): ?>
                            <div class="info-row">
                                <div class="info-label">Weight Processed:</div>
                                <div class="info-value"><?php echo $report['weight_processed']; ?> kg</div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($report['recyclable_material']): ?>
                            <div class="info-row">
                                <div class="info-label">Recyclable Materials:</div>
                                <div class="info-value"><?php echo nl2br(htmlspecialchars($report['recyclable_material'])); ?></div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($report['hazardous_material']): ?>
                            <div class="info-row">
                                <div class="info-label">Hazardous Materials:</div>
                                <div class="info-value text-danger"><?php echo nl2br(htmlspecialchars($report['hazardous_material'])); ?></div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($report['certificate_number']): ?>
                            <div class="info-row">
                                <div class="info-label">Certificate:</div>
                                <div class="info-value">
                                    <span class="badge bg-success"><?php echo $report['certificate_number']; ?></span>
                                </div>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($report['processing_notes']): ?>
                            <div class="info-row">
                                <div class="info-label">Processing Notes:</div>
                                <div class="info-value"><?php echo nl2br(htmlspecialchars($report['processing_notes'])); ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Right Column - Status Timeline & Actions -->
                    <div class="col-lg-4">
                        <!-- Status Timeline -->
                        <div class="detail-card mb-4">
                            <h5 class="mb-4"><i class="fas fa-history text-success me-2"></i>Status Timeline</h5>
                            
                            <div class="status-timeline">
                                <?php foreach ($status_history as $index => $status): ?>
                                    <div class="timeline-item">
                                        <div class="timeline-icon border-<?php echo $status['color']; ?>">
                                            <i class="fas <?php echo $status['icon']; ?> text-<?php echo $status['color']; ?>"></i>
                                        </div>
                                        <div class="ms-4">
                                            <h6 class="mb-1"><?php echo ucfirst($status['status']); ?></h6>
                                            <p class="mb-1 small"><?php echo $status['description']; ?></p>
                                            <small class="text-muted"><?php echo formatDate($status['date']); ?></small>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <!-- Quick Actions -->
                        <div class="detail-card">
                            <h5 class="mb-4"><i class="fas fa-bolt text-success me-2"></i>Quick Actions</h5>
                            
                            <div class="d-grid gap-2">
                                <?php if ($report['agent_phone']): ?>
                                    <a href="tel:<?php echo $report['agent_phone']; ?>" class="btn btn-outline-primary">
                                        <i class="fas fa-phone me-2"></i> Call Agent
                                    </a>
                                <?php endif; ?>
                                
                                <?php if ($report['status'] == 'pending'): ?>
                                    <a href="edit_report.php?id=<?php echo $report['report_id']; ?>" class="btn btn-outline-warning">
                                        <i class="fas fa-edit me-2"></i> Edit Report
                                    </a>
                                    <a href="cancel_report.php?id=<?php echo $report['report_id']; ?>" class="btn btn-outline-danger" 
                                       onclick="return confirm('Are you sure you want to cancel this report?')">
                                        <i class="fas fa-times me-2"></i> Cancel Report
                                    </a>
                                <?php endif; ?>
                                
                                <?php if ($report['assignment_status'] == 'completed' && !$report['outcome_id']): ?>
                                    <a href="#" class="btn btn-outline-warning" onclick="alert('Processing in progress')">
                                        <i class="fas fa-hourglass-half me-2"></i> Processing in Progress
                                    </a>
                                <?php endif; ?>
                                
                                <?php if ($report['certificate_number']): ?>
                                    <a href="../recyclers/view_certificate.php?id=<?php echo $report['outcome_id']; ?>" class="btn btn-outline-success">
                                        <i class="fas fa-certificate me-2"></i> View Certificate
                                    </a>
                                <?php endif; ?>
                                
                                <a href="my_reports.php" class="btn btn-outline-secondary">
                                    <i class="fas fa-list me-2"></i> Back to Reports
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