<?php
require_once '../includes/functions.php';
requireRole('admin');

$page_title = 'Admin Dashboard';
$db = getDB();

// Get pending users count for badge (updated to include station_staff)
$pending_count = $db->query("
    SELECT COUNT(*) as count 
    FROM users 
    WHERE user_type IN ('agent', 'recycler', 'station_staff') AND approval_status = 'pending'
")->fetch_assoc()['count'];

// Get total stations count
$stations_count = $db->query("SELECT COUNT(*) as count FROM recycling_stations WHERE status = 'active'")->fetch_assoc()['count'];

// Get system rating stats for dashboard
$rating_stats = $db->query("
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

// Get agent rating stats
$agent_rating_stats = $db->query("
    SELECT 
        COUNT(DISTINCT agent_id) as agents_rated,
        COUNT(*) as total_reviews,
        AVG(rating) as avg_rating,
        MAX(rating) as highest_rating,
        MIN(rating) as lowest_rating,
        SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as five_star,
        SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as four_star,
        SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as three_star,
        SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as two_star,
        SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as one_star
    FROM agent_ratings
")->fetch_assoc();

// Get top rated agents
$top_agents = $db->query("
    SELECT 
        u.user_id,
        u.full_name,
        u.username,
        u.phone,
        AVG(ar.rating) as avg_rating,
        COUNT(ar.rating_id) as review_count,
        AVG(ar.punctuality) as avg_punctuality,
        AVG(ar.professionalism) as avg_professionalism,
        AVG(ar.communication) as avg_communication
    FROM agent_ratings ar
    JOIN users u ON ar.agent_id = u.user_id
    GROUP BY ar.agent_id
    HAVING review_count >= 1
    ORDER BY avg_rating DESC, review_count DESC
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

// Get recent agent reviews
$recent_reviews = $db->query("
    SELECT 
        ar.*,
        u.full_name as agent_name,
        u.username as agent_username,
        reviewer.full_name as reviewer_name,
        reviewer.user_type as reviewer_type,
        c.category_name,
        DATE(ar.created_at) as review_date
    FROM agent_ratings ar
    JOIN users u ON ar.agent_id = u.user_id
    JOIN users reviewer ON ar.user_id = reviewer.user_id
    LEFT JOIN assignments a ON ar.assignment_id = a.assignment_id
    LEFT JOIN e_waste_reports r ON a.report_id = r.report_id
    LEFT JOIN categories c ON r.category_id = c.category_id
    ORDER BY ar.created_at DESC
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

// Get overall statistics
$stats = [];

// Total users
$result = $db->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN user_type = 'household' THEN 1 ELSE 0 END) as households,
    SUM(CASE WHEN user_type = 'agent' THEN 1 ELSE 0 END) as agents,
    SUM(CASE WHEN user_type = 'recycler' THEN 1 ELSE 0 END) as recyclers,
    SUM(CASE WHEN user_type = 'station_staff' THEN 1 ELSE 0 END) as staff
    FROM users WHERE is_active = 1");
$stats['users'] = $result->fetch_assoc();

// Total reports
$result = $db->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
    SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END) as assigned,
    SUM(CASE WHEN status = 'collected' THEN 1 ELSE 0 END) as collected,
    SUM(CASE WHEN status = 'processed' THEN 1 ELSE 0 END) as processed
    FROM e_waste_reports");
$stats['reports'] = $result->fetch_assoc();

// Recent reports
$recent_reports = $db->query("
    SELECT r.*, u.username, u.full_name, c.category_name 
    FROM e_waste_reports r
    JOIN users u ON r.user_id = u.user_id
    JOIN categories c ON r.category_id = c.category_id
    ORDER BY r.created_at DESC
    LIMIT 10
")->fetch_all(MYSQLI_ASSOC);

// Recent users
$recent_users = $db->query("
    SELECT user_id, username, full_name, email, user_type, created_at 
    FROM users 
    WHERE user_type != 'admin'
    ORDER BY created_at DESC 
    LIMIT 5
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
                            <a class="nav-link active" href="dashboard.php">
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
                                <?php if ($pending_count > 0): ?>
                                    <span class="badge bg-danger float-end"><?php echo $pending_count; ?></span>
                                <?php endif; ?>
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
                        <!-- Recycling Stations Management -->
                        <li class="nav-item">
                            <a class="nav-link" href="manage_stations.php">
                                <i class="fas fa-building me-2"></i>Manage Stations
                                <?php if ($stations_count > 0): ?>
                                    <span class="badge bg-info float-end"><?php echo $stations_count; ?></span>
                                <?php endif; ?>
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
                                <?php if (($agent_rating_stats['total_reviews'] ?? 0) > 0): ?>
                                    <span class="badge bg-warning float-end"><?php echo $agent_rating_stats['total_reviews']; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="system_ratings.php">
                                <i class="fas fa-star me-2"></i>System Ratings
                                <?php if (($rating_stats['total_ratings'] ?? 0) > 0): ?>
                                    <span class="badge bg-warning float-end"><?php echo $rating_stats['total_ratings']; ?></span>
                                <?php endif; ?>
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
                    <h1 class="h2">Admin Dashboard</h1>
                </div>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card text-white bg-primary mb-3">
                            <div class="card-body">
                                <h5 class="card-title">Total Users</h5>
                                <h2><?php echo $stats['users']['total'] ?? 0; ?></h2>
                                <small>
                                    H:<?php echo $stats['users']['households'] ?? 0; ?> 
                                    A:<?php echo $stats['users']['agents'] ?? 0; ?> 
                                    R:<?php echo $stats['users']['recyclers'] ?? 0; ?>
                                    S:<?php echo $stats['users']['staff'] ?? 0; ?>
                                </small>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-success mb-3">
                            <div class="card-body">
                                <h5 class="card-title">Total Reports</h5>
                                <h2><?php echo $stats['reports']['total'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-warning mb-3">
                            <div class="card-body">
                                <h5 class="card-title">Pending Reports</h5>
                                <h2><?php echo $stats['reports']['pending'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-info mb-3">
                            <div class="card-body">
                                <h5 class="card-title">Active Stations</h5>
                                <h2><?php echo $stations_count; ?></h2>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Agent Ratings Summary -->
                <?php if (($agent_rating_stats['total_reviews'] ?? 0) > 0): ?>
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="card border-warning h-100">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0"><i class="fas fa-star me-2"></i>Agent Ratings Overview</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6 text-center">
                                        <h1 class="text-warning display-3"><?php echo number_format($agent_rating_stats['avg_rating'] ?? 0, 1); ?></h1>
                                        <div class="text-warning mb-2">
                                            <?php 
                                            $avg = round($agent_rating_stats['avg_rating'] ?? 0);
                                            for ($i = 1; $i <= 5; $i++): 
                                            ?>
                                                <i class="fas fa-star<?php echo $i <= $avg ? '' : '-o'; ?> fa-2x"></i>
                                            <?php endfor; ?>
                                        </div>
                                        <p><strong><?php echo $agent_rating_stats['total_reviews'] ?? 0; ?></strong> total reviews</p>
                                        <p><strong><?php echo $agent_rating_stats['agents_rated'] ?? 0; ?></strong> agents rated</p>
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Rating Distribution</h6>
                                        <?php
                                        $rating_counts = [
                                            5 => $agent_rating_stats['five_star'] ?? 0,
                                            4 => $agent_rating_stats['four_star'] ?? 0,
                                            3 => $agent_rating_stats['three_star'] ?? 0,
                                            2 => $agent_rating_stats['two_star'] ?? 0,
                                            1 => $agent_rating_stats['one_star'] ?? 0
                                        ];
                                        $total = $agent_rating_stats['total_reviews'] ?? 1;
                                        
                                        foreach ($rating_counts as $stars => $count):
                                            $percentage = $total > 0 ? round(($count / $total) * 100) : 0;
                                        ?>
                                        <div class="d-flex align-items-center mb-2">
                                            <span style="width: 50px;"><?php echo $stars; ?> ★</span>
                                            <div class="progress flex-grow-1 mx-2" style="height: 8px;">
                                                <div class="progress-bar bg-warning" style="width: <?php echo $percentage; ?>%"></div>
                                            </div>
                                            <span style="width: 40px;"><?php echo $count; ?></span>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Top Rated Agents -->
                    <div class="col-md-6">
                        <div class="card border-success h-100">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-trophy me-2"></i>Top Rated Agents</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($top_agents)): ?>
                                    <p class="text-muted text-center py-3">No agent ratings yet.</p>
                                <?php else: ?>
                                    <?php foreach ($top_agents as $index => $agent): ?>
                                    <div class="d-flex align-items-center mb-3 pb-2 border-bottom">
                                        <div class="me-3">
                                            <span class="badge bg-<?php 
                                                echo $index == 0 ? 'warning' : 
                                                    ($index == 1 ? 'secondary' : 
                                                    ($index == 2 ? 'bronze' : 'light')); 
                                            ?> p-2" style="font-size: 1rem;">
                                                #<?php echo $index + 1; ?>
                                            </span>
                                        </div>
                                        <div class="flex-grow-1">
                                            <h6 class="mb-1"><?php echo htmlspecialchars($agent['full_name']); ?></h6>
                                            <div class="text-warning small">
                                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                                    <i class="fas fa-star<?php echo $i <= round($agent['avg_rating']) ? '' : '-o'; ?>"></i>
                                                <?php endfor; ?>
                                                <span class="text-muted ms-2">(<?php echo $agent['review_count']; ?> reviews)</span>
                                            </div>
                                            <small class="text-muted">
                                                P: <?php echo number_format($agent['avg_punctuality'], 1); ?> | 
                                                Pr: <?php echo number_format($agent['avg_professionalism'], 1); ?> | 
                                                C: <?php echo number_format($agent['avg_communication'], 1); ?>
                                            </small>
                                        </div>
                                        <a href="view_agent.php?id=<?php echo $agent['user_id']; ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </div>
                                    <?php endforeach; ?>
                                    <div class="text-center mt-2">
                                        <a href="agent_ratings.php" class="btn btn-sm btn-outline-success">View All Agent Ratings</a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Recent Agent Reviews -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-comments me-2"></i>Recent Agent Reviews</h5>
                            </div>
                            <div class="card-body">
                                <?php if (empty($recent_reviews)): ?>
                                    <p class="text-muted text-center py-3">No agent reviews yet.</p>
                                <?php else: ?>
                                    <div class="table-responsive">
                                        <table class="table table-hover">
                                            <thead>
                                                <tr>
                                                    <th>Date</th>
                                                    <th>Agent</th>
                                                    <th>Reviewed By</th>
                                                    <th>Rating</th>
                                                    <th>P</th>
                                                    <th>Pr</th>
                                                    <th>C</th>
                                                    <th>Review</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <?php foreach ($recent_reviews as $review): ?>
                                                <tr>
                                                    <td><?php echo formatDate($review['review_date'], 'd M Y'); ?></td>
                                                    <td>
                                                        <strong><?php echo htmlspecialchars($review['agent_name']); ?></strong>
                                                        <br><small>@<?php echo htmlspecialchars($review['agent_username']); ?></small>
                                                    </td>
                                                    <td>
                                                        <?php echo htmlspecialchars($review['reviewer_name']); ?>
                                                        <br><small class="badge bg-<?php 
                                                            echo $review['reviewer_type'] == 'household' ? 'info' : 
                                                                ($review['reviewer_type'] == 'agent' ? 'warning' : 'success'); 
                                                        ?>">
                                                            <?php echo ucfirst($review['reviewer_type']); ?>
                                                        </small>
                                                    </td>
                                                    <td>
                                                        <span class="badge bg-<?php 
                                                            echo $review['rating'] >= 4 ? 'success' : 
                                                                ($review['rating'] >= 3 ? 'warning' : 'danger'); 
                                                        ?> p-2">
                                                            <?php echo $review['rating']; ?>/5
                                                        </span>
                                                    </td>
                                                    <td><?php echo $review['punctuality']; ?></td>
                                                    <td><?php echo $review['professionalism']; ?></td>
                                                    <td><?php echo $review['communication']; ?></td>
                                                    <td>
                                                        <?php if ($review['review']): ?>
                                                            <small><?php echo htmlspecialchars(substr($review['review'], 0, 30)); ?>...</small>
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
                    </div>
                </div>
                <?php endif; ?>

                <!-- System Ratings Summary -->
                <?php if (($rating_stats['total_ratings'] ?? 0) > 0): ?>
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card border-warning">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0"><i class="fas fa-star me-2"></i>System Rating Distribution</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php
                                    $sys_ratings = [
                                        5 => $rating_stats['five_star'] ?? 0,
                                        4 => $rating_stats['four_star'] ?? 0,
                                        3 => $rating_stats['three_star'] ?? 0,
                                        2 => $rating_stats['two_star'] ?? 0,
                                        1 => $rating_stats['one_star'] ?? 0
                                    ];
                                    $sys_total = $rating_stats['total_ratings'] ?? 1;
                                    
                                    foreach ($sys_ratings as $stars => $count):
                                        $percentage = $sys_total > 0 ? round(($count / $sys_total) * 100) : 0;
                                    ?>
                                    <div class="col-md-2 offset-md-1">
                                        <div class="text-center">
                                            <h3 class="text-warning"><?php echo $stars; ?> ★</h3>
                                            <h4><?php echo $count; ?></h4>
                                            <small class="text-muted"><?php echo $percentage; ?>%</small>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                    <div class="col-md-2">
                                        <div class="text-center">
                                            <h3 class="text-primary">Avg</h3>
                                            <h2><?php echo number_format($rating_stats['avg_rating'] ?? 0, 1); ?></h2>
                                            <small class="text-muted">/5</small>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-center mt-3">
                                    <a href="system_ratings.php" class="btn btn-sm btn-outline-warning">View Detailed System Ratings</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Pending Approval Alert -->
                <?php if ($pending_count > 0): ?>
                <div class="alert alert-warning alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-triangle me-2"></i>
                    <strong>Pending Approvals!</strong> There are <?php echo $pending_count; ?> agent(s)/recycler(s)/staff waiting for approval.
                    <a href="approve_users.php" class="alert-link">Go to Approve Users</a>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>

                <!-- Recent Reports -->
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Recent Reports</h5>
                        <a href="manage_reports.php" class="btn btn-sm btn-primary">View All</a>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Date</th>
                                        <th>Reporter</th>
                                        <th>Category</th>
                                        <th>Quantity</th>
                                        <th>Status</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_reports as $report): ?>
                                    <tr>
                                        <td><?php echo formatDate($report['created_at'], 'd M Y'); ?></td>
                                        <td><?php echo htmlspecialchars($report['full_name']); ?></td>
                                        <td><?php echo htmlspecialchars($report['category_name']); ?></td>
                                        <td><?php echo $report['quantity'] . ' ' . $report['quantity_unit']; ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo getStatusBadgeClass($report['status']); ?>">
                                                <?php echo ucfirst($report['status']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="view_report.php?id=<?php echo $report['report_id']; ?>" 
                                               class="btn btn-sm btn-outline-primary">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                            <a href="assign_collection.php?report_id=<?php echo $report['report_id']; ?>" 
                                               class="btn btn-sm btn-outline-success">
                                                <i class="fas fa-tasks"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Recent Users -->
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Recent Users</h5>
                        <a href="manage_users.php" class="btn btn-sm btn-primary">Manage Users</a>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Joined</th>
                                        <th>Username</th>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Type</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_users as $user): ?>
                                    <tr>
                                        <td><?php echo formatDate($user['created_at'], 'd M Y'); ?></td>
                                        <td><?php echo htmlspecialchars($user['username']); ?></td>
                                        <td><?php echo htmlspecialchars($user['full_name']); ?></td>
                                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                                        <td>
                                            <span class="badge bg-<?php 
                                                echo $user['user_type'] == 'agent' ? 'warning' : 
                                                    ($user['user_type'] == 'recycler' ? 'success' : 
                                                    ($user['user_type'] == 'station_staff' ? 'info' : 'primary')); 
                                            ?> text-white">
                                                <?php 
                                                if ($user['user_type'] == 'station_staff') {
                                                    echo 'Staff';
                                                } else {
                                                    echo ucfirst($user['user_type']); 
                                                }
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="badge bg-success">Active</span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>