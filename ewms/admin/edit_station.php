<?php
require_once '../includes/functions.php';
requireRole('admin');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: manage_stations.php');
    exit();
}

$station_id = (int)$_GET['id'];
$db = getDB();

// Get station details
$stmt = $db->prepare("SELECT * FROM recycling_stations WHERE station_id = ?");
$stmt->bind_param("i", $station_id);
$stmt->execute();
$station = $stmt->get_result()->fetch_assoc();

if (!$station) {
    header('Location: manage_stations.php');
    exit();
}

$error = '';
$success = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $station_name = sanitize($_POST['station_name']);
        $station_code = sanitize($_POST['station_code']);
        $description = sanitize($_POST['description']);
        $address = sanitize($_POST['address']);
        $phone = sanitize($_POST['phone']);
        $email = sanitize($_POST['email']);
        $website = sanitize($_POST['website']);
        $operating_hours = sanitize($_POST['operating_hours']);
        $manager_name = sanitize($_POST['manager_name']);
        $manager_phone = sanitize($_POST['manager_phone']);
        $manager_email = sanitize($_POST['manager_email']);
        $capacity = !empty($_POST['capacity']) ? (int)$_POST['capacity'] : null;
        $latitude = !empty($_POST['latitude']) ? (float)$_POST['latitude'] : null;
        $longitude = !empty($_POST['longitude']) ? (float)$_POST['longitude'] : null;
        $status = sanitize($_POST['status']);
        
        // Check if station code exists for other stations
        $check = $db->prepare("SELECT station_id FROM recycling_stations WHERE station_code = ? AND station_id != ?");
        $check->bind_param("si", $station_code, $station_id);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = 'Station code already exists. Please use a unique code.';
        } else {
            $update = $db->prepare("
                UPDATE recycling_stations SET
                    station_name = ?, station_code = ?, description = ?, address = ?,
                    phone = ?, email = ?, website = ?, operating_hours = ?,
                    manager_name = ?, manager_phone = ?, manager_email = ?,
                    capacity = ?, latitude = ?, longitude = ?, status = ?
                WHERE station_id = ?
            ");
            $update->bind_param(
                "ssssssssssssddssi",
                $station_name, $station_code, $description, $address,
                $phone, $email, $website, $operating_hours,
                $manager_name, $manager_phone, $manager_email,
                $capacity, $latitude, $longitude, $status,
                $station_id
            );
            
            if ($update->execute()) {
                $_SESSION['success'] = "Station updated successfully!";
                header('Location: manage_stations.php');
                exit();
            } else {
                $error = "Failed to update station.";
            }
        }
    }
}

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Station - <?php echo htmlspecialchars($station['station_name']); ?></title>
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
                    <h1 class="h2">Edit Station: <?php echo htmlspecialchars($station['station_name']); ?></h1>
                    <div>
                        <a href="manage_stations.php" class="btn btn-outline-secondary me-2">
                            <i class="fas fa-arrow-left"></i> Back to Stations
                        </a>
                        <a href="manage_staff.php?station_id=<?php echo $station_id; ?>" class="btn btn-info text-white">
                            <i class="fas fa-users"></i> Manage Staff
                        </a>
                    </div>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Station Information</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="station_name" class="form-label">Station Name <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="station_name" name="station_name" 
                                           value="<?php echo htmlspecialchars($station['station_name']); ?>" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="station_code" class="form-label">Station Code <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="station_code" name="station_code" 
                                           value="<?php echo htmlspecialchars($station['station_code']); ?>" required>
                                    <small class="text-muted">Unique identifier for the station</small>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="description" class="form-label">Description</label>
                                <textarea class="form-control" id="description" name="description" rows="3"><?php echo htmlspecialchars($station['description']); ?></textarea>
                            </div>

                            <div class="mb-3">
                                <label for="address" class="form-label">Address <span class="text-danger">*</span></label>
                                <textarea class="form-control" id="address" name="address" rows="2" required><?php echo htmlspecialchars($station['address']); ?></textarea>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="phone" class="form-label">Phone</label>
                                    <input type="text" class="form-control" id="phone" name="phone" 
                                           value="<?php echo htmlspecialchars($station['phone']); ?>"
                                           placeholder="+254 700 000 000">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           value="<?php echo htmlspecialchars($station['email']); ?>">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="website" class="form-label">Website</label>
                                    <input type="url" class="form-control" id="website" name="website" 
                                           value="<?php echo htmlspecialchars($station['website']); ?>">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="operating_hours" class="form-label">Operating Hours</label>
                                <input type="text" class="form-control" id="operating_hours" name="operating_hours" 
                                       value="<?php echo htmlspecialchars($station['operating_hours']); ?>"
                                       placeholder="e.g., Mon-Fri 8am-6pm, Sat 9am-4pm">
                            </div>

                            <h5 class="mt-4 mb-3">Manager Information</h5>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="manager_name" class="form-label">Manager Name</label>
                                    <input type="text" class="form-control" id="manager_name" name="manager_name" 
                                           value="<?php echo htmlspecialchars($station['manager_name']); ?>">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="manager_phone" class="form-label">Manager Phone</label>
                                    <input type="text" class="form-control" id="manager_phone" name="manager_phone" 
                                           value="<?php echo htmlspecialchars($station['manager_phone']); ?>">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="manager_email" class="form-label">Manager Email</label>
                                    <input type="email" class="form-control" id="manager_email" name="manager_email" 
                                           value="<?php echo htmlspecialchars($station['manager_email']); ?>">
                                </div>
                            </div>

                            <h5 class="mt-4 mb-3">Location & Capacity</h5>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="latitude" class="form-label">Latitude</label>
                                    <input type="text" class="form-control" id="latitude" name="latitude" 
                                           value="<?php echo $station['latitude']; ?>"
                                           placeholder="e.g., -1.286389">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="longitude" class="form-label">Longitude</label>
                                    <input type="text" class="form-control" id="longitude" name="longitude" 
                                           value="<?php echo $station['longitude']; ?>"
                                           placeholder="e.g., 36.817223">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="capacity" class="form-label">Monthly Capacity (kg)</label>
                                    <input type="number" class="form-control" id="capacity" name="capacity" 
                                           value="<?php echo $station['capacity']; ?>">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="active" <?php echo $station['status'] == 'active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="inactive" <?php echo $station['status'] == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                    <option value="maintenance" <?php echo $station['status'] == 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                                </select>
                            </div>

                            <hr>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-save me-2"></i>Update Station
                            </button>
                            <a href="manage_stations.php" class="btn btn-outline-secondary">Cancel</a>
                        </form>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>