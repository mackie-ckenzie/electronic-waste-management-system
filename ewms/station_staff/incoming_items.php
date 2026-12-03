<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'Incoming Items';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);
$db = getDB();

// Check if user has station_id
if (!isset($user['station_id']) || empty($user['station_id'])) {
    die("
        <div style='padding: 20px; text-align: center; margin-top: 50px;'>
            <h2>Station Not Assigned</h2>
            <p>You are not assigned to any station. Please contact the administrator.</p>
            <a href='dashboard.php' class='btn btn-primary'>Back to Dashboard</a>
        </div>
    ");
}

$station_id = $user['station_id'];

// First, check if collection_notes column exists
$check_column = $db->query("SHOW COLUMNS FROM assignments LIKE 'collection_notes'");
$collection_notes_exists = $check_column && $check_column->num_rows > 0;

// Build query based on existing columns - REMOVED collection_notes
$query = "
    SELECT 
        r.*,
        u.full_name as reporter_name,
        u.phone as reporter_phone,
        c.category_name,
        a.assignment_id,
        a.assigned_date,
        a.scheduled_date,
        a.status as assignment_status
    FROM e_waste_reports r
    JOIN users u ON r.user_id = u.user_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN assignments a ON r.report_id = a.report_id
    WHERE a.station_id = ? AND r.status IN ('assigned', 'collected')
    ORDER BY a.scheduled_date ASC, r.created_at DESC
";

$stmt = $db->prepare($query);
if (!$stmt) {
    die("Query preparation failed: " . $db->error);
}

$stmt->bind_param("i", $station_id);
$stmt->execute();
$incoming_items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Handle status update (for drivers/technicians)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (can('can_update_pickup_status', $position) || can('can_process_items', $position)) {
        $assignment_id = $_POST['assignment_id'];
        $new_status = $_POST['new_status'];
        
        $update = $db->prepare("UPDATE assignments SET status = ? WHERE assignment_id = ?");
        $update->bind_param("si", $new_status, $assignment_id);
        
        if ($update->execute()) {
            // Update report status if needed
            if ($new_status == 'completed') {
                $db->query("
                    UPDATE e_waste_reports r 
                    JOIN assignments a ON r.report_id = a.report_id 
                    SET r.status = 'collected' 
                    WHERE a.assignment_id = $assignment_id
                ");
            }
            $_SESSION['success'] = "Status updated successfully";
        } else {
            $_SESSION['error'] = "Failed to update status";
        }
        
        header("Location: incoming_items.php");
        exit;
    }
}

// Define variables for sidebar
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
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include 'sidebar.php'; ?>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Incoming Items</h1>
                </div>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success"><?php echo $_SESSION['success']; unset($_SESSION['success']); ?></div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger"><?php echo $_SESSION['error']; unset($_SESSION['error']); ?></div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-truck me-2"></i>Scheduled Collections</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($incoming_items)): ?>
                            <p class="text-muted text-center py-4">No incoming items scheduled.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Category</th>
                                            <th>Reporter</th>
                                            <th>Quantity</th>
                                            <th>Scheduled Date</th>
                                            <th>Status</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($incoming_items as $item): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($item['category_name']); ?></td>
                                                <td>
                                                    <?php echo htmlspecialchars($item['reporter_name']); ?><br>
                                                    <small><?php echo htmlspecialchars($item['reporter_phone']); ?></small>
                                                </td>
                                                <td><?php echo $item['quantity'] . ' ' . $item['quantity_unit']; ?></td>
                                                <td><?php echo date('d M Y', strtotime($item['scheduled_date'])); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        echo $item['status'] == 'collected' ? 'success' : 
                                                            ($item['status'] == 'assigned' ? 'warning' : 'secondary'); 
                                                    ?>">
                                                        <?php echo ucfirst($item['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <a href="view_item.php?id=<?php echo $item['report_id']; ?>" 
                                                       class="btn btn-sm btn-info">
                                                        <i class="fas fa-eye"></i> View
                                                    </a>
                                                    
                                                    <?php if ($item['status'] == 'assigned' && can('can_update_pickup_status', $position)): ?>
                                                        <button class="btn btn-sm btn-success" 
                                                                onclick="updateStatus(<?php echo $item['assignment_id']; ?>, 'completed')">
                                                            <i class="fas fa-check"></i> Mark Collected
                                                        </button>
                                                    <?php endif; ?>
                                                    
                                                    <?php if ($item['status'] == 'collected' && can('can_process_items', $position)): ?>
                                                        <a href="process_items.php?assignment=<?php echo $item['assignment_id']; ?>" 
                                                           class="btn btn-sm btn-primary">
                                                            <i class="fas fa-cogs"></i> Process
                                                        </a>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Status Update Form (hidden) -->
    <form id="statusForm" method="POST" style="display: none;">
        <input type="hidden" name="update_status" value="1">
        <input type="hidden" name="assignment_id" id="assignment_id">
        <input type="hidden" name="new_status" id="new_status">
    </form>

    <script>
    function updateStatus(assignmentId, status) {
        if (confirm('Are you sure you want to mark this as ' + status + '?')) {
            document.getElementById('assignment_id').value = assignmentId;
            document.getElementById('new_status').value = status;
            document.getElementById('statusForm').submit();
        }
    }
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>