<?php
require_once '../includes/functions.php';
requireRole('admin');

$page_title = 'Add Station';
$db = getDB();

$error = '';
$success = '';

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
        
        // Validate
        if (empty($station_name) || empty($station_code) || empty($address)) {
            $error = 'Station name, code and address are required.';
        } else {
            // Check if code exists
            $check = $db->prepare("SELECT station_id FROM recycling_stations WHERE station_code = ?");
            $check->bind_param("s", $station_code);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $error = 'Station code already exists. Please use a unique code.';
            } else {
                $stmt = $db->prepare("
                    INSERT INTO recycling_stations (
                        station_name, station_code, description, address, phone, email, website,
                        operating_hours, manager_name, manager_phone, manager_email,
                        capacity, latitude, longitude, status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->bind_param(
                    "ssssssssssssdds",
                    $station_name, $station_code, $description, $address, $phone, $email, $website,
                    $operating_hours, $manager_name, $manager_phone, $manager_email,
                    $capacity, $latitude, $longitude, $status
                );
                
                if ($stmt->execute()) {
                    $_SESSION['success'] = "Station added successfully!";
                    header('Location: manage_stations.php');
                    exit();
                } else {
                    $error = "Failed to add station. Please try again.";
                }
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
    <title><?php echo $page_title; ?> - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar (same as manage_stations.php) -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-dark sidebar">
                <!-- ... sidebar content ... -->
            </nav>

            <!-- Main content -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Add New Station</h1>
                    <a href="manage_stations.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Stations
                    </a>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>

                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0">Station Information</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="station_name" class="form-label">Station Name *</label>
                                    <input type="text" class="form-control" id="station_name" name="station_name" required>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="station_code" class="form-label">Station Code *</label>
                                    <input type="text" class="form-control" id="station_code" name="station_code" required 
                                           placeholder="e.g., NRB001">
                                    <small class="text-muted">Unique identifier for the station</small>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="description" class="form-label">Description</label>
                                <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                            </div>

                            <div class="mb-3">
                                <label for="address" class="form-label">Address *</label>
                                <textarea class="form-control" id="address" name="address" rows="2" required></textarea>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="phone" class="form-label">Phone</label>
                                    <input type="text" class="form-control" id="phone" name="phone" 
                                           placeholder="+254 700 000 000">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="website" class="form-label">Website</label>
                                    <input type="url" class="form-control" id="website" name="website">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="operating_hours" class="form-label">Operating Hours</label>
                                <input type="text" class="form-control" id="operating_hours" name="operating_hours" 
                                       placeholder="e.g., Mon-Fri 8am-6pm, Sat 9am-4pm">
                            </div>

                            <h5 class="mt-4 mb-3">Manager Information</h5>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="manager_name" class="form-label">Manager Name</label>
                                    <input type="text" class="form-control" id="manager_name" name="manager_name">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="manager_phone" class="form-label">Manager Phone</label>
                                    <input type="text" class="form-control" id="manager_phone" name="manager_phone">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="manager_email" class="form-label">Manager Email</label>
                                    <input type="email" class="form-control" id="manager_email" name="manager_email">
                                </div>
                            </div>

                            <h5 class="mt-4 mb-3">Location & Capacity</h5>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="latitude" class="form-label">Latitude</label>
                                    <input type="text" class="form-control" id="latitude" name="latitude" 
                                           placeholder="e.g., -1.286389">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="longitude" class="form-label">Longitude</label>
                                    <input type="text" class="form-control" id="longitude" name="longitude" 
                                           placeholder="e.g., 36.817223">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="capacity" class="form-label">Monthly Capacity (kg)</label>
                                    <input type="number" class="form-control" id="capacity" name="capacity">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="status" class="form-label">Status</label>
                                <select class="form-select" id="status" name="status">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                    <option value="maintenance">Maintenance</option>
                                </select>
                            </div>

                            <hr>
                            <button type="submit" class="btn btn-success">Add Station</button>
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