<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'Process Items';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);

// Check if user has permission to process items
if (!can('can_process_items', $position)) {
    header('Location: dashboard.php');
    exit();
}

$db = getDB();
$station_id = $user['station_id'];

// Get specific assignment if provided
$assignment_id = isset($_GET['assignment']) ? (int)$_GET['assignment'] : 0;

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'process_item') {
            $assignment_id = (int)$_POST['assignment_id'];
            $processing_method = sanitize($_POST['processing_method']);
            $weight_processed = (float)$_POST['weight_processed'];
            $recyclable_material = sanitize($_POST['recyclable_material'] ?? '');
            $hazardous_material = sanitize($_POST['hazardous_material'] ?? '');
            $certificate_number = sanitize($_POST['certificate_number'] ?? '');
            $notes = sanitize($_POST['notes'] ?? '');
            
            // Validate
            if (empty($processing_method) || $weight_processed <= 0) {
                $_SESSION['error'] = 'Please fill in all required fields.';
            } else {
                // Start transaction
                $db->begin_transaction();
                
                try {
                    // Insert processing outcome with correct columns
                    $insert = $db->prepare("
                        INSERT INTO processing_outcomes (assignment_id, recycler_id, processing_method, weight_processed, recyclable_material, hazardous_material, certificate_number, notes, processed_date)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
                    ");
                    $insert->bind_param("iisdssss", $assignment_id, $_SESSION['user_id'], $processing_method, $weight_processed, $recyclable_material, $hazardous_material, $certificate_number, $notes);
                    $insert->execute();
                    
                    // Update report status
                    $update = $db->prepare("
                        UPDATE e_waste_reports r
                        JOIN assignments a ON r.report_id = a.report_id
                        SET r.status = 'processed'
                        WHERE a.assignment_id = ?
                    ");
                    $update->bind_param("i", $assignment_id);
                    $update->execute();
                    
                    // Update assignment status
                    $update_assign = $db->prepare("UPDATE assignments SET status = 'completed', completed_date = NOW() WHERE assignment_id = ?");
                    $update_assign->bind_param("i", $assignment_id);
                    $update_assign->execute();
                    
                    $db->commit();
                    
                    logActivity($_SESSION['user_id'], 'ITEM_PROCESSED', "Processed item from assignment #$assignment_id");
                    
                    $_SESSION['success'] = "Item processed successfully.";
                    header("Location: process_items.php");
                    exit();
                    
                } catch (Exception $e) {
                    $db->rollback();
                    $_SESSION['error'] = "Failed to process item: " . $e->getMessage();
                    error_log("Processing error: " . $e->getMessage());
                }
            }
        }
    }
}

// Get items ready for processing
$pending_query = "
    SELECT 
        a.assignment_id,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        r.description,
        c.category_name,
        c.hazard_level,
        u.full_name as reporter_name,
        u.phone as reporter_phone,
        a.scheduled_date
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    WHERE a.station_id = ? AND a.status = 'completed' AND r.status = 'collected'
    ORDER BY a.scheduled_date ASC
";

$pending_stmt = $db->prepare($pending_query);
$pending_stmt->bind_param("i", $station_id);
$pending_stmt->execute();
$pending_items = $pending_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get processing history
$history_query = "
    SELECT 
        po.*,
        c.category_name,
        u.full_name as reporter_name,
        u2.full_name as recycler_name,
        DATE(po.processed_date) as processed_date_only
    FROM processing_outcomes po
    JOIN assignments a ON po.assignment_id = a.assignment_id
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    JOIN users u2 ON po.recycler_id = u2.user_id
    WHERE a.station_id = ?
    ORDER BY po.processed_date DESC
    LIMIT 20
";

