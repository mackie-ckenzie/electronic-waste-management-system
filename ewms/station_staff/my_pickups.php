<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'My Pickups';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);

// Check if user has permission to view assigned pickups
if (!can('can_view_assigned_pickups', $position)) {
    header('Location: dashboard.php');
    exit();
}

$db = getDB();
$station_id = $user['station_id'];

// Handle status updates
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $assignment_id = (int)$_POST['assignment_id'];
        $new_status = sanitize($_POST['new_status']);
        
        // Verify this assignment belongs to this station
        $check = $db->prepare("SELECT assignment_id FROM assignments WHERE assignment_id = ? AND station_id = ?");
        $check->bind_param("ii", $assignment_id, $station_id);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $update = $db->prepare("UPDATE assignments SET status = ? WHERE assignment_id = ?");
            $update->bind_param("si", $new_status, $assignment_id);
            
            if ($update->execute()) {
                if ($new_status == 'in_progress') {
                    // Started pickup
                    logActivity($_SESSION['user_id'], 'PICKUP_STARTED', "Started pickup #$assignment_id");
                    $_SESSION['success'] = "Pickup marked as in progress.";
                } elseif ($new_status == 'completed') {
                    // Completed pickup
                    $db->query("
                        UPDATE e_waste_reports r 
                        JOIN assignments a ON r.report_id = a.report_id 
                        SET r.status = 'collected' 
                        WHERE a.assignment_id = $assignment_id
                    ");
                    logActivity($_SESSION['user_id'], 'PICKUP_COMPLETED', "Completed pickup #$assignment_id");
                    $_SESSION['success'] = "Pickup completed successfully.";
                }
            } else {
                $_SESSION['error'] = "Failed to update status.";
            }
        } else {
            $_SESSION['error'] = "Invalid assignment.";
        }
        
        header("Location: my_pickups.php");
        exit();
    }
}

// Get all pickups for this station - REMOVED a.collection_notes, FIXED r.address to r.pickup_address
$query = "
    SELECT 
        a.assignment_id,
        a.assigned_date,
        a.scheduled_date,
        a.scheduled_time,
        a.status as assignment_status,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        r.description,
        r.pickup_address,
        r.status as report_status,
        c.category_name,
        c.hazard_level,
        u.full_name as reporter_name,
        u.phone as reporter_phone,
        u.email as reporter_email,
        ag.full_name as assigned_agent_name,
        ag.phone as agent_phone
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    LEFT JOIN users ag ON a.agent_id = ag.user_id
    WHERE a.station_id = ?
    ORDER BY 
        CASE a.status
            WHEN 'pending' THEN 1
            WHEN 'in_progress' THEN 2
            WHEN 'completed' THEN 3
            ELSE 4
        END,
        a.scheduled_date ASC
";

$stmt = $db->prepare($query);
$stmt->bind_param("i", $station_id);
$stmt->execute();
$all_pickups = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Separate by status
$assigned_pickups = array_filter($all_pickups, function($p) { return $p['assignment_status'] == 'pending'; });
$in_progress_pickups = array_filter($all_pickups, function($p) { return $p['assignment_status'] == 'in_progress'; });
$completed_pickups = array_filter($all_pickups, function($p) { return $p['assignment_status'] == 'completed'; });

