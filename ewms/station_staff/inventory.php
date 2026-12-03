<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'Inventory Management';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);

// Check if user has permission to manage inventory
if (!can('can_manage_inventory', $position)) {
    header('Location: dashboard.php');
    exit();
}

$db = getDB();
$station_id = $user['station_id'];

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $action = $_POST['action'] ?? '';
        
        if ($action === 'add_stock' && can('can_manage_inventory', $position)) {
            $category_id = (int)$_POST['category_id'];
            $quantity = (float)$_POST['quantity'];
            $unit = sanitize($_POST['unit']);
            $notes = sanitize($_POST['notes']);
            
            $stmt = $db->prepare("
                INSERT INTO station_inventory (station_id, category_id, quantity, unit, notes, updated_by)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                quantity = quantity + VALUES(quantity),
                notes = CONCAT(notes, '\n', VALUES(notes)),
                updated_by = VALUES(updated_by),
                last_updated = NOW()
            ");
            $stmt->bind_param("iidssi", $station_id, $category_id, $quantity, $unit, $notes, $_SESSION['user_id']);
            
            if ($stmt->execute()) {
                $_SESSION['success'] = "Inventory updated successfully.";
                logActivity($_SESSION['user_id'], 'INVENTORY_UPDATE', "Added $quantity $unit to inventory");
            } else {
                $_SESSION['error'] = "Failed to update inventory.";
            }
        }
        
        if ($action === 'remove_stock' && can('can_manage_inventory', $position)) {
            $inventory_id = (int)$_POST['inventory_id'];
            $quantity = (float)$_POST['quantity'];
            $reason = sanitize($_POST['reason']);
            
            // Check current quantity
            $check = $db->prepare("SELECT quantity, category_id FROM station_inventory WHERE inventory_id = ? AND station_id = ?");
            $check->bind_param("ii", $inventory_id, $station_id);
            $check->execute();
            $current = $check->get_result()->fetch_assoc();
            
            if ($current && $current['quantity'] >= $quantity) {
                $new_quantity = $current['quantity'] - $quantity;
                
                if ($new_quantity > 0) {
                    $update = $db->prepare("UPDATE station_inventory SET quantity = ?, last_updated = NOW() WHERE inventory_id = ?");
                    $update->bind_param("di", $new_quantity, $inventory_id);
                    $update->execute();
                } else {
                    $delete = $db->prepare("DELETE FROM station_inventory WHERE inventory_id = ?");
                    $delete->bind_param("i", $inventory_id);
                    $delete->execute();
                }
                
                // Log the removal
                $log = $db->prepare("
                    INSERT INTO inventory_log (station_id, category_id, quantity, unit, action, reason, performed_by)
                    VALUES (?, ?, ?, ?, 'removed', ?, ?)
                ");
                $unit = $current['unit'] ?? 'kg';
                $log->bind_param("iidssi", $station_id, $current['category_id'], $quantity, $unit, $reason, $_SESSION['user_id']);
                $log->execute();
                
                $_SESSION['success'] = "Stock removed successfully.";
            } else {
                $_SESSION['error'] = "Insufficient stock.";
            }
        }
        
        header("Location: inventory.php");
        exit();
    }
}

// Get current inventory
$inventory = $db->prepare("
    SELECT 
        si.*,
        c.category_name,
        c.hazard_level,
        u.full_name as last_updated_by_name
    FROM station_inventory si
    JOIN categories c ON si.category_id = c.category_id
    LEFT JOIN users u ON si.updated_by = u.user_id
    WHERE si.station_id = ?
    ORDER BY c.category_name
");
$inventory->bind_param("i", $station_id);
$inventory->execute();
$items = $inventory->get_result()->fetch_all(MYSQLI_ASSOC);

// Get categories for dropdown
$categories = $db->query("SELECT category_id, category_name FROM categories ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);

// Get recent inventory logs
$logs = $db->prepare("
    SELECT 
        il.*,
        c.category_name,
        u.full_name as performed_by_name
    FROM inventory_log il
    JOIN categories c ON il.category_id = c.category_id
    LEFT JOIN users u ON il.performed_by = u.user_id
    WHERE il.station_id = ?
    ORDER BY il.created_at DESC
    LIMIT 20
");
$logs->bind_param("i", $station_id);
$logs->execute();
$recent_logs = $logs->get_result()->fetch_all(MYSQLI_ASSOC);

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
        .inventory-card {
            background: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 15px;
            border-left: 4px solid #1b8368;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .low-stock {
            border-left-color: #dc3545;
            background: #fff5f5;
        }
        .hazard-badge {
            font-size: 0.7rem;
            padding: 2px 8px;
            border-radius: 12px;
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
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <?php include 'sidebar.php'; ?>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Inventory Management</h1>
                    <div>
                        <button type="button" class="btn btn-primary-ewms" data-bs-toggle="modal" data-bs-target="#addStockModal">
                            <i class="fas fa-plus-circle me-2"></i>Add Stock
                        </button>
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

                <!-- Summary Cards -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="card text-white bg-primary">
                            <div class="card-body">
                                <h6 class="card-title">Total Items</h6>
                                <h2 class="mb-0"><?php echo count($items); ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card text-white bg-success">
                            <div class="card-body">
                                <h6 class="card-title">Total Quantity</h6>
                                <h2 class="mb-0">
                                    <?php 
                                    $total = 0;
                                    foreach ($items as $item) {
                                        $total += $item['quantity'];
                                    }
                                    echo round($total);
                                    ?> kg
                                </h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card text-white bg-warning">
                            <div class="card-body">
                                <h6 class="card-title">Categories</h6>
                                <h2 class="mb-0"><?php echo count($items); ?></h2>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Current Inventory -->
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-boxes me-2"></i>Current Inventory</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($items)): ?>
                            <p class="text-muted text-center py-4">No inventory items found.</p>
                        <?php else: ?>
                            <div class="row">
                                <?php foreach ($items as $item): ?>
                                    <div class="col-md-4">
                                        <div class="inventory-card <?php echo $item['quantity'] < 10 ? 'low-stock' : ''; ?>">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <h6 class="mb-0"><?php echo htmlspecialchars($item['category_name']); ?></h6>
                                                <span class="badge bg-<?php 
                                                    echo $item['hazard_level'] == 'high' ? 'danger' : 
                                                        ($item['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($item['hazard_level']); ?>
                                                </span>
                                            </div>
                                            <h3><?php echo $item['quantity']; ?> <small class="text-muted"><?php echo $item['unit']; ?></small></h3>
                                            <?php if ($item['quantity'] < 10): ?>
                                                <p class="text-danger small mb-2">
                                                    <i class="fas fa-exclamation-triangle"></i> Low Stock
                                                </p>
                                            <?php endif; ?>
                                            <?php if ($item['notes']): ?>
                                                <p class="small text-muted mb-2"><?php echo nl2br(htmlspecialchars($item['notes'])); ?></p>
                                            <?php endif; ?>
                                            <p class="small text-muted mb-0">
                                                Last updated: <?php echo formatDate($item['last_updated'], 'd M Y'); ?>
                                            </p>
                                            <button class="btn btn-sm btn-outline-danger mt-2" 
                                                    onclick="removeStock(<?php echo $item['inventory_id']; ?>, '<?php echo htmlspecialchars($item['category_name']); ?>', <?php echo $item['quantity']; ?>)">
                                                <i class="fas fa-minus-circle"></i> Remove Stock
                                            </button>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Recent Activity -->
                <?php if (!empty($recent_logs)): ?>
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0"><i class="fas fa-history me-2"></i>Recent Inventory Activity</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Item</th>
                                        <th>Action</th>
                                        <th>Quantity</th>
                                        <th>Reason/Notes</th>
                                        <th>By</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_logs as $log): ?>
                                        <tr>
                                            <td><?php echo formatDate($log['created_at'], 'd M Y H:i'); ?></td>
                                            <td><?php echo htmlspecialchars($log['category_name']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php echo $log['action'] == 'added' ? 'success' : 'danger'; ?>">
                                                    <?php echo ucfirst($log['action']); ?>
                                                </span>
                                            </td>
                                            <td><?php echo $log['quantity'] . ' ' . $log['unit']; ?></td>
                                            <td><?php echo htmlspecialchars($log['reason'] ?? '-'); ?></td>
                                            <td><?php echo htmlspecialchars($log['performed_by_name'] ?? 'System'); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <!-- Add Stock Modal -->
    <div class="modal fade" id="addStockModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add Stock</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action" value="add_stock">
                        
                        <div class="mb-3">
                            <label class="form-label">Category <span class="text-danger">*</span></label>
                            <select name="category_id" class="form-select" required>
                                <option value="">Select Category</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo $cat['category_id']; ?>">
                                        <?php echo htmlspecialchars($cat['category_name']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Quantity <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" name="quantity" class="form-control" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Unit</label>
                                    <select name="unit" class="form-select">
                                        <option value="kg">Kilograms (kg)</option>
                                        <option value="pcs">Pieces (pcs)</option>
                                        <option value="liters">Liters (L)</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" class="form-control" rows="2" placeholder="Additional information..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">
                            <i class="fas fa-save me-2"></i>Add Stock
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Remove Stock Modal -->
    <div class="modal fade" id="removeStockModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-minus-circle me-2"></i>Remove Stock</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="action" value="remove_stock">
                        <input type="hidden" name="inventory_id" id="remove_inventory_id">
                        
                        <p>Remove stock from <strong id="remove_item_name"></strong></p>
                        
                        <div class="mb-3">
                            <label class="form-label">Quantity to Remove <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" name="quantity" class="form-control" id="remove_quantity" max="" required>
                            <small class="text-muted">Max available: <span id="max_quantity"></span></small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Reason for Removal <span class="text-danger">*</span></label>
                            <select name="reason" class="form-select" required>
                                <option value="">Select Reason</option>
                                <option value="processed">Processed/Recycled</option>
                                <option value="damaged">Damaged/Unusable</option>
                                <option value="transferred">Transferred to another station</option>
                                <option value="sold">Sold/Disposed</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger">
                            <i class="fas fa-minus-circle me-2"></i>Remove Stock
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function removeStock(inventoryId, itemName, maxQuantity) {
            document.getElementById('remove_inventory_id').value = inventoryId;
            document.getElementById('remove_item_name').textContent = itemName;
            document.getElementById('remove_quantity').max = maxQuantity;
            document.getElementById('max_quantity').textContent = maxQuantity;
            new bootstrap.Modal(document.getElementById('removeStockModal')).show();
        }
    </script>
</body>
</html>