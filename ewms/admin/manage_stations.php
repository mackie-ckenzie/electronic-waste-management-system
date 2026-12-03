<?php
require_once '../includes/functions.php';
requireRole('admin');

$page_title = 'Manage Stations';
$db = getDB();

// Handle station deletion
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    $station_id = (int)$_GET['delete'];
    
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
        } else {
            $_SESSION['error'] = "Failed to delete station.";
        }
    }
    header('Location: manage_stations.php');
    exit();
}

// Get all stations
$stations = $db->query("
    SELECT s.*, 
           (SELECT COUNT(*) FROM users WHERE station_id = s.station_id) as staff_count,
           (SELECT COUNT(*) FROM station_reviews WHERE station_id = s.station_id) as review_count
    FROM recycling_stations s
    ORDER BY s.created_at DESC
")->fetch_all(MYSQLI_ASSOC);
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
                    <h1 class="h2">Manage Recycling Stations</h1>
                    <a href="add_station.php" class="btn btn-success">
                        <i class="fas fa-plus-circle"></i> Add New Station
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

                <!-- Stations Table -->
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>All Stations</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($stations)): ?>
                            <p class="text-muted text-center py-4">No stations found. <a href="add_station.php">Add your first station</a></p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Station Name</th>
                                            <th>Code</th>
                                            <th>Location</th>
                                            <th>Phone</th>
                                            <th>Status</th>
                                            <th>Staff</th>
                                            <th>Reviews</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($stations as $station): ?>
                                        <tr>
                                            <td>#<?php echo $station['station_id']; ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($station['station_name']); ?></strong>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($station['station_code']); ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars($station['station_code']); ?></td>
                                            <td>
                                                <small><?php echo htmlspecialchars(substr($station['address'], 0, 30)); ?>...</small>
                                            </td>
                                            <td><?php echo htmlspecialchars($station['phone']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $station['status'] == 'active' ? 'success' : 
                                                        ($station['status'] == 'inactive' ? 'danger' : 'warning'); 
                                                ?>">
                                                    <?php echo ucfirst($station['status']); ?>
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-info"><?php echo $station['staff_count']; ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-warning"><?php echo $station['review_count']; ?></span>
                                            </td>
                                            <td>
                                                <a href="edit_station.php?id=<?php echo $station['station_id']; ?>" 
                                                   class="btn btn-sm btn-outline-primary" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </a>
                                                <a href="view_station.php?id=<?php echo $station['station_id']; ?>" 
                                                   class="btn btn-sm btn-outline-info" title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                                <a href="manage_staff.php?station_id=<?php echo $station['station_id']; ?>" 
                                                   class="btn btn-sm btn-outline-success" title="Manage Staff">
                                                    <i class="fas fa-users"></i>
                                                </a>
                                                <?php if ($station['staff_count'] == 0): ?>
                                                <a href="?delete=<?php echo $station['station_id']; ?>" 
                                                   class="btn btn-sm btn-outline-danger" 
                                                   onclick="return confirm('Are you sure you want to delete this station?')"
                                                   title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                                <?php else: ?>
                                                <button class="btn btn-sm btn-outline-secondary" disabled
                                                        title="Cannot delete - has <?php echo $station['staff_count']; ?> staff">
                                                    <i class="fas fa-trash"></i>
                                                </button>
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>