<?php
require_once '../includes/functions.php';
requireRole('admin');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: manage_stations.php');
    exit();
}

$station_id = (int)$_GET['id'];
$db = getDB();
$csrf_token = generateCSRFToken();

// Handle station deletion
if (isset($_POST['delete_station'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        // Check if station has staff
        $check = $db->prepare("SELECT COUNT(*) as count FROM users WHERE station_id = ?");
        $check->bind_param("i", $station_id);
        $check->execute();
        $staff_count = $check->get_result()->fetch_assoc()['count'];
        
        if ($staff_count > 0) {
            $_SESSION['error'] = "Cannot delete station with $staff_count staff member(s). Remove staff first.";
        } else {
            $stmt = $db->prepare("DELETE FROM recycling_stations WHERE station_id = ?");
            $stmt->bind_param("i", $station_id);
            if ($stmt->execute()) {
                $_SESSION['success'] = "Station deleted successfully!";
                header('Location: manage_stations.php');
                exit();
            } else {
                $_SESSION['error'] = "Failed to delete station.";
            }
        }
    }
}

// Handle staff removal
if (isset($_POST['remove_staff'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $user_id = (int)$_POST['user_id'];
        $stmt = $db->prepare("UPDATE users SET station_id = NULL, position = NULL, employee_id = NULL, hire_date = NULL WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
        if ($stmt->execute()) {
            $_SESSION['success'] = "Staff member removed from station.";
        }
    }
    header("Location: view_station.php?id=$station_id");
    exit();
}

// Handle role update
if (isset($_POST['update_role'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $user_id = (int)$_POST['user_id'];
        $position = sanitize($_POST['position']);
        $employee_id = sanitize($_POST['employee_id']);
        $hire_date = sanitize($_POST['hire_date']);
        
        $stmt = $db->prepare("UPDATE users SET position = ?, employee_id = ?, hire_date = ? WHERE user_id = ?");
        $stmt->bind_param("sssi", $position, $employee_id, $hire_date, $user_id);
        if ($stmt->execute()) {
            $_SESSION['success'] = "Staff role updated successfully!";
        }
    }
    header("Location: view_station.php?id=$station_id");
    exit();
}

// Handle add staff
if (isset($_POST['add_staff'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
    } else {
        $user_id = (int)$_POST['user_id'];
        $position = sanitize($_POST['position']);
        $employee_id = sanitize($_POST['employee_id']);
        $hire_date = sanitize($_POST['hire_date']);
        
        $stmt = $db->prepare("UPDATE users SET station_id = ?, position = ?, employee_id = ?, hire_date = ? WHERE user_id = ?");
        $stmt->bind_param("isssi", $station_id, $position, $employee_id, $hire_date, $user_id);
        if ($stmt->execute()) {
            $_SESSION['success'] = "Staff added successfully!";
        }
    }
    header("Location: view_station.php?id=$station_id");
    exit();
}

// Handle station update
if (isset($_POST['update_station'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $_SESSION['error'] = 'Invalid security token.';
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
        
        // Check if code exists for other stations
        $check = $db->prepare("SELECT station_id FROM recycling_stations WHERE station_code = ? AND station_id != ?");
        $check->bind_param("si", $station_code, $station_id);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $_SESSION['error'] = 'Station code already exists. Please use a unique code.';
        } else {
            $stmt = $db->prepare("
                UPDATE recycling_stations SET 
                    station_name = ?, station_code = ?, description = ?, address = ?,
                    phone = ?, email = ?, website = ?, operating_hours = ?,
                    manager_name = ?, manager_phone = ?, manager_email = ?,
                    capacity = ?, latitude = ?, longitude = ?, status = ?
                WHERE station_id = ?
            ");
            $stmt->bind_param(
                "ssssssssssssddssi",
                $station_name, $station_code, $description, $address,
                $phone, $email, $website, $operating_hours,
                $manager_name, $manager_phone, $manager_email,
                $capacity, $latitude, $longitude, $status,
                $station_id
            );
            
            if ($stmt->execute()) {
                $_SESSION['success'] = "Station updated successfully!";
            } else {
                $_SESSION['error'] = "Failed to update station.";
            }
        }
    }
    header("Location: view_station.php?id=$station_id");
    exit();
}

// Get station details
$stmt = $db->prepare("
    SELECT s.*, 
           (SELECT COUNT(*) FROM station_reviews WHERE station_id = s.station_id) as review_count,
           (SELECT AVG(rating) FROM station_reviews WHERE station_id = s.station_id) as avg_rating
    FROM recycling_stations s
    WHERE s.station_id = ?
");
$stmt->bind_param("i", $station_id);
$stmt->execute();
$station = $stmt->get_result()->fetch_assoc();

if (!$station) {
    header('Location: manage_stations.php');
    exit();
}

// Parse JSON fields if they exist
$waste_types = !empty($station['waste_types']) ? json_decode($station['waste_types'], true) : [];
$facilities = !empty($station['facilities']) ? json_decode($station['facilities'], true) : [];
$certifications = !empty($station['certifications']) ? json_decode($station['certifications'], true) : [];
$social_media = !empty($station['social_media']) ? json_decode($station['social_media'], true) : [];

// Get services offered
$services = $db->prepare("
    SELECT ss.*, c.category_name, c.hazard_level
    FROM station_services ss
    JOIN categories c ON ss.category_id = c.category_id
    WHERE ss.station_id = ? AND ss.accepts = 1
    ORDER BY c.category_name
");
$services->bind_param("i", $station_id);
$services->execute();
$station_services = $services->get_result()->fetch_all(MYSQLI_ASSOC);

// Get station staff
$staff = $db->prepare("
    SELECT u.user_id, u.username, u.full_name, u.position, u.employee_id, u.phone, u.email, u.hire_date
    FROM users u
    WHERE u.station_id = ? AND u.user_type = 'station_staff'
    ORDER BY 
        CASE u.position
            WHEN 'station_manager' THEN 1
            WHEN 'supervisor' THEN 2
            WHEN 'technician' THEN 3
            WHEN 'receptionist' THEN 4
            WHEN 'driver' THEN 5
            ELSE 6
        END,
        u.full_name
");
$staff->bind_param("i", $station_id);
$staff->execute();
$station_staff = $staff->get_result()->fetch_all(MYSQLI_ASSOC);

// Get available users to add as staff (users not assigned to any station)
$available_users = $db->query("
    SELECT user_id, username, full_name, email, phone, user_type
    FROM users 
    WHERE (station_id IS NULL OR station_id = 0) 
    AND user_type IN ('household', 'agent', 'recycler')
    ORDER BY full_name
")->fetch_all(MYSQLI_ASSOC);

// Get station reviews
$reviews = $db->prepare("
    SELECT sr.*, u.full_name
    FROM station_reviews sr
    JOIN users u ON sr.user_id = u.user_id
    WHERE sr.station_id = ?
    ORDER BY sr.created_at DESC
    LIMIT 10
");
$reviews->bind_param("i", $station_id);
$reviews->execute();
$station_reviews = $reviews->get_result()->fetch_all(MYSQLI_ASSOC);

$staff_roles = [
    'station_manager' => 'Station Manager',
    'supervisor' => 'Supervisor',
    'technician' => 'Technician',
    'receptionist' => 'Receptionist',
    'driver' => 'Driver',
    'cleaner' => 'Cleaner',
    'security' => 'Security',
    'admin_assistant' => 'Administrative Assistant'
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Station: <?php echo htmlspecialchars($station['station_name']); ?> - <?php echo APP_NAME; ?></title>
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
                    <h1 class="h2">Station Details: <?php echo htmlspecialchars($station['station_name']); ?></h1>
                    <div>
                        <a href="manage_stations.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left"></i> Back to Stations
                        </a>
                    </div>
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

                <!-- Station Information Tabs -->
                <ul class="nav nav-tabs mb-4" id="stationTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="details-tab" data-bs-toggle="tab" data-bs-target="#details" type="button">Station Details</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="staff-tab" data-bs-toggle="tab" data-bs-target="#staff" type="button">Staff Management</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="services-tab" data-bs-toggle="tab" data-bs-target="#services" type="button">Services & Items</button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="reviews-tab" data-bs-toggle="tab" data-bs-target="#reviews" type="button">Reviews</button>
                    </li>
                </ul>

                <div class="tab-content" id="stationTabsContent">
                    <!-- Details Tab -->
                    <div class="tab-pane fade show active" id="details" role="tabpanel">
                        <div class="card">
                            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                                <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Station Information</h5>
                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="collapse" data-bs-target="#editForm">
                                    <i class="fas fa-edit"></i> Edit Station
                                </button>
                            </div>
                            <div class="card-body">
                                <!-- Station Info Display -->
                                <div class="row">
                                    <div class="col-md-6">
                                        <table class="table table-borderless">
                                            <tr>
                                                <th width="40%">Station Name:</th>
                                                <td><strong><?php echo htmlspecialchars($station['station_name']); ?></strong></td>
                                            </tr>
                                            <tr>
                                                <th>Station Code:</th>
                                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($station['station_code']); ?></span></td>
                                            </tr>
                                            <tr>
                                                <th>Status:</th>
                                                <td>
                                                    <span class="badge bg-<?php 
                                                        echo $station['status'] == 'active' ? 'success' : 
                                                            ($station['status'] == 'inactive' ? 'danger' : 'warning'); 
                                                    ?>">
                                                        <?php echo ucfirst($station['status']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th>Phone:</th>
                                                <td><?php echo htmlspecialchars($station['phone'] ?? 'N/A'); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Email:</th>
                                                <td><?php echo htmlspecialchars($station['email'] ?? 'N/A'); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Website:</th>
                                                <td>
                                                    <?php if ($station['website']): ?>
                                                        <a href="<?php echo $station['website']; ?>" target="_blank"><?php echo $station['website']; ?></a>
                                                    <?php else: ?>
                                                        N/A
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        </table>
                                    </div>
                                    <div class="col-md-6">
                                        <table class="table table-borderless">
                                            <tr>
                                                <th width="40%">Address:</th>
                                                <td><?php echo nl2br(htmlspecialchars($station['address'])); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Operating Hours:</th>
                                                <td><?php echo nl2br(htmlspecialchars($station['operating_hours'] ?? 'Not specified')); ?></td>
                                            </tr>
                                            <tr>
                                                <th>Monthly Capacity:</th>
                                                <td><?php echo number_format($station['capacity'] ?? 0); ?> kg</td>
                                            </tr>
                                            <tr>
                                                <th>Coordinates:</th>
                                                <td>
                                                    <?php if ($station['latitude'] && $station['longitude']): ?>
                                                        <?php echo $station['latitude']; ?>, <?php echo $station['longitude']; ?>
                                                        <a href="https://maps.google.com/?q=<?php echo $station['latitude']; ?>,<?php echo $station['longitude']; ?>" target="_blank" class="ms-2">
                                                            <i class="fas fa-map-marker-alt text-success"></i>
                                                        </a>
                                                    <?php else: ?>
                                                        Not set
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                            <tr>
                                                <th>Established:</th>
                                                <td><?php echo formatDate($station['established_date'] ?? $station['created_at'], 'd M Y'); ?></td>
                                            </tr>
                                        </table>
                                    </div>
                                </div>

                                <!-- Manager Information -->
                                <div class="row mt-3">
                                    <div class="col-12">
                                        <h6 class="border-bottom pb-2">Manager Information</h6>
                                    </div>
                                    <div class="col-md-4">
                                        <strong>Name:</strong> <?php echo htmlspecialchars($station['manager_name'] ?? 'Not specified'); ?>
                                    </div>
                                    <div class="col-md-4">
                                        <strong>Phone:</strong> <?php echo htmlspecialchars($station['manager_phone'] ?? 'N/A'); ?>
                                    </div>
                                    <div class="col-md-4">
                                        <strong>Email:</strong> <?php echo htmlspecialchars($station['manager_email'] ?? 'N/A'); ?>
                                    </div>
                                </div>

                                <!-- Waste Types -->
                                <?php if (!empty($waste_types)): ?>
                                <div class="row mt-3">
                                    <div class="col-12">
                                        <h6 class="border-bottom pb-2">Accepted Waste Types</h6>
                                        <?php foreach ($waste_types as $type): ?>
                                            <span class="badge bg-success me-1 mb-1 p-2"><?php echo htmlspecialchars($type); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Facilities -->
                                <?php if (!empty($facilities)): ?>
                                <div class="row mt-3">
                                    <div class="col-12">
                                        <h6 class="border-bottom pb-2">Facilities</h6>
                                        <?php foreach ($facilities as $facility): ?>
                                            <span class="badge bg-info me-1 mb-1 p-2"><?php echo htmlspecialchars($facility); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Certifications -->
                                <?php if (!empty($certifications)): ?>
                                <div class="row mt-3">
                                    <div class="col-12">
                                        <h6 class="border-bottom pb-2">Certifications</h6>
                                        <?php foreach ($certifications as $cert): ?>
                                            <span class="badge bg-warning me-1 mb-1 p-2"><?php echo htmlspecialchars($cert); ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Social Media -->
                                <?php if (!empty($social_media)): ?>
                                <div class="row mt-3">
                                    <div class="col-12">
                                        <h6 class="border-bottom pb-2">Social Media</h6>
                                        <?php if (isset($social_media['facebook'])): ?>
                                            <a href="<?php echo $social_media['facebook']; ?>" target="_blank" class="btn btn-sm btn-outline-primary me-2">
                                                <i class="fab fa-facebook-f"></i> Facebook
                                            </a>
                                        <?php endif; ?>
                                        <?php if (isset($social_media['twitter'])): ?>
                                            <a href="<?php echo $social_media['twitter']; ?>" target="_blank" class="btn btn-sm btn-outline-info me-2">
                                                <i class="fab fa-twitter"></i> Twitter
                                            </a>
                                        <?php endif; ?>
                                        <?php if (isset($social_media['instagram'])): ?>
                                            <a href="<?php echo $social_media['instagram']; ?>" target="_blank" class="btn btn-sm btn-outline-danger me-2">
                                                <i class="fab fa-instagram"></i> Instagram
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <?php endif; ?>

                                <!-- Edit Form (Collapsible) -->
                                <div class="collapse mt-4" id="editForm">
                                    <div class="card border-warning">
                                        <div class="card-header bg-warning text-white">
                                            <h5 class="mb-0">Edit Station Details</h5>
                                        </div>
                                        <div class="card-body">
                                            <form method="POST">
                                                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                                
                                                <div class="row">
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Station Name</label>
                                                        <input type="text" class="form-control" name="station_name" value="<?php echo htmlspecialchars($station['station_name']); ?>" required>
                                                    </div>
                                                    <div class="col-md-6 mb-3">
                                                        <label class="form-label">Station Code</label>
                                                        <input type="text" class="form-control" name="station_code" value="<?php echo htmlspecialchars($station['station_code']); ?>" required>
                                                    </div>
                                                </div>

                                                <div class="mb-3">
                                                    <label class="form-label">Description</label>
                                                    <textarea class="form-control" name="description" rows="2"><?php echo htmlspecialchars($station['description'] ?? ''); ?></textarea>
                                                </div>

                                                <div class="mb-3">
                                                    <label class="form-label">Address</label>
                                                    <textarea class="form-control" name="address" rows="2" required><?php echo htmlspecialchars($station['address']); ?></textarea>
                                                </div>

                                                <div class="row">
                                                    <div class="col-md-4 mb-3">
                                                        <label class="form-label">Phone</label>
                                                        <input type="text" class="form-control" name="phone" value="<?php echo htmlspecialchars($station['phone'] ?? ''); ?>">
                                                    </div>
                                                    <div class="col-md-4 mb-3">
                                                        <label class="form-label">Email</label>
                                                        <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($station['email'] ?? ''); ?>">
                                                    </div>
                                                    <div class="col-md-4 mb-3">
                                                        <label class="form-label">Website</label>
                                                        <input type="url" class="form-control" name="website" value="<?php echo htmlspecialchars($station['website'] ?? ''); ?>">
                                                    </div>
                                                </div>

                                                <div class="mb-3">
                                                    <label class="form-label">Operating Hours</label>
                                                    <input type="text" class="form-control" name="operating_hours" value="<?php echo htmlspecialchars($station['operating_hours'] ?? ''); ?>">
                                                </div>

                                                <div class="row">
                                                    <div class="col-md-4 mb-3">
                                                        <label class="form-label">Manager Name</label>
                                                        <input type="text" class="form-control" name="manager_name" value="<?php echo htmlspecialchars($station['manager_name'] ?? ''); ?>">
                                                    </div>
                                                    <div class="col-md-4 mb-3">
                                                        <label class="form-label">Manager Phone</label>
                                                        <input type="text" class="form-control" name="manager_phone" value="<?php echo htmlspecialchars($station['manager_phone'] ?? ''); ?>">
                                                    </div>
                                                    <div class="col-md-4 mb-3">
                                                        <label class="form-label">Manager Email</label>
                                                        <input type="email" class="form-control" name="manager_email" value="<?php echo htmlspecialchars($station['manager_email'] ?? ''); ?>">
                                                    </div>
                                                </div>

                                                <div class="row">
                                                    <div class="col-md-3 mb-3">
                                                        <label class="form-label">Latitude</label>
                                                        <input type="text" class="form-control" name="latitude" value="<?php echo htmlspecialchars($station['latitude'] ?? ''); ?>">
                                                    </div>
                                                    <div class="col-md-3 mb-3">
                                                        <label class="form-label">Longitude</label>
                                                        <input type="text" class="form-control" name="longitude" value="<?php echo htmlspecialchars($station['longitude'] ?? ''); ?>">
                                                    </div>
                                                    <div class="col-md-3 mb-3">
                                                        <label class="form-label">Monthly Capacity (kg)</label>
                                                        <input type="number" class="form-control" name="capacity" value="<?php echo $station['capacity'] ?? ''; ?>">
                                                    </div>
                                                    <div class="col-md-3 mb-3">
                                                        <label class="form-label">Status</label>
                                                        <select class="form-select" name="status">
                                                            <option value="active" <?php echo $station['status'] == 'active' ? 'selected' : ''; ?>>Active</option>
                                                            <option value="inactive" <?php echo $station['status'] == 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                                            <option value="maintenance" <?php echo $station['status'] == 'maintenance' ? 'selected' : ''; ?>>Maintenance</option>
                                                        </select>
                                                    </div>
                                                </div>

                                                <hr>
                                                <button type="submit" name="update_station" class="btn btn-warning">
                                                    <i class="fas fa-save"></i> Update Station
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="card-footer">
                                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#deleteModal">
                                    <i class="fas fa-trash"></i> Delete Station
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Staff Tab -->
                    <div class="tab-pane fade" id="staff" role="tabpanel">
                        <div class="card">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-users me-2"></i>Staff Management</h5>
                            </div>
                            <div class="card-body">
                                <!-- Current Staff -->
                                <h6 class="mb-3">Current Staff (<?php echo count($station_staff); ?>)</h6>
                                <?php if (empty($station_staff)): ?>
                                    <p class="text-muted">No staff assigned to this station.</p>
                                <?php else: ?>
                                    <div class="table-responsive mb-4">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Name</th>
                                                    <th>Username</th>
                                                    <th>Position</th>
                                                    <th>Employee ID</th>
                                                    <th>Contact</th>
                                                    <th>Hire Date</th>
                                                    <th>Actions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($station_staff as $staff_member): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($staff_member['full_name']); ?></td>
                                                    <td><?php echo htmlspecialchars($staff_member['username']); ?></td>
                                                    <td>
                                                        <span class="badge bg-info">
                                                            <?php echo $staff_roles[$staff_member['position']] ?? ucfirst(str_replace('_', ' ', $staff_member['position'])); ?>
                                                        </span>
                                                    </td>
                                                    <td><?php echo htmlspecialchars($staff_member['employee_id'] ?? 'N/A'); ?></td>
                                                    <td>
                                                        <small>
                                                            <?php echo htmlspecialchars($staff_member['email']); ?><br>
                                                            <?php echo htmlspecialchars($staff_member['phone'] ?? 'N/A'); ?>
                                                        </small>
                                                    </td>
                                                    <td><?php echo $staff_member['hire_date'] ? formatDate($staff_member['hire_date'], 'd M Y') : 'N/A'; ?></td>
                                                    <td>
                                                        <button type="button" class="btn btn-sm btn-warning" 
                                                                onclick="editStaff(<?php echo $staff_member['user_id']; ?>, '<?php echo htmlspecialchars($staff_member['position']); ?>', '<?php echo htmlspecialchars($staff_member['employee_id'] ?? ''); ?>', '<?php echo $staff_member['hire_date'] ?? ''; ?>')">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <form method="POST" class="d-inline" onsubmit="return confirm('Remove this staff member?')">
                                                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                                            <input type="hidden" name="user_id" value="<?php echo $staff_member['user_id']; ?>">
                                                            <button type="submit" name="remove_staff" class="btn btn-sm btn-danger">
                                                                <i class="fas fa-user-minus"></i>
                                                            </button>
                                                        </form>
                                                    </td>
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>

                                <!-- Add New Staff -->
                                <h6 class="mb-3">Add New Staff</h6>
                                <?php if (empty($available_users)): ?>
                                    <p class="text-muted">No available users to add as staff.</p>
                                <?php else: ?>
                                    <form method="POST" class="row g-3">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                        
                                        <div class="col-md-3">
                                            <select class="form-select" name="user_id" required>
                                                <option value="">Select User</option>
                                                <?php foreach ($available_users as $user): ?>
                                                    <option value="<?php echo $user['user_id']; ?>">
                                                        <?php echo htmlspecialchars($user['full_name']); ?> (<?php echo ucfirst($user['user_type']); ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="col-md-3">
                                            <select class="form-select" name="position" required>
                                                <option value="">Select Position</option>
                                                <?php foreach ($staff_roles as $key => $role): ?>
                                                    <option value="<?php echo $key; ?>"><?php echo $role; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        
                                        <div class="col-md-2">
                                            <input type="text" class="form-control" name="employee_id" placeholder="Employee ID">
                                        </div>
                                        
                                        <div class="col-md-2">
                                            <input type="date" class="form-control" name="hire_date" value="<?php echo date('Y-m-d'); ?>">
                                        </div>
                                        
                                        <div class="col-md-2">
                                            <button type="submit" name="add_staff" class="btn btn-success w-100">
                                                <i class="fas fa-user-plus"></i> Add Staff
                                            </button>
                                        </div>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Services Tab -->
                    <div class="tab-pane fade" id="services" role="tabpanel">
                        <div class="card">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-recycle me-2"></i>Accepted Items & Services</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($station_services)): ?>
                                    <p class="text-muted">No services configured for this station.</p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Category</th>
                                                    <th>Hazard Level</th>
                                                    <th>Price per kg</th>
                                                    <th>Special Instructions</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($station_services as $service): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars($service['category_name']); ?></td>
                                                    <td>
                                                        <span class="badge bg-<?php 
                                                            echo $service['hazard_level'] == 'high' ? 'danger' : 
                                                                ($service['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                        ?>">
                                                            <?php echo ucfirst($service['hazard_level']); ?>
                                                        </span>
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
                                                </tr>
                                                <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                <?php endif; ?>
                                <div class="text-end mt-3">
                                    <a href="station_services.php?station_id=<?php echo $station_id; ?>" class="btn btn-sm btn-primary">
                                        <i class="fas fa-cog"></i> Manage Services
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Reviews Tab -->
                    <div class="tab-pane fade" id="reviews" role="tabpanel">
                        <div class="card">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0"><i class="fas fa-star me-2"></i>Station Reviews (<?php echo $station['review_count'] ?? 0; ?>)</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($station_reviews)): ?>
                                    <p class="text-muted">No reviews yet for this station.</p>
                                <?php else: ?>
                                    <?php foreach ($station_reviews as $review): ?>
                                        <div class="card mb-3">
                                            <div class="card-body">
                                                <div class="d-flex justify-content-between">
                                                    <h6 class="mb-1"><?php echo htmlspecialchars($review['full_name']); ?></h6>
                                                    <div class="text-warning">
                                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                                            <i class="fas fa-star<?php echo $i <= $review['rating'] ? '' : '-o'; ?>"></i>
                                                        <?php endfor; ?>
                                                    </div>
                                                </div>
                                                <p class="mb-1"><?php echo nl2br(htmlspecialchars($review['review'])); ?></p>
                                                <small class="text-muted">
                                                    <?php echo formatDate($review['created_at']); ?>
                                                    <?php if ($review['visited_date']): ?>
                                                        • Visited: <?php echo formatDate($review['visited_date'], 'd M Y'); ?>
                                                    <?php endif; ?>
                                                </small>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Delete Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title"><i class="fas fa-exclamation-triangle me-2"></i>Delete Station</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p>Are you sure you want to delete <strong><?php echo htmlspecialchars($station['station_name']); ?></strong>?</p>
                    <?php if (count($station_staff) > 0): ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-circle me-2"></i>
                            This station has <strong><?php echo count($station_staff); ?> staff member(s)</strong>. 
                            You must remove them first before deleting.
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <?php if (count($station_staff) == 0): ?>
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            <button type="submit" name="delete_station" class="btn btn-danger">
                                <i class="fas fa-trash"></i> Delete Permanently
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Staff Modal -->
    <div class="modal fade" id="editStaffModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning text-white">
                    <h5 class="modal-title"><i class="fas fa-edit me-2"></i>Edit Staff Role</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        <input type="hidden" name="user_id" id="edit_user_id">
                        
                        <div class="mb-3">
                            <label class="form-label">Position</label>
                            <select class="form-select" name="position" id="edit_position" required>
                                <?php foreach ($staff_roles as $key => $role): ?>
                                    <option value="<?php echo $key; ?>"><?php echo $role; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Employee ID</label>
                            <input type="text" class="form-control" name="employee_id" id="edit_employee_id">
                        </div>
                        
                        <div class="mb-3">
                            <label class="form-label">Hire Date</label>
                            <input type="date" class="form-control" name="hire_date" id="edit_hire_date">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_role" class="btn btn-warning">Update Role</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editStaff(userId, position, employeeId, hireDate) {
            document.getElementById('edit_user_id').value = userId;
            document.getElementById('edit_position').value = position;
            document.getElementById('edit_employee_id').value = employeeId;
            document.getElementById('edit_hire_date').value = hireDate;
            
            new bootstrap.Modal(document.getElementById('editStaffModal')).show();
        }
    </script>
</body>
</html>