<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'Station Staff Dashboard';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);
$db = getDB();

// Get station details where the staff works
$stmt = $db->prepare("
    SELECT rs.* 
    FROM recycling_stations rs
    WHERE rs.station_id = ?
");
$stmt->bind_param("i", $user['station_id']);
$stmt->execute();
$station = $stmt->get_result()->fetch_assoc();

// Total reports assigned to this station
$reports_count = $db->query("
    SELECT COUNT(*) as total 
    FROM e_waste_reports r
    LEFT JOIN assignments a ON r.report_id = a.report_id
    WHERE r.status = 'processed' AND a.assignment_id IS NOT NULL
")->fetch_assoc()['total'];

// Items currently at station (collected but not processed)
$pending_count = $db->query("
    SELECT COUNT(*) as total 
    FROM e_waste_reports r
    JOIN assignments a ON r.report_id = a.report_id
    WHERE a.status = 'completed' AND r.status = 'collected'
")->fetch_assoc()['total'];

// Get recent items processed
$recent_items = $db->query("
    SELECT 
        po.*,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        c.category_name,
        u.full_name as processed_by,
        DATE(po.processed_date) as processed_date_only
    FROM processing_outcomes po
    JOIN assignments a ON po.assignment_id = a.assignment_id
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON po.recycler_id = u.user_id
    ORDER BY po.processed_date DESC
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

// Get other staff at this station
$other_staff = $db->prepare("
    SELECT user_id, full_name, position, employee_id, phone, email
    FROM users
    WHERE station_id = ? AND user_id != ? AND user_type = 'station_staff'
    ORDER BY position, full_name
");
$other_staff->bind_param("ii", $user['station_id'], $_SESSION['user_id']);
$other_staff->execute();
$colleagues = $other_staff->get_result()->fetch_all(MYSQLI_ASSOC);

// Get current page for active sidebar
$current_page = basename($_SERVER['PHP_SELF']);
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
        .position-icon {
            margin-right: 5px;
        }
        .manager-badge {
            background-color: gold;
            color: #333;
        }
        .sidebar .nav-link {
            color: rgba(255,255,255,.8);
            padding: 0.5rem 1rem;
            margin: 0.2rem 0;
        }
        .sidebar .nav-link:hover {
            color: #fff;
            background: rgba(255,255,255,.1);
        }
        .sidebar .nav-link.active {
            color: #fff;
            background: rgba(255,255,255,.2);
            border-left: 3px solid #1b8368;
        }
        .badge-counter {
            background: #dc3545;
            color: white;
            border-radius: 10px;
            padding: 2px 8px;
            font-size: 0.75rem;
            margin-left: 5px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-dark sidebar" style="min-height: 100vh;">
                <div class="position-sticky pt-3">
                    <div class="text-center text-white mb-4">
                        <h5><?php echo APP_NAME; ?></h5>
                        <small>Welcome, <?php echo htmlspecialchars($user['full_name']); ?></small>
                        <?php if (isset($user['position']) && !empty($user['position'])): ?>
                            <br>
                            <small class="text-muted">
                                <?php 
                                $pos_icon = 'fas fa-user';
                                if ($position == 'station_manager') $pos_icon = 'fas fa-crown text-warning';
                                else if ($position == 'supervisor') $pos_icon = 'fas fa-clipboard-list text-info';
                                else if ($position == 'technician') $pos_icon = 'fas fa-tools text-primary';
                                else if ($position == 'receptionist') $pos_icon = 'fas fa-phone-alt text-success';
                                else if ($position == 'driver') $pos_icon = 'fas fa-truck text-danger';
                                ?>
                                <i class="<?php echo $pos_icon; ?> position-icon"></i>
                                <?php echo ucfirst(str_replace('_', ' ', $user['position'])); ?>
                            </small>
                        <?php endif; ?>
                    </div>
                    
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        
                        <?php if (can('can_view_all_reports', $position)): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'all_reports.php' ? 'active' : ''; ?>" href="all_reports.php">
                                <i class="fas fa-file-alt me-2"></i>All Reports
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'incoming_items.php' ? 'active' : ''; ?>" href="incoming_items.php">
                                <i class="fas fa-truck me-2"></i>Incoming Items
                                <?php if ($pending_count > 0): ?>
                                    <span class="badge-counter float-end"><?php echo $pending_count; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'processing_history.php' ? 'active' : ''; ?>" href="processing_history.php">
                                <i class="fas fa-history me-2"></i>Processing History
                            </a>
                        </li>
                        
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'station_overview.php' ? 'active' : ''; ?>" href="station_overview.php">
                                <i class="fas fa-building me-2"></i>Station Overview
                            </a>
                        </li>
                        
                        <?php if (can('can_manage_staff', $position)): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'staff_management.php' ? 'active' : ''; ?>" href="staff_management.php">
                                <i class="fas fa-users me-2"></i>Staff Management
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <?php if (can('can_manage_inventory', $position)): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'inventory.php' ? 'active' : ''; ?>" href="inventory.php">
                                <i class="fas fa-boxes me-2"></i>Inventory
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <?php if (can('can_generate_reports', $position)): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'reports.php' ? 'active' : ''; ?>" href="reports.php">
                                <i class="fas fa-chart-bar me-2"></i>Reports
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <?php if (can('can_register_dropoffs', $position)): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'register_dropoff.php' ? 'active' : ''; ?>" href="register_dropoff.php">
                                <i class="fas fa-plus-circle me-2"></i>Register Drop-off
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <?php if (can('can_process_items', $position)): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'process_items.php' ? 'active' : ''; ?>" href="process_items.php">
                                <i class="fas fa-cogs me-2"></i>Process Items
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <?php if (can('can_view_assigned_pickups', $position)): ?>
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'my_pickups.php' ? 'active' : ''; ?>" href="my_pickups.php">
                                <i class="fas fa-truck me-2"></i>My Pickups
                            </a>
                        </li>
                        <?php endif; ?>
                        
                        <li class="nav-item">
                            <a class="nav-link <?php echo $current_page == 'profile.php' ? 'active' : ''; ?>" href="../profile.php">
                                <i class="fas fa-user me-2"></i>Profile
                            </a>
                        </li>
                        
                        <li class="nav-item">
                            <a class="nav-link" href="../logout.php">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a>
                        </li>
                    </ul>
                    
                    <!-- Station Info Footer in Sidebar -->
                    <div class="text-center text-white-50 small mt-4 p-3">
                        <hr class="bg-secondary">
                        <i class="fas fa-map-marker-alt me-1"></i>
                        <?php echo htmlspecialchars($station['station_name'] ?? 'Your Station'); ?><br>
                        <small><?php echo htmlspecialchars($station['city'] ?? ''); ?></small>
                    </div>
                </div>
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Station Staff Dashboard</h1>
                    <div>
                        <span class="badge bg-info p-2">Employee ID: <?php echo htmlspecialchars($user['employee_id'] ?? 'Not assigned'); ?></span>
                        <?php if ($position == 'station_manager'): ?>
                            <span class="badge bg-warning text-dark p-2 ms-2"><i class="fas fa-crown"></i> Manager</span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Station Info Banner with Role Icon -->
                <div class="alert alert-success mb-4">
                    <i class="fas fa-building me-2"></i>
                    <strong>Station:</strong> <?php echo htmlspecialchars($station['station_name'] ?? 'Unknown Station'); ?> | 
                    <strong>Location:</strong> <?php echo htmlspecialchars($station['address'] ?? 'N/A'); ?> |
                    <strong>Role:</strong> 
                    <?php 
                    $pos_icon = 'fas fa-user';
                    if ($position == 'station_manager') $pos_icon = 'fas fa-crown';
                    else if ($position == 'supervisor') $pos_icon = 'fas fa-clipboard-list';
                    else if ($position == 'technician') $pos_icon = 'fas fa-tools';
                    else if ($position == 'receptionist') $pos_icon = 'fas fa-phone-alt';
                    else if ($position == 'driver') $pos_icon = 'fas fa-truck';
                    
                    $position_display = isset($user['position']) ? ucfirst(str_replace('_', ' ', $user['position'])) : 'Staff';
                    echo "<i class='$pos_icon me-1'></i> $position_display";
                    ?>
                </div>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card text-white bg-primary">
                            <div class="card-body">
                                <h6 class="card-title">Total Processed</h6>
                                <h2 class="mb-0"><?php echo $reports_count; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-warning">
                            <div class="card-body">
                                <h6 class="card-title">Pending Items</h6>
                                <h2 class="mb-0"><?php echo $pending_count; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-info">
                            <div class="card-body">
                                <h6 class="card-title">Staff Members</h6>
                                <h2 class="mb-0"><?php echo count($colleagues) + 1; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-success">
                            <div class="card-body">
                                <h6 class="card-title">Hire Date</h6>
                                <h2 class="mb-0"><?php echo formatDate($user['hire_date'] ?? $user['created_at'], 'd M Y'); ?></h2>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Actions based on permissions -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-bolt me-2"></i>Quick Actions</h5>
                            </div>
                            <div class="card-body">
                                <?php if (can('can_register_dropoffs', $position)): ?>
                                    <a href="register_dropoff.php" class="btn btn-primary me-2 mb-2">
                                        <i class="fas fa-plus"></i> Register Drop-off
                                    </a>
                                <?php endif; ?>
                                
                                <?php if (can('can_process_items', $position)): ?>
                                    <a href="process_items.php" class="btn btn-info me-2 mb-2">
                                        <i class="fas fa-cogs"></i> Process Items
                                    </a>
                                <?php endif; ?>
                                
                                <?php if (can('can_view_assigned_pickups', $position)): ?>
                                    <a href="my_pickups.php" class="btn btn-warning me-2 mb-2">
                                        <i class="fas fa-truck"></i> My Pickups
                                    </a>
                                <?php endif; ?>
                                
                                <?php if (can('can_manage_staff', $position)): ?>
                                    <a href="staff_management.php" class="btn btn-danger me-2 mb-2">
                                        <i class="fas fa-users-cog"></i> Manage Staff
                                    </a>
                                <?php endif; ?>
                                
                                <?php if (can('can_generate_reports', $position)): ?>
                                    <a href="reports.php" class="btn btn-secondary me-2 mb-2">
                                        <i class="fas fa-chart-bar"></i> Generate Reports
                                    </a>
                                <?php endif; ?>
                                
                                <?php if (can('can_manage_inventory', $position)): ?>
                                    <a href="inventory.php" class="btn btn-dark me-2 mb-2">
                                        <i class="fas fa-boxes"></i> Manage Inventory
                                    </a>
                                <?php endif; ?>
                                
                                <a href="incoming_items.php" class="btn btn-outline-primary me-2 mb-2">
                                    <i class="fas fa-eye"></i> View Incoming
                                </a>
                                <a href="processing_history.php" class="btn btn-outline-info me-2 mb-2">
                                    <i class="fas fa-history"></i> History
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Activity -->
                <div class="row">
                    <div class="col-md-6">
                        <div class="card mb-4">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Recent Processing</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($recent_items)): ?>
                                    <p class="text-muted text-center py-3">No processing activity yet.</p>
                                <?php else: ?>
                                    <div class="list-group">
                                        <?php foreach ($recent_items as $item): ?>
                                            <div class="list-group-item">
                                                <div class="d-flex justify-content-between">
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($item['category_name']); ?></h6>
                                                    <small class="text-muted"><?php echo formatDate($item['processed_date'], 'd M Y'); ?></small>
                                                </div>
                                                <p class="mb-1">
                                                    <strong>Method:</strong> <?php echo ucfirst($item['processing_method']); ?> |
                                                    <strong>Weight:</strong> <?php echo $item['weight_processed']; ?> kg
                                                </p>
                                                <small class="text-muted">Processed by: <?php echo htmlspecialchars($item['processed_by']); ?></small>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="card mb-4">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0"><i class="fas fa-users me-2"></i>Team Members</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($colleagues)): ?>
                                    <p class="text-muted text-center py-3">You are the only staff member at this station.</p>
                                <?php else: ?>
                                    <div class="list-group">
                                        <?php foreach ($colleagues as $staff): ?>
                                            <div class="list-group-item">
                                                <div class="d-flex justify-content-between">
                                                    <h6 class="mb-1">
                                                        <?php 
                                                        $staff_pos = $staff['position'] ?? 'staff';
                                                        $staff_icon = 'fas fa-user';
                                                        if ($staff_pos == 'station_manager') $staff_icon = 'fas fa-crown text-warning';
                                                        else if ($staff_pos == 'supervisor') $staff_icon = 'fas fa-clipboard-list text-info';
                                                        else if ($staff_pos == 'technician') $staff_icon = 'fas fa-tools text-primary';
                                                        else if ($staff_pos == 'receptionist') $staff_icon = 'fas fa-phone-alt text-success';
                                                        else if ($staff_pos == 'driver') $staff_icon = 'fas fa-truck text-danger';
                                                        ?>
                                                        <i class="<?php echo $staff_icon; ?> me-1"></i>
                                                        <?php echo htmlspecialchars($staff['full_name']); ?>
                                                    </h6>
                                                    <small class="badge bg-info">
                                                        <?php echo isset($staff['position']) ? ucfirst(str_replace('_', ' ', $staff['position'])) : 'Staff'; ?>
                                                    </small>
                                                </div>
                                                <p class="mb-1 small">
                                                    <i class="fas fa-envelope me-1"></i> <?php echo htmlspecialchars($staff['email']); ?><br>
                                                    <i class="fas fa-phone me-1"></i> <?php echo htmlspecialchars($staff['phone'] ?? 'N/A'); ?>
                                                </p>
                                                <?php if ($staff['employee_id']): ?>
                                                    <small class="text-muted">ID: <?php echo htmlspecialchars($staff['employee_id']); ?></small>
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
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