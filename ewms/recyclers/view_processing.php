<?php
require_once '../includes/functions.php';
requireRole('recycler');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: processing_history.php');
    exit();
}

$outcome_id = (int)$_GET['id'];
$db = getDB();
$user = getUserById($_SESSION['user_id']);

// Get processing outcome details
$stmt = $db->prepare("
    SELECT 
        po.*,
        a.assignment_id,
        a.completed_date as collection_date,
        a.completion_notes as collection_notes,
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
    JOIN users u ON a.agent_id = u.user_id
    JOIN users reporter ON r.user_id = reporter.user_id
    WHERE po.outcome_id = ? AND po.recycler_id = ?
");
$stmt->bind_param("ii", $outcome_id, $_SESSION['user_id']);
$stmt->execute();
$outcome = $stmt->get_result()->fetch_assoc();

if (!$outcome) {
    header('Location: processing_history.php');
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Processing Outcome #<?php echo $outcome_id; ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-dark sidebar">
                <!-- ... sidebar content ... -->
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Processing Outcome #<?php echo $outcome_id; ?></h1>
                    <div>
                        <a href="processing_history.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> Back to History
                        </a>
                    </div>
                </div>

                <div class="alert alert-success">
                    <i class="fas fa-check-circle me-2"></i>
                    Processing outcome recorded successfully!
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="card mb-4">
                            <div class="card-header bg-primary text-white">
                                <h5 class="mb-0">Processing Details</h5>
                            </div>
                            <div class="card-body">
                                <table class="table table-borderless">
                                    <tr>
                                        <th>Outcome ID:</th>
                                        <td><strong>#<?php echo $outcome['outcome_id']; ?></strong></td>
                                    </tr>
                                    <tr>
                                        <th>Processing Method:</th>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $outcome['processing_method'] == 'recycled' ? 'success' : 
                                                    ($outcome['processing_method'] == 'refurbished' ? 'info' : 
                                                    ($outcome['processing_method'] == 'donated' ? 'primary' : 'warning')); 
                                            ?> p-2">
                                                <?php echo ucfirst($outcome['processing_method']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th>Processed Date:</th>
                                        <td><?php echo formatDate($outcome['processed_date']); ?></td>
                                    </tr>
                                    <?php if ($outcome['weight_processed']): ?>
                                    <tr>
                                        <th>Weight Processed:</th>
                                        <td><strong><?php echo $outcome['weight_processed']; ?> kg</strong></td>
                                    </tr>
                                    <?php endif; ?>
                                    <?php if ($outcome['certificate_number']): ?>
                                    <tr>
                                        <th>Certificate Number:</th>
                                        <td>
                                            <span class="badge bg-success"><?php echo $outcome['certificate_number']; ?></span>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="card mb-4">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">Original Item Details</h5>
                            </div>
                            <div class="card-body">
                                <table class="table table-borderless">
                                    <tr>
                                        <th>Category:</th>
                                        <td><?php echo htmlspecialchars($outcome['category_name']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Quantity:</th>
                                        <td><?php echo $outcome['formatted_quantity']; ?></td>
                                    </tr>
                                    <tr>
                                        <th>Hazard Level:</th>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $outcome['hazard_level'] == 'high' ? 'danger' : 
                                                    ($outcome['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                            ?>">
                                                <?php echo ucfirst($outcome['hazard_level']); ?>
                                            </span>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th>Collected By:</th>
                                        <td><?php echo htmlspecialchars($outcome['collector_name']); ?></td>
                                    </tr>
                                    <tr>
                                        <th>Collection Date:</th>
                                        <td><?php echo formatDate($outcome['collection_date']); ?></td>
                                    </tr>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Materials Recovered -->
                <?php if ($outcome['recyclable_material'] || $outcome['hazardous_material']): ?>
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0">Materials</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <?php if ($outcome['recyclable_material']): ?>
                            <div class="col-md-6">
                                <h6>Recyclable Materials</h6>
                                <p><?php echo nl2br(htmlspecialchars($outcome['recyclable_material'])); ?></p>
                            </div>
                            <?php endif; ?>
                            <?php if ($outcome['hazardous_material']): ?>
                            <div class="col-md-6">
                                <h6 class="text-danger">Hazardous Materials</h6>
                                <p class="text-danger"><?php echo nl2br(htmlspecialchars($outcome['hazardous_material'])); ?></p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Notes -->
                <?php if ($outcome['notes']): ?>
                <div class="card mb-4">
                    <div class="card-header bg-secondary text-white">
                        <h5 class="mb-0">Additional Notes</h5>
                    </div>
                    <div class="card-body">
                        <p><?php echo nl2br(htmlspecialchars($outcome['notes'])); ?></p>
                    </div>
                </div>
                <?php endif; ?>

                <div class="text-center mt-4">
                    <a href="processing_history.php" class="btn btn-primary">View All Processing History</a>
                    <a href="certificates.php" class="btn btn-outline-success">Manage Certificates</a>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>