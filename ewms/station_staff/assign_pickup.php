<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'Assign Pickup';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);

// Check if user has permission to assign tasks
if (!can('can_assign_tasks', $position)) {
    header('Location: dashboard.php');
    exit();
}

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
    SELECT r.*, u.full_name as reporter_name, u.phone as reporter_phone, u.address as reporter_address, c.category_name
    FROM e_waste_reports r
    JOIN users u ON r.user_id = u.user_id
    JOIN categories c ON r.category_id = c.category_id
    WHERE r.report_id = ? AND r.station_id = ? AND r.status = 'pending'
");
$stmt->bind_param("ii", $report_id, $station_id);
$stmt->execute();
$report = $stmt->get_result()->fetch_assoc();

if (!$report) {
    $_SESSION['error'] = "Report not found or already assigned.";
    header('Location: all_reports.php');
    exit();
}

// Get available agents for this station
$agents = $db->prepare("
    SELECT user_id, full_name, phone, email
    FROM users
    WHERE user_type = 'agent' AND is_active = 1
    ORDER BY full_name
");
$agents->execute();
$available_agents = $agents->get_result()->fetch_all(MYSQLI_ASSOC);

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $agent_id = (int)$_POST['agent_id'];
        $scheduled_date = sanitize($_POST['scheduled_date']);
        $scheduled_time = sanitize($_POST['scheduled_time']);
        
        if (empty($agent_id) || empty($scheduled_date)) {
            $_SESSION['error'] = 'Please select an agent and scheduled date.';
        } else {
            $insert = $db->prepare("
                INSERT INTO assignments (report_id, agent_id, assigned_by, assigned_date, scheduled_date, scheduled_time, status)
                VALUES (?, ?, ?, NOW(), ?, ?, 'pending')
            ");
            $insert->bind_param("iiiss", $report_id, $agent_id, $_SESSION['user_id'], $scheduled_date, $scheduled_time);
            
            if ($insert->execute()) {
                // Update report status
                $update = $db->prepare("UPDATE e_waste_reports SET status = 'assigned' WHERE report_id = ?");
                $update->bind_param("i", $report_id);
                $update->execute();
                
                logActivity($_SESSION['user_id'], 'ASSIGN_PICKUP', "Assigned report #$report_id to agent ID: $agent_id");
                $_SESSION['success'] = "Pickup assigned successfully.";
                header("Location: view_report.php?id=$report_id");
                exit();
            } else {
                $_SESSION['error'] = "Failed to assign pickup: " . $db->error;
            }
        }
    }
}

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
        .info-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <?php include 'sidebar.php'; ?>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Assign Pickup</h1>
                    <div>
                        <a href="view_report.php?id=<?php echo $report_id; ?>" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left me-2"></i>Back
                        </a>
                    </div>
                </div>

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

                <!-- Report Summary -->
                <div class="info-card">
                    <h5 class="mb-3">Report #<?php echo $report['report_id']; ?></h5>
                    <div class="row">
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Category:</strong> <?php echo htmlspecialchars($report['category_name']); ?></p>
                            <p class="mb-1"><strong>Quantity:</strong> <?php echo $report['quantity'] . ' ' . $report['quantity_unit']; ?></p>
                        </div>
                        <div class="col-md-6">
                            <p class="mb-1"><strong>Reporter:</strong> <?php echo htmlspecialchars($report['reporter_name']); ?></p>
                            <p class="mb-1"><strong>Phone:</strong> <?php echo htmlspecialchars($report['reporter_phone']); ?></p>
                        </div>
                        <div class="col-12">
                            <p class="mb-1"><strong>Pickup Address:</strong> <?php echo htmlspecialchars($report['pickup_address']); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Assignment Form -->
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-tasks me-2"></i>Assign Collection Agent</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <div class="mb-3">
                                <label class="form-label">Select Agent <span class="text-danger">*</span></label>
                                <select name="agent_id" class="form-select" required>
                                    <option value="">Choose an agent...</option>
                                    <?php foreach ($available_agents as $agent): ?>
                                        <option value="<?php echo $agent['user_id']; ?>">
                                            <?php echo htmlspecialchars($agent['full_name']); ?> 
                                            (<?php echo htmlspecialchars($agent['phone']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if (empty($available_agents)): ?>
                                    <small class="text-danger">No agents available. Please add agents first.</small>
                                <?php endif; ?>
                            </div>
                            
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Scheduled Date <span class="text-danger">*</span></label>
                                        <input type="date" name="scheduled_date" class="form-control" 
                                               min="<?php echo date('Y-m-d'); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="mb-3">
                                        <label class="form-label">Scheduled Time</label>
                                        <input type="time" name="scheduled_time" class="form-control" value="10:00">
                                    </div>
                                </div>
                            </div>
                            
                            <hr>
                            
                            <div class="d-flex justify-content-end gap-2">
                                <a href="view_report.php?id=<?php echo $report_id; ?>" class="btn btn-outline-secondary">Cancel</a>
                                <button type="submit" class="btn btn-success" <?php echo empty($available_agents) ? 'disabled' : ''; ?>>
                                    <i class="fas fa-check-circle me-2"></i>Assign Pickup
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>