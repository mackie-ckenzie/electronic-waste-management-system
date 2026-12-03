<?php
require_once '../includes/functions.php';
requireRole('agent');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: my_assignments.php');
    exit();
}

$assignment_id = (int)$_GET['id'];
$db = getDB();
$user = getUserById($_SESSION['user_id']);

// Get assignment details
$stmt = $db->prepare("
    SELECT 
        a.*,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        r.description,
        r.pickup_address,
        r.preferred_date,
        r.preferred_time,
        r.created_at as report_date,
        c.category_id,
        c.category_name,
        c.hazard_level,
        c.description as category_description,
        u.user_id as reporter_id,
        u.full_name as reporter_name,
        u.email as reporter_email,
        u.phone as reporter_phone,
        u.address as reporter_address,
        adm.full_name as assigned_by_name,
        DATEDIFF(NOW(), a.assigned_date) as days_since_assigned,
        TIMESTAMPDIFF(HOUR, a.assigned_date, NOW()) as hours_since_assigned,
        po.outcome_id,
        po.processing_method,
        po.weight_processed,
        po.recyclable_material,
        po.hazardous_material,
        po.certificate_number,
        po.processed_date,
        recycler.full_name as recycler_name
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    JOIN users adm ON a.assigned_by = adm.user_id
    LEFT JOIN processing_outcomes po ON a.assignment_id = po.assignment_id
    LEFT JOIN users recycler ON po.recycler_id = recycler.user_id
    WHERE a.assignment_id = ? AND a.agent_id = ?
");
$stmt->bind_param("ii", $assignment_id, $_SESSION['user_id']);
$stmt->execute();
$assignment = $stmt->get_result()->fetch_assoc();

if (!$assignment) {
    header('Location: my_assignments.php');
    exit();
}

// Get status history (simulated - you might want to add a status_history table)
$status_history = [];
$status_history[] = [
    'status' => 'assigned',
    'date' => $assignment['assigned_date'],
    'note' => 'Assignment created and assigned to you'
];

if ($assignment['status'] == 'in_progress' || $assignment['status'] == 'completed' || $assignment['status'] == 'failed') {
    $status_history[] = [
        'status' => 'in_progress',
        'date' => $assignment['assigned_date'], // You'd have actual date in real implementation
        'note' => 'Collection started'
    ];
}

if ($assignment['status'] == 'completed' || $assignment['status'] == 'failed') {
    $status_history[] = [
        'status' => $assignment['status'],
        'date' => $assignment['completed_date'],
        'note' => $assignment['completion_notes']
    ];
}

// Get similar assignments from same reporter
$similar = $db->prepare("
    SELECT 
        a.assignment_id,
        a.status,
        a.completed_date,
        c.category_name,
        r.quantity,
        r.quantity_unit
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    WHERE a.agent_id = ? AND r.user_id = ? AND a.assignment_id != ?
    ORDER BY a.assigned_date DESC
    LIMIT 5
");
$similar->bind_param("iii", $_SESSION['user_id'], $assignment['reporter_id'], $assignment_id);
$similar->execute();
$similar_assignments = $similar->get_result()->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Assignment #<?php echo $assignment_id; ?> - <?php echo APP_NAME; ?></title>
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
                    <h1 class="h2">Assignment Details #<?php echo $assignment_id; ?></h1>
                    <div>
                        <span class="badge bg-<?php echo getStatusBadgeClass($assignment['status']); ?> p-2 me-2">
                            <?php echo ucfirst($assignment['status']); ?>
                        </span>
                        <a href="my_assignments.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> Back
                        </a>
                    </div>
                </div>

                <div class="row">
                    <!-- Main Details Column -->
                    <div class="col-md-8">
                        <!-- Assignment Info Card -->
                        <div class="card mb-4">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Assignment Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <table class="table table-borderless">
                                            <tr>
                                                <th width="40%">Assignment ID:</th>
                                                <td><strong>#<?php echo $assignment['assignment_id']; ?></strong></td>
                                            </tr>
                                            <tr>
                                                <th>Report ID:</th>
                                                <td>#<?php echo $assignment['report_id']; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Assigned Date:</th>
                                                <td><?php echo formatDate($assignment['assigned_date']); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Assigned By:</th>
                                                <td><?php echo htmlspecialchars($assignment['assigned_by_name']); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Scheduled Date:</th>
                                                <td>
                                                    <?php 
                                                    if ($assignment['scheduled_date']) {
                                                        echo formatDate($assignment['scheduled_date'], 'd M Y');
                                                        if ($assignment['scheduled_time']) {
                                                            echo ' at ' . $assignment['scheduled_time'];
                                                        }
                                                    } else {
                                                        echo 'Not scheduled';
                                                    }
                                                    ?>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="col-md-6">
                                        <table class="table table-borderless">
                                            <tr>
                                                <th width="40%">Category:</th>
                                                <td>
                                                    <strong><?php echo htmlspecialchars($assignment['category_name']); ?></strong>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th>Hazard Level:</th>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        echo $assignment['hazard_level'] == 'high' ? 'danger' : 
                                                            ($assignment['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                    ?> p-2">
                                                        <?php echo ucfirst($assignment['hazard_level']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th>Quantity:</th>
                                                <td><?php echo $assignment['quantity'] . ' ' . $assignment['quantity_unit']; ?></td>
                                            </tr>
                                            <tr>
                                                <th>Time Elapsed:</th>
                                                <td>
                                                    <?php echo $assignment['days_since_assigned']; ?> days 
                                                    (<?php echo $assignment['hours_since_assigned']; ?> hours)
                                                </td>
                                            </tr>
                                            <?php if ($assignment['completed_date']): ?>
                                            <tr>
                                                <th>Completed Date:</th>
                                                <td><?php echo formatDate($assignment['completed_date']); ?></td>
                                            </tr>
                                            <?php endif; ?>
                                        </table>
                                    </div>
                                </div>
                                
                                <?php if ($assignment['description']): ?>
                                <div class="mt-3">
                                    <h6>Item Description:</h6>
                                    <p class="bg-light p-3 rounded"><?php echo nl2br(htmlspecialchars($assignment['description'])); ?></p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <!-- Reporter Info Card -->
                        <div class="card mb-4">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-user me-2"></i>Reporter Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <table class="table table-borderless">
                                            <tr>
                                                <th width="30%">Name:</th>
                                                <td><strong><?php echo htmlspecialchars($assignment['reporter_name']); ?></strong></td>
                                            </tr>
                                            <tr>
                                                <th>Phone:</th>
                                                <td>
                                                    <a href="tel:<?php echo $assignment['reporter_phone']; ?>" class="btn btn-sm btn-outline-primary">
                                                        <i class="fas fa-phone"></i> <?php echo $assignment['reporter_phone']; ?>
                                                    </a>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th>Email:</th>
                                                <td>
                                                    <a href="mailto:<?php echo $assignment['reporter_email']; ?>">
                                                        <?php echo $assignment['reporter_email']; ?>
                                                    </a>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Address:</h6>
                                        <p class="bg-light p-2 rounded">
                                            <?php echo nl2br(htmlspecialchars($assignment['reporter_address'] ?: 'No address provided')); ?>
                                        </p>
                                        
                                        <h6 class="mt-3">Pickup Address:</h6>
                                        <p class="bg-light p-2 rounded">
                                            <?php echo nl2br(htmlspecialchars($assignment['pickup_address'])); ?>
                                        </p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Status History Card -->
                        <div class="card mb-4">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-history me-2"></i>Status History</h5>
                            </div>
                            <div class="card-body">
                                <div class="timeline">
                                    <?php foreach ($status_history as $index => $history): ?>
                                        <div class="d-flex mb-3">
                                            <div class="me-3">
                                                <span class="badge bg-<?php 
                                                    echo $history['status'] == 'completed' ? 'success' : 
                                                        ($history['status'] == 'failed' ? 'danger' : 
                                                        ($history['status'] == 'in_progress' ? 'info' : 'secondary')); 
                                                ?> p-2" style="width: 100px;">
                                                    <?php echo ucfirst($history['status']); ?>
                                                </span>
                                            </div>
                                            <div class="flex-grow-1">
                                                <strong><?php echo formatDate($history['date']); ?></strong>
                                                <?php if ($history['note']): ?>
                                                    <p class="mb-0 text-muted"><?php echo nl2br(htmlspecialchars($history['note'])); ?></p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <?php if ($index < count($status_history) - 1): ?>
                                            <hr class="my-2">
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Notes Section -->
                        <?php if ($assignment['completion_notes']): ?>
                        <div class="card mb-4" id="notes">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0"><i class="fas fa-sticky-note me-2"></i>Collection Notes</h5>
                            </div>
                            <div class="card-body">
                                <p><?php echo nl2br(htmlspecialchars($assignment['completion_notes'])); ?></p>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Processing Information -->
                        <?php if ($assignment['outcome_id']): ?>
                        <div class="card mb-4">
                            <div class="card-header bg-secondary text-white">
                                <h5 class="mb-0"><i class="fas fa-recycle me-2"></i>Processing Information</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <table class="table table-borderless">
                                            <tr>
                                                <th>Processed By:</th>
                                                <td><?php echo htmlspecialchars($assignment['recycler_name']); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Processing Method:</th>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        echo $assignment['processing_method'] == 'recycled' ? 'success' : 
                                                            ($assignment['processing_method'] == 'refurbished' ? 'info' : 
                                                            ($assignment['processing_method'] == 'donated' ? 'primary' : 'warning')); 
                                                    ?>">
                                                        <?php echo ucfirst($assignment['processing_method']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th>Weight:</th>
                                                <td><?php echo $assignment['weight_processed'] ? $assignment['weight_processed'] . ' kg' : '-'; ?></td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="col-md-6">
                                        <table class="table table-borderless">
                                            <tr>
                                                <th>Certificate #:</th>
                                                <td>
                                                    <?php if ($assignment['certificate_number']): ?>
                                                        <a href="../recyclers/view_certificate.php?id=<?php echo $assignment['outcome_id']; ?>">
                                                            <?php echo $assignment['certificate_number']; ?>
                                                        </a>
                                                    <?php else: ?>
                                                        Not issued
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th>Processed Date:</th>
                                                <td><?php echo $assignment['processed_date'] ? formatDate($assignment['processed_date']) : '-'; ?></td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>
                                
                                <?php if ($assignment['recyclable_material']): ?>
                                <div class="mt-2">
                                    <h6>Recyclable Materials:</h6>
                                    <p><?php echo nl2br(htmlspecialchars($assignment['recyclable_material'])); ?></p>
                                </div>
                                <?php endif; ?>
                                
                                <?php if ($assignment['hazardous_material']): ?>
                                <div class="mt-2">
                                    <h6>Hazardous Materials:</h6>
                                    <p class="text-danger"><?php echo nl2br(htmlspecialchars($assignment['hazardous_material'])); ?></p>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Sidebar Column -->
                    <div class="col-md-4">
                        <!-- Quick Actions -->
                        <div class="card mb-4">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0"><i class="fas fa-bolt me-2"></i>Quick Actions</h5>
                            </div>
                            <div class="card-body">
                                <div class="d-grid gap-2">
                                    <?php if ($assignment['status'] != 'completed' && $assignment['status'] != 'failed'): ?>
                                        <a href="update_status.php?id=<?php echo $assignment['assignment_id']; ?>" 
                                           class="btn btn-success">
                                            <i class="fas fa-edit"></i> Update Status
                                        </a>
                                    <?php endif; ?>
                                    
                                    <a href="tel:<?php echo $assignment['reporter_phone']; ?>" class="btn btn-primary">
                                        <i class="fas fa-phone"></i> Call Reporter
                                    </a>
                                    
                                    <a href="https://maps.google.com/?q=<?php echo urlencode($assignment['pickup_address']); ?>" 
                                       target="_blank" class="btn btn-info text-white">
                                        <i class="fas fa-map-marker-alt"></i> Open in Maps
                                    </a>
                                    
                                    <?php if (!$assignment['outcome_id'] && $assignment['status'] == 'completed'): ?>
                                        <a href="../recyclers/record_outcome.php?assignment_id=<?php echo $assignment['assignment_id']; ?>" 
                                           class="btn btn-warning">
                                            <i class="fas fa-recycle"></i> Track Processing
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <!-- Similar Assignments -->
                        <?php if (!empty($similar_assignments)): ?>
                        <div class="card mb-4">
                            <div class="card-header bg-secondary text-white">
                                <h5 class="mb-0"><i class="fas fa-history me-2"></i>Previous Collections</h5>
                                <small>Same reporter</small>
                            </div>
                            <div class="card-body">
                                <div class="list-group">
                                    <?php foreach ($similar_assignments as $similar): ?>
                                        <a href="view_assignment.php?id=<?php echo $similar['assignment_id']; ?>" 
                                           class="list-group-item list-group-item-action">
                                            <div class="d-flex w-100 justify-content-between">
                                                <h6 class="mb-1"><?php echo $similar['category_name']; ?></h6>
                                                <small class="text-muted"><?php echo $similar['quantity'] . ' ' . $similar['quantity_unit']; ?></small>
                                            </div>
                                            <p class="mb-1">
                                                <span class="badge bg-<?php echo getStatusBadgeClass($similar['status']); ?>">
                                                    <?php echo ucfirst($similar['status']); ?>
                                                </span>
                                            </p>
                                            <small class="text-muted">
                                                <?php echo $similar['completed_date'] ? 'Completed: ' . formatDate($similar['completed_date'], 'd M Y') : ''; ?>
                                            </small>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>

                        <!-- Hazard Information -->
                        <div class="card">
                            <div class="card-header bg-<?php 
                                echo $assignment['hazard_level'] == 'high' ? 'danger' : 
                                    ($assignment['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                            ?> text-white">
                                <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2"></i>Safety Information</h5>
                            </div>
                            <div class="card-body">
                                <?php if ($assignment['hazard_level'] == 'high'): ?>
                                    <div class="alert alert-danger">
                                        <strong>HIGH HAZARD MATERIAL</strong>
                                        <p class="mb-0 mt-2">Requires special handling and protective equipment. Follow safety protocols.</p>
                                    </div>
                                    <ul class="mb-0">
                                        <li>Wear protective gloves</li>
                                        <li>Use proper ventilation</li>
                                        <li>Avoid breaking or damaging items</li>
                                        <li>Keep away from children and pets</li>
                                        <li>Notify recycler about hazardous content</li>
                                    </ul>
                                <?php elseif ($assignment['hazard_level'] == 'medium'): ?>
                                    <div class="alert alert-warning">
                                        <strong>MEDIUM HAZARD</strong>
                                        <p class="mb-0 mt-2">Contains some hazardous components. Handle with care.</p>
                                    </div>
                                    <ul class="mb-0">
                                        <li>Handle with care</li>
                                        <li>Avoid exposure to elements</li>
                                        <li>Keep separate from regular waste</li>
                                    </ul>
                                <?php else: ?>
                                    <div class="alert alert-success">
                                        <strong>LOW HAZARD</strong>
                                        <p class="mb-0 mt-2">Minimal risk. Standard handling procedures apply.</p>
                                    </div>
                                    <ul class="mb-0">
                                        <li>Package securely for transport</li>
                                        <li>Keep dry and clean</li>
                                        <li>Standard collection procedures</li>
                                    </ul>
                                <?php endif; ?>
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