$history_stmt = $db->prepare($history_query);
$history_stmt->bind_param("i", $station_id);
$history_stmt->execute();
$recent_processing = $history_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get specific item if assignment_id provided
$selected_item = null;
if ($assignment_id > 0) {
    foreach ($pending_items as $item) {
        if ($item['assignment_id'] == $assignment_id) {
            $selected_item = $item;
            break;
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
        .processing-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        .hazard-badge {
            padding: 3px 10px;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        .hazard-high {
            background: #dc3545;
            color: white;
        }
        .hazard-medium {
            background: #ffc107;
            color: #333;
        }
        .hazard-low {
            background: #28a745;
            color: white;
        }
        .item-detail {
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
                    <h1 class="h2">Process Items</h1>
                    <div>
                        <span class="badge bg-info p-2">Pending: <?php echo count($pending_items); ?></span>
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

                <div class="row">
                    <!-- Left Column - Pending Items -->
                    <div class="col-md-5">
                        <div class="processing-card">
                            <h5 class="mb-3"><i class="fas fa-clock text-warning me-2"></i>Items Awaiting Processing</h5>
                            
                            <?php if (empty($pending_items)): ?>
                                <p class="text-muted text-center py-4">No items pending processing.</p>
                            <?php else: ?>
                                <div class="list-group">
                                    <?php foreach ($pending_items as $item): ?>
                                        <a href="process_items.php?assignment=<?php echo $item['assignment_id']; ?>" 
                                           class="list-group-item list-group-item-action <?php echo $assignment_id == $item['assignment_id'] ? 'active' : ''; ?>">
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($item['category_name']); ?></h6>
                                                    <small>
                                                        <?php echo htmlspecialchars($item['reporter_name']); ?> | 
                                                        Qty: <?php echo $item['quantity'] . ' ' . $item['quantity_unit']; ?>
                                                    </small>
                                                </div>
                                                <span class="badge bg-<?php 
                                                    echo $item['hazard_level'] == 'high' ? 'danger' : 
                                                        ($item['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($item['hazard_level']); ?>
                                                </span>
                                            </div>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Recent Processing -->
                        <?php if (!empty($recent_processing)): ?>
                        <div class="processing-card mt-3">
                            <h5 class="mb-3"><i class="fas fa-history text-info me-2"></i>Recently Processed</h5>
                            <div class="small">
                                <?php foreach (array_slice($recent_processing, 0, 5) as $recent): ?>
                                    <div class="border-bottom pb-2 mb-2">
                                        <div class="d-flex justify-content-between">
                                            <strong><?php echo htmlspecialchars($recent['category_name']); ?></strong>
                                            <span class="badge bg-success"><?php echo ucfirst($recent['processing_method']); ?></span>
                                        </div>
                                        <small class="text-muted">
                                            <?php echo $recent['weight_processed']; ?> kg | 
                                            <?php echo formatDate($recent['processed_date'], 'd M Y'); ?>
                                        </small>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Right Column - Processing Form -->
                    <div class="col-md-7">
                        <?php if ($selected_item): ?>
                            <div class="processing-card">
                                <h5 class="mb-3"><i class="fas fa-cogs text-success me-2"></i>Process Item</h5>
                                
                                <!-- Item Details -->
                                <div class="item-detail">
                                    <div class="row">
                                        <div class="col-md-6">
                                            <small class="text-muted">Category</small>
                                            <p class="fw-bold"><?php echo htmlspecialchars($selected_item['category_name']); ?></p>
                                        </div>
                                        <div class="col-md-6">
                                            <small class="text-muted">Hazard Level</small>
                                            <p>
                                                <span class="hazard-badge bg-<?php 
                                                    echo $selected_item['hazard_level'] == 'high' ? 'danger' : 
                                                        ($selected_item['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($selected_item['hazard_level']); ?>
                                                </span>
                                            </p>
                                        </div>
                                        <div class="col-md-6">
                                            <small class="text-muted">Reporter</small>
                                            <p><?php echo htmlspecialchars($selected_item['reporter_name']); ?><br>
                                            <small><?php echo htmlspecialchars($selected_item['reporter_phone']); ?></small></p>
                                        </div>
                                        <div class="col-md-6">
                                            <small class="text-muted">Quantity</small>
                                            <p class="fw-bold"><?php echo $selected_item['quantity'] . ' ' . $selected_item['quantity_unit']; ?></p>
                                        </div>
                                        <?php if ($selected_item['description']): ?>
                                        <div class="col-12">
                                            <small class="text-muted">Description</small>
                                            <p><?php echo nl2br(htmlspecialchars($selected_item['description'])); ?></p>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <!-- Processing Form -->
                                <form method="POST">
                                    <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                    <input type="hidden" name="action" value="process_item">
                                    <input type="hidden" name="assignment_id" value="<?php echo $selected_item['assignment_id']; ?>">
                                    
                                    <div class="row g-3">
                                        <div class="col-md-6">
                                            <label class="form-label">Processing Method <span class="text-danger">*</span></label>
                                            <select name="processing_method" class="form-select" required>
                                                <option value="">Select Method</option>
                                                <option value="recycled">Recycle</option>
                                                <option value="refurbished">Refurbish</option>
                                                <option value="disposed">Dispose</option>
                                                <option value="donated">Donate</option>
                                            </select>
                                        </div>
                                        
                                        <div class="col-md-6">
                                            <label class="form-label">Weight Processed (kg) <span class="text-danger">*</span></label>
                                            <input type="number" step="0.01" name="weight_processed" class="form-control" required
                                                   value="<?php echo $selected_item['quantity']; ?>" min="0.01">
                                        </div>
                                        
                                        <div class="col-12">
                                            <label class="form-label">Recyclable Material</label>
                                            <input type="text" name="recyclable_material" class="form-control" 
                                                   placeholder="e.g., Copper, Plastic, Glass">
                                        </div>
                                        
                                        <div class="col-12">
                                            <label class="form-label">Hazardous Material</label>
                                            <input type="text" name="hazardous_material" class="form-control" 
                                                   placeholder="e.g., Lead, Mercury, Batteries">
                                        </div>
                                        
                                        <div class="col-12">
                                            <label class="form-label">Certificate Number</label>
                                            <input type="text" name="certificate_number" class="form-control" 
                                                   placeholder="Certificate number (if applicable)">
                                        </div>
                                        
                                        <div class="col-12">
                                            <label class="form-label">Processing Notes</label>
                                            <textarea name="notes" class="form-control" rows="3" 
                                                      placeholder="Any observations, serial numbers, or special handling notes..."></textarea>
                                        </div>
                                        
                                        <div class="col-12">
                                            <hr>
                                            <div class="d-flex justify-content-end gap-2">
                                                <a href="process_items.php" class="btn btn-outline-secondary">
                                                    Cancel
                                                </a>
                                                <button type="submit" class="btn btn-success">
                                                    <i class="fas fa-check-circle me-2"></i>Complete Processing
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </form>
                            </div>
                        <?php else: ?>
                            <div class="processing-card text-center py-5">
                                <img src="https://cdn-icons-png.flaticon.com/512/3004/3004454.png" alt="Select item" style="width: 150px; opacity: 0.5;">
                                <h5 class="mt-4">Select an item to process</h5>
                                <p class="text-muted">Choose an item from the list on the left to begin processing.</p>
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