$csrf_token = generateCSRFToken();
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
        .pickup-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            border-left: 4px solid #1b8368;
        }
        .pickup-card.assigned {
            border-left-color: #ffc107;
        }
        .pickup-card.in-progress {
            border-left-color: #17a2b8;
        }
        .pickup-card.completed {
            border-left-color: #28a745;
            opacity: 0.8;
        }
        .hazard-badge {
            font-size: 0.7rem;
            padding: 2px 8px;
            border-radius: 12px;
        }
        .map-link {
            color: #1b8368;
            text-decoration: none;
        }
        .map-link:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <?php include 'sidebar.php'; ?>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">My Pickups</h1>
                    <div>
                        <span class="badge bg-warning p-2">Pending: <?php echo count($assigned_pickups); ?></span>
                        <span class="badge bg-info p-2 ms-2">In Progress: <?php echo count($in_progress_pickups); ?></span>
                    </div>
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

                <!-- Pending Pickups -->
                <?php if (!empty($assigned_pickups)): ?>
                <div class="mb-4">
                    <h5 class="mb-3"><i class="fas fa-clock text-warning me-2"></i>Pending Pickups (<?php echo count($assigned_pickups); ?>)</h5>
                    <?php foreach ($assigned_pickups as $pickup): ?>
                        <div class="pickup-card assigned">
                            <div class="row">
                                <div class="col-md-8">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h6 class="mb-0"><?php echo htmlspecialchars($pickup['category_name']); ?></h6>
                                        <span class="badge bg-<?php 
                                            echo $pickup['hazard_level'] == 'high' ? 'danger' : 
                                                ($pickup['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                        ?> hazard-badge">
                                            <?php echo ucfirst($pickup['hazard_level']); ?>
                                        </span>
                                    </div>
                                    
                                    <p class="mb-1">
                                        <strong>Reporter:</strong> <?php echo htmlspecialchars($pickup['reporter_name']); ?><br>
                                        <small class="text-muted">
                                            <i class="fas fa-phone me-1"></i> <?php echo htmlspecialchars($pickup['reporter_phone']); ?>
                                            <?php if ($pickup['reporter_email']): ?>
                                                | <i class="fas fa-envelope me-1"></i> <?php echo htmlspecialchars($pickup['reporter_email']); ?>
                                            <?php endif; ?>
                                        </small>
                                    </p>
                                    
                                    <p class="mb-1">
                                        <i class="fas fa-map-marker-alt text-success me-1"></i>
                                        <a href="https://maps.google.com/?q=<?php echo urlencode($pickup['pickup_address']); ?>" 
                                           target="_blank" class="map-link">
                                            <?php echo htmlspecialchars($pickup['pickup_address']); ?>
                                        </a>
                                    </p>
                                    
                                    <p class="mb-1">
                                        <strong>Quantity:</strong> <?php echo $pickup['quantity'] . ' ' . $pickup['quantity_unit']; ?><br>
                                        <strong>Scheduled:</strong> <?php echo date('d M Y', strtotime($pickup['scheduled_date'])); ?>
                                        <?php if ($pickup['scheduled_time']): ?>
                                            at <?php echo date('h:i A', strtotime($pickup['scheduled_time'])); ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                
                                <div class="col-md-4 text-md-end">
                                    <span class="badge bg-warning mb-2">Pending</span>
                                    
                                    <form method="POST" class="mt-2">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                        <input type="hidden" name="assignment_id" value="<?php echo $pickup['assignment_id']; ?>">
                                        <input type="hidden" name="new_status" value="in_progress">
                                        <input type="hidden" name="update_status" value="1">
                                        
                                        <button type="submit" class="btn btn-sm btn-primary-ewms w-100"
                                                onclick="return confirm('Start this pickup?')">
                                            <i class="fas fa-play me-1"></i> Start Pickup
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- In Progress Pickups -->
                <?php if (!empty($in_progress_pickups)): ?>
                <div class="mb-4">
                    <h5 class="mb-3"><i class="fas fa-spinner text-info me-2"></i>In Progress (<?php echo count($in_progress_pickups); ?>)</h5>
                    <?php foreach ($in_progress_pickups as $pickup): ?>
                        <div class="pickup-card in-progress">
                            <div class="row">
                                <div class="col-md-8">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h6 class="mb-0"><?php echo htmlspecialchars($pickup['category_name']); ?></h6>
                                        <span class="badge bg-<?php 
                                            echo $pickup['hazard_level'] == 'high' ? 'danger' : 
                                                ($pickup['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                        ?> hazard-badge">
                                            <?php echo ucfirst($pickup['hazard_level']); ?>
                                        </span>
                                    </div>
                                    
                                    <p class="mb-1">
                                        <strong>Reporter:</strong> <?php echo htmlspecialchars($pickup['reporter_name']); ?><br>
                                        <small class="text-muted">
                                            <i class="fas fa-phone me-1"></i> <?php echo htmlspecialchars($pickup['reporter_phone']); ?>
                                        </small>
                                    </p>
                                    
                                    <p class="mb-1">
                                        <i class="fas fa-map-marker-alt text-success me-1"></i>
                                        <?php echo htmlspecialchars($pickup['pickup_address']); ?>
                                    </p>
                                    
                                    <?php if ($pickup['assigned_agent_name']): ?>
                                        <p class="small text-muted mb-0">
                                            <i class="fas fa-user me-1"></i> Agent: <?php echo htmlspecialchars($pickup['assigned_agent_name']); ?>
                                            <?php if ($pickup['agent_phone']): ?>
                                                | <i class="fas fa-phone me-1"></i> <?php echo htmlspecialchars($pickup['agent_phone']); ?>
                                            <?php endif; ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="col-md-4 text-md-end">
                                    <span class="badge bg-info mb-2">In Progress</span>
                                    
                                    <form method="POST" class="mt-2">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                        <input type="hidden" name="assignment_id" value="<?php echo $pickup['assignment_id']; ?>">
                                        <input type="hidden" name="new_status" value="completed">
                                        <input type="hidden" name="update_status" value="1">
                                        
                                        <button type="submit" class="btn btn-sm btn-success w-100"
                                                onclick="return confirm('Mark this pickup as completed?')">
                                            <i class="fas fa-check me-1"></i> Complete
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <!-- Completed Pickups -->
                <?php if (!empty($completed_pickups)): ?>
                <div>
                    <h5 class="mb-3"><i class="fas fa-check-circle text-success me-2"></i>Completed (<?php echo count($completed_pickups); ?>)</h5>
                    <div class="row">
                        <?php foreach ($completed_pickups as $pickup): ?>
                            <div class="col-md-6">
                                <div class="pickup-card completed">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <h6 class="mb-0"><?php echo htmlspecialchars($pickup['category_name']); ?></h6>
                                        <span class="badge bg-success">Completed</span>
                                    </div>
                                    
                                    <p class="mb-1 small">
                                        <strong>Reporter:</strong> <?php echo htmlspecialchars($pickup['reporter_name']); ?><br>
                                        <strong>Completed:</strong> <?php echo date('d M Y', strtotime($pickup['scheduled_date'])); ?>
                                    </p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <!-- No Pickups -->
                <?php if (empty($all_pickups)): ?>
                    <div class="text-center py-5">
                        <img src="https://cdn-icons-png.flaticon.com/512/7486/7486754.png" alt="No pickups" style="width: 150px; opacity: 0.5;">
                        <h5 class="mt-4">No pickups assigned</h5>
                        <p class="text-muted">When pickups are assigned to your station, they will appear here.</p>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>