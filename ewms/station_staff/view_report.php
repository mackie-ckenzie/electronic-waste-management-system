<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'View Report';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);
$db = getDB();
$station_id = $user['station_id'];

// Check if report ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: all_reports.php');
    exit();
}

$report_id = (int)$_GET['id'];

// Get report details - only if it belongs to this station
$stmt = $db->prepare("
    SELECT 
        r.*,
        u.full_name as reporter_name,
        u.email as reporter_email,
        u.phone as reporter_phone,
        u.address as reporter_address,
        c.category_name,
        c.hazard_level
    FROM e_waste_reports r
    JOIN users u ON r.user_id = u.user_id
    JOIN categories c ON r.category_id = c.category_id
    WHERE r.report_id = ? AND r.station_id = ?
");
$stmt->bind_param("ii", $report_id, $station_id);
$stmt->execute();
$report = $stmt->get_result()->fetch_assoc();

if (!$report) {
    header('Location: all_reports.php');
    exit();
}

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
        .detail-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        .status-badge {
            font-size: 1rem;
            padding: 8px 20px;
        }
        .info-row {
            padding: 10px 0;
            border-bottom: 1px solid #e9ecef;
        }
        .info-row:last-child {
            border-bottom: none;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <?php include 'sidebar.php'; ?>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Report Details</h1>
                    <div>
                        <a href="all_reports.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left me-2"></i>Back to Reports
                        </a>
                    </div>
                </div>

                <!-- Report Header -->
                <div class="detail-card">
                    <div class="row">
                        <div class="col-md-8">
                            <h3>Report #<?php echo $report['report_id']; ?></h3>
                            <p class="text-muted">Created: <?php echo formatDate($report['created_at'], 'd M Y, h:i A'); ?></p>
                        </div>
                        <div class="col-md-4 text-md-end">
                            <span class="badge bg-<?php echo getStatusBadgeClass($report['status']); ?> status-badge">
                                <?php echo ucfirst($report['status']); ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- Reporter Information -->
                    <div class="col-md-6">
                        <div class="detail-card">
                            <h5><i class="fas fa-user text-success me-2"></i>Reporter Information</h5>
                            <div class="info-row">
                                <strong>Name:</strong> <?php echo htmlspecialchars($report['reporter_name']); ?>
                            </div>
                            <div class="info-row">
                                <strong>Email:</strong> <?php echo htmlspecialchars($report['reporter_email']); ?>
                            </div>
                            <div class="info-row">
                                <strong>Phone:</strong> <?php echo htmlspecialchars($report['reporter_phone']); ?>
                            </div>
                            <div class="info-row">
                                <strong>Address:</strong> <?php echo htmlspecialchars($report['reporter_address'] ?: 'Not provided'); ?>
                            </div>
                        </div>
                    </div>

                    <!-- Item Information -->
                    <div class="col-md-6">
                        <div class="detail-card">
                            <h5><i class="fas fa-recycle text-success me-2"></i>Item Information</h5>
                            <div class="info-row">
                                <strong>Category:</strong> <?php echo htmlspecialchars($report['category_name']); ?>
                            </div>
                            <div class="info-row">
                                <strong>Hazard Level:</strong> 
                                <span class="badge bg-<?php 
                                    echo $report['hazard_level'] == 'high' ? 'danger' : 
                                        ($report['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                ?>">
                                    <?php echo ucfirst($report['hazard_level']); ?>
                                </span>
                            </div>
                            <div class="info-row">
                                <strong>Quantity:</strong> <?php echo $report['quantity'] . ' ' . $report['quantity_unit']; ?>
                            </div>
                            <?php if ($report['description']): ?>
                            <div class="info-row">
                                <strong>Description:</strong><br>
                                <?php echo nl2br(htmlspecialchars($report['description'])); ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Pickup Information -->
                <div class="detail-card">
                    <h5><i class="fas fa-truck text-success me-2"></i>Pickup Information</h5>
                    <div class="row">
                        <div class="col-md-6">
                            <div class="info-row">
                                <strong>Pickup Address:</strong><br>
                                <?php echo nl2br(htmlspecialchars($report['pickup_address'])); ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="info-row">
                                <strong>Preferred Date:</strong><br>
                                <?php echo $report['preferred_date'] ? date('d M Y', strtotime($report['preferred_date'])) : 'Not specified'; ?>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="info-row">
                                <strong>Preferred Time:</strong><br>
                                <?php echo $report['preferred_time'] ? date('h:i A', strtotime($report['preferred_time'])) : 'Not specified'; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="detail-card">
                    <div class="d-flex gap-2">
                        <?php if ($report['status'] == 'pending' && can('can_assign_tasks', $position)): ?>
                            <a href="assign_pickup.php?id=<?php echo $report['report_id']; ?>" class="btn btn-primary-ewms">
                                <i class="fas fa-tasks me-2"></i>Assign Pickup
                            </a>
                        <?php endif; ?>
                        
                        <?php if ($report['status'] == 'collected' && can('can_process_items', $position)): ?>
                            <a href="process_items.php?assignment=<?php echo $report['report_id']; ?>" class="btn btn-info">
                                <i class="fas fa-cogs me-2"></i>Process Item
                            </a>
                        <?php endif; ?>
                        
                        <a href="all_reports.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left me-2"></i>Back
                        </a>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>