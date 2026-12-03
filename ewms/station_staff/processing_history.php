<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'Processing History';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);
$db = getDB();

$station_id = $user['station_id'];

// Get processing history
$query = "
    SELECT 
        po.*,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        c.category_name,
        u.full_name as processed_by,
        u2.full_name as reporter_name,
        DATE(po.processed_date) as processed_date_only
    FROM processing_outcomes po
    JOIN assignments a ON po.assignment_id = a.assignment_id
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON po.recycler_id = u.user_id
    JOIN users u2 ON r.user_id = u2.user_id
    WHERE a.station_id = ?
    ORDER BY po.processed_date DESC
";

$stmt = $db->prepare($query);
$stmt->bind_param("i", $station_id);
$stmt->execute();
$history = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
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
            <?php include 'sidebar.php'; ?>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Processing History</h1>
                </div>

                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-history me-2"></i>All Processed Items</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($history)): ?>
                            <p class="text-muted text-center py-4">No processing history yet.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Category</th>
                                            <th>Method</th>
                                            <th>Weight</th>
                                            <th>Processed By</th>
                                            <th>From</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($history as $item): ?>
                                            <tr>
                                                <td><?php echo date('d M Y', strtotime($item['processed_date'])); ?></td>
                                                <td><?php echo htmlspecialchars($item['category_name']); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        echo $item['processing_method'] == 'recycled' ? 'success' : 
                                                            ($item['processing_method'] == 'refurbished' ? 'primary' : 'secondary'); 
                                                    ?>">
                                                        <?php echo ucfirst($item['processing_method']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo $item['weight_processed']; ?> kg</td>
                                                <td><?php echo htmlspecialchars($item['processed_by']); ?></td>
                                                <td><?php echo htmlspecialchars($item['reporter_name']); ?></td>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>