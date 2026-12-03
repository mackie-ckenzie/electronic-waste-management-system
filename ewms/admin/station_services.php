<?php
require_once '../includes/functions.php';
requireRole('admin');

if (!isset($_GET['station_id']) || !is_numeric($_GET['station_id'])) {
    header('Location: manage_stations.php');
    exit();
}

$station_id = (int)$_GET['station_id'];
$db = getDB();

// Get station details
$station = $db->prepare("SELECT station_name FROM recycling_stations WHERE station_id = ?");
$station->bind_param("i", $station_id);
$station->execute();
$station_name = $station->get_result()->fetch_assoc()['station_name'];

// Handle toggle service acceptance
if (isset($_GET['toggle']) && is_numeric($_GET['toggle'])) {
    $service_id = (int)$_GET['toggle'];
    
    // Get current status
    $status = $db->prepare("SELECT accepts FROM station_services WHERE service_id = ?");
    $status->bind_param("i", $service_id);
    $status->execute();
    $current = $status->get_result()->fetch_assoc()['accepts'];
    
    // Toggle status
    $new_status = $current ? 0 : 1;
    $update = $db->prepare("UPDATE station_services SET accepts = ? WHERE service_id = ?");
    $update->bind_param("ii", $new_status, $service_id);
    $update->execute();
    
    $_SESSION['success'] = "Service updated successfully!";
    header("Location: station_services.php?station_id=$station_id");
    exit();
}

// Handle add service
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_service'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $category_id = (int)$_POST['category_id'];
        $accepts = isset($_POST['accepts']) ? 1 : 0;
        $price_per_kg = !empty($_POST['price_per_kg']) ? (float)$_POST['price_per_kg'] : 0;
        $special_instructions = sanitize($_POST['special_instructions']);
        
        // Check if service already exists
        $check = $db->prepare("SELECT service_id FROM station_services WHERE station_id = ? AND category_id = ?");
        $check->bind_param("ii", $station_id, $category_id);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $_SESSION['error'] = "This category is already configured for this station.";
        } else {
            $insert = $db->prepare("
                INSERT INTO station_services (station_id, category_id, accepts, price_per_kg, special_instructions)
                VALUES (?, ?, ?, ?, ?)
            ");
            $insert->bind_param("iiids", $station_id, $category_id, $accepts, $price_per_kg, $special_instructions);
            
            if ($insert->execute()) {
                $_SESSION['success'] = "Service added successfully!";
            } else {
                $_SESSION['error'] = "Failed to add service.";
            }
        }
    }
    header("Location: station_services.php?station_id=$station_id");
    exit();
}

// Handle edit service
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_service'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $service_id = (int)$_POST['service_id'];
        $accepts = isset($_POST['accepts']) ? 1 : 0;
        $price_per_kg = !empty($_POST['price_per_kg']) ? (float)$_POST['price_per_kg'] : 0;
        $special_instructions = sanitize($_POST['special_instructions']);
        
        $update = $db->prepare("
            UPDATE station_services 
            SET accepts = ?, price_per_kg = ?, special_instructions = ?
            WHERE service_id = ?
        ");
        $update->bind_param("idsi", $accepts, $price_per_kg, $special_instructions, $service_id);
        
        if ($update->execute()) {
            $_SESSION['success'] = "Service updated successfully!";
        } else {
            $_SESSION['error'] = "Failed to update service.";
        }
    }
    header("Location: station_services.php?station_id=$station_id");
    exit();
}

// Handle delete service
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $service_id = (int)$_GET['delete'];
    
    $delete = $db->prepare("DELETE FROM station_services WHERE service_id = ?");
    $delete->bind_param("i", $service_id);
    
    if ($delete->execute()) {
        $_SESSION['success'] = "Service deleted successfully!";
    } else {
        $_SESSION['error'] = "Failed to delete service.";
    }
    header("Location: station_services.php?station_id=$station_id");
    exit();
}

// Get all services for this station
$services = $db->prepare("
    SELECT ss.*, c.category_name, c.hazard_level
    FROM station_services ss
    JOIN categories c ON ss.category_id = c.category_id
    WHERE ss.station_id = ?
    ORDER BY c.category_name
");
$services->bind_param("i", $station_id);
$services->execute();
$station_services = $services->get_result()->fetch_all(MYSQLI_ASSOC);

// Get all categories for adding new service
$categories = $db->query("SELECT * FROM categories ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);

// Filter out categories already configured
$configured_ids = array_column($station_services, 'category_id');
$available_categories = array_filter($categories, function($cat) use ($configured_ids) {
    return !in_array($cat['category_id'], $configured_ids);
});

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Services - <?php echo htmlspecialchars($station_name); ?> - <?php echo APP_NAME; ?></title>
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
                        <small>Admin Panel</small>
                    </div>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_users.php">
                                <i class="fas fa-users me-2"></i>Manage Users
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="approve_users.php">
                                <i class="fas fa-check-circle me-2"></i>Approve Users
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="manage_reports.php">
                                <i class="fas fa-file-alt me-2"></i>All Reports
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="assign_collection.php">
                                <i class="fas fa-tasks me-2"></i>Assign Collections
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="categories.php">
                                <i class="fas fa-tags me-2"></i>Categories
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="manage_stations.php">
                                <i class="fas fa-building me-2"></i>Manage Stations
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="reports_analytics.php">
                                <i class="fas fa-chart-bar me-2"></i>Analytics
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="agent_ratings.php">
                                <i class="fas fa-star me-2"></i>Agent Ratings
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="system_ratings.php">
                                <i class="fas fa-star me-2"></i>System Ratings
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="system_logs.php">
                                <i class="fas fa-history me-2"></i>System Logs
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
                    <h1 class="h2">Manage Services: <?php echo htmlspecialchars($station_name); ?></h1>
                    <a href="view_station.php?id=<?php echo $station_id; ?>" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Station
                    </a>
                </div>

                <!-- Messages -->
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger alert-dismissible fade show">
                        <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Add New Service Form -->
                <?php if (!empty($available_categories)): ?>
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Add New Service</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="row g-3">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <div class="col-md-3">
                                <select class="form-select" name="category_id" required>
                                    <option value="">Select Category</option>
                                    <?php foreach ($available_categories as $cat): ?>
                                        <option value="<?php echo $cat['category_id']; ?>">
                                            <?php echo htmlspecialchars($cat['category_name']); ?> (<?php echo ucfirst($cat['hazard_level']); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            
                            <div class="col-md-2">
                                <div class="form-check form-switch mt-2">
                                    <input class="form-check-input" type="checkbox" id="accepts" name="accepts" checked>
                                    <label class="form-check-label" for="accepts">Accepts</label>
                                </div>
                            </div>
                            
                            <div class="col-md-2">
                                <input type="number" step="0.01" class="form-control" name="price_per_kg" placeholder="Price/kg (Ksh)">
                            </div>
                            
                            <div class="col-md-3">
                                <input type="text" class="form-control" name="special_instructions" placeholder="Special Instructions">
                            </div>
                            
                            <div class="col-md-2">
                                <button type="submit" name="add_service" class="btn btn-success w-100">
                                    <i class="fas fa-plus"></i> Add
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Services List -->
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>Current Services</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($station_services)): ?>
                            <p class="text-muted text-center py-4">No services configured for this station.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Category</th>
                                            <th>Hazard Level</th>
                                            <th>Status</th>
                                            <th>Price/kg</th>
                                            <th>Special Instructions</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($station_services as $service): ?>
                                        <tr>
                                            <td><strong><?php echo htmlspecialchars($service['category_name']); ?></strong></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $service['hazard_level'] == 'high' ? 'danger' : 
                                                        ($service['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($service['hazard_level']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($service['accepts']): ?>
                                                    <span class="badge bg-success">Accepted</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">Not Accepted</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($service['price_per_kg'] > 0): ?>
                                                    Ksh <?php echo number_format($service['price_per_kg'], 2); ?>
                                                <?php else: ?>
                                                    <span class="text-muted">Free</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <small><?php echo nl2br(htmlspecialchars($service['special_instructions'] ?? '-')); ?></small>
                                            </td>
                                            <td>
                                                <a href="?toggle=<?php echo $service['service_id']; ?>&station_id=<?php echo $station_id; ?>" 
                                                   class="btn btn-sm btn-<?php echo $service['accepts'] ? 'warning' : 'success'; ?>"
                                                   title="<?php echo $service['accepts'] ? 'Mark as not accepted' : 'Mark as accepted'; ?>">
                                                    <i class="fas fa-<?php echo $service['accepts'] ? 'times' : 'check'; ?>"></i>
                                                </a>
                                                
                                                <button type="button" class="btn btn-sm btn-primary" 
                                                        onclick="editService(<?php echo $service['service_id']; ?>, <?php echo $service['accepts'] ? 'true' : 'false'; ?>, <?php echo $service['price_per_kg']; ?>, '<?php echo htmlspecialchars(addslashes($service['special_instructions'] ?? '')); ?>')">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                                
                                                <a href="?delete=<?php echo $service['service_id']; ?>&station_id=<?php echo $station_id; ?>" 
                                                   class="btn btn-sm btn-danger"
                                                   onclick="return confirm('Delete this service?')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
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

    <!-- Edit Service Modal -->
    <div class="modal fade" id="editServiceModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Service</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="service_id" id="edit_service_id">
                        
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="edit_accepts" name="accepts">
                                <label class="form-check-label" for="edit_accepts">Station accepts this item</label>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Price per kg (Ksh)</label>
                            <input type="number" step="0.01" class="form-control" name="price_per_kg" id="edit_price">
                            <small class="text-muted">Leave as 0 for free</small>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Special Instructions</label>
                            <textarea class="form-control" name="special_instructions" id="edit_instructions" rows="3"></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="edit_service" class="btn btn-primary">Update Service</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editService(serviceId, accepts, price, instructions) {
            document.getElementById('edit_service_id').value = serviceId;
            document.getElementById('edit_accepts').checked = accepts;
            document.getElementById('edit_price').value = price;
            document.getElementById('edit_instructions').value = instructions;
            
            new bootstrap.Modal(document.getElementById('editServiceModal')).show();
        }
    </script>
</body>
</html>