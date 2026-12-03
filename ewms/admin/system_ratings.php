<?php
require_once '../includes/functions.php';
requireRole('admin');

$page_title = 'System Ratings';
$db = getDB();

// Get all system ratings
$ratings = $db->query("
    SELECT 
        sr.*,
        u.full_name,
        u.username,
        u.user_type,
        DATE(sr.created_at) as rating_date
    FROM system_ratings sr
    JOIN users u ON sr.user_id = u.user_id
    ORDER BY sr.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

// Get statistics
$stats = $db->query("
    SELECT 
        COUNT(*) as total_ratings,
        AVG(rating) as avg_rating,
        SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as five_star,
        SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as four_star,
        SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as three_star,
        SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as two_star,
        SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as one_star
    FROM system_ratings
")->fetch_assoc();

// Get average by user type
$by_type = $db->query("
    SELECT 
        u.user_type,
        COUNT(*) as count,
        AVG(sr.rating) as avg_rating
    FROM system_ratings sr
    JOIN users u ON sr.user_id = u.user_id
    GROUP BY u.user_type
")->fetch_all(MYSQLI_ASSOC);

// Ensure stats has values even if no ratings
if (!$stats['total_ratings']) {
    $stats['total_ratings'] = 0;
    $stats['avg_rating'] = 0;
    $stats['five_star'] = 0;
    $stats['four_star'] = 0;
    $stats['three_star'] = 0;
    $stats['two_star'] = 0;
    $stats['one_star'] = 0;
}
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
                            <a class="nav-link active" href="system_ratings.php">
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
                    <h1 class="h2">System Ratings</h1>
                </div>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card text-white bg-primary">
                            <div class="card-body">
                                <h6 class="card-title">Total Ratings</h6>
                                <h2 class="mb-0"><?php echo $stats['total_ratings'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-success">
                            <div class="card-body">
                                <h6 class="card-title">Average Rating</h6>
                                <h2 class="mb-0"><?php echo number_format($stats['avg_rating'] ?? 0, 1); ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-info">
                            <div class="card-body">
                                <h6 class="card-title">5-Star Ratings</h6>
                                <h2 class="mb-0"><?php echo $stats['five_star'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-warning">
                            <div class="card-body">
                                <h6 class="card-title">1-Star Ratings</h6>
                                <h2 class="mb-0"><?php echo $stats['one_star'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Rating Distribution -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0">Rating Distribution</h5>
                            </div>
                            <div class="card-body">
                                <?php
                                $total = $stats['total_ratings'] ?? 1;
                                $distributions = [
                                    5 => ['count' => $stats['five_star'] ?? 0, 'color' => 'success'],
                                    4 => ['count' => $stats['four_star'] ?? 0, 'color' => 'info'],
                                    3 => ['count' => $stats['three_star'] ?? 0, 'color' => 'warning'],
                                    2 => ['count' => $stats['two_star'] ?? 0, 'color' => 'danger'],
                                    1 => ['count' => $stats['one_star'] ?? 0, 'color' => 'dark']
                                ];
                                
                                if ($total == 0) {
                                    echo '<p class="text-muted text-center">No ratings yet.</p>';
                                } else {
                                    foreach ($distributions as $stars => $data):
                                        $percentage = $total > 0 ? round(($data['count'] / $total) * 100) : 0;
                                ?>
                                <div class="d-flex align-items-center mb-2">
                                    <span style="width: 60px;"><?php echo $stars; ?> ★</span>
                                    <div class="progress flex-grow-1 mx-2" style="height: 10px;">
                                        <div class="progress-bar bg-<?php echo $data['color']; ?>" style="width: <?php echo $percentage; ?>%"></div>
                                    </div>
                                    <span style="width: 50px;"><?php echo $data['count']; ?></span>
                                    <span style="width: 40px;"><?php echo $percentage; ?>%</span>
                                </div>
                                <?php 
                                    endforeach; 
                                } 
                                ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Ratings by User Type -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0">Ratings by User Type</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($by_type)): ?>
                                    <p class="text-muted text-center">No ratings yet.</p>
                                <?php else: ?>
                                    <?php foreach ($by_type as $type): ?>
                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <span class="badge bg-<?php 
                                            echo $type['user_type'] == 'household' ? 'primary' : 
                                                ($type['user_type'] == 'agent' ? 'warning' : 'info'); 
                                        ?> p-2">
                                            <?php echo ucfirst($type['user_type']); ?>
                                        </span>
                                        <span><?php echo $type['count']; ?> ratings</span>
                                        <span class="text-warning">
                                            <?php echo number_format($type['avg_rating'], 1); ?> ★
                                        </span>
                                    </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- All Ratings Table -->
                <div class="card">
                    <div class="card-header bg-dark text-white">
                        <h5 class="mb-0">All System Ratings</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($ratings)): ?>
                            <p class="text-muted text-center py-4">No ratings yet.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>User</th>
                                            <th>Type</th>
                                            <th>Rating</th>
                                            <th>Feedback</th>
                                            <th>Suggestions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($ratings as $rating): ?>
                                        <tr>
                                            <td><?php echo formatDate($rating['rating_date'], 'd M Y'); ?></td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($rating['full_name']); ?></strong>
                                                <br><small>@<?php echo htmlspecialchars($rating['username']); ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $rating['user_type'] == 'household' ? 'primary' : 
                                                        ($rating['user_type'] == 'agent' ? 'warning' : 'info'); 
                                                ?>">
                                                    <?php echo ucfirst($rating['user_type']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $rating['rating'] >= 4 ? 'success' : 
                                                        ($rating['rating'] >= 3 ? 'warning' : 'danger'); 
                                                ?> p-2">
                                                    <?php echo $rating['rating']; ?>/5
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($rating['feedback']): ?>
                                                    <small><?php echo htmlspecialchars(substr($rating['feedback'], 0, 50)); ?>...</small>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($rating['feature_suggestions']): ?>
                                                    <small><?php echo htmlspecialchars(substr($rating['feature_suggestions'], 0, 50)); ?>...</small>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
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