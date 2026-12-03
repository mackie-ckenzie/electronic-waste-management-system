<?php
require_once '../includes/functions.php';
requireRole('agent');

$page_title = 'Agent Dashboard';
$user = getUserById($_SESSION['user_id']);
$db = getDB();

// Check if user has rated the system
$rated_check = $db->prepare("SELECT system_rating_id FROM system_ratings WHERE user_id = ?");
$rated_check->bind_param("i", $_SESSION['user_id']);
$rated_check->execute();
$has_rated = $rated_check->get_result()->num_rows > 0;

// Get statistics
$stats = [];

// Total assignments
$stmt = $db->prepare("
    SELECT COUNT(*) as total 
    FROM assignments 
    WHERE agent_id = ?
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$stats['total'] = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

// Assignments by status
$stmt = $db->prepare("
    SELECT 
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed
    FROM assignments 
    WHERE agent_id = ?
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$stats['by_status'] = $stmt->get_result()->fetch_assoc();
$stmt->close();

// This week's assignments
$stmt = $db->prepare("
    SELECT COUNT(*) as count 
    FROM assignments 
    WHERE agent_id = ? 
    AND WEEK(assigned_date) = WEEK(NOW()) 
    AND YEAR(assigned_date) = YEAR(NOW())
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$stats['this_week'] = $stmt->get_result()->fetch_assoc()['count'];
$stmt->close();

// Average completion time
$stmt = $db->prepare("
    SELECT AVG(TIMESTAMPDIFF(HOUR, assigned_date, completed_date)) as avg_time
    FROM assignments 
    WHERE agent_id = ? AND status = 'completed' AND completed_date IS NOT NULL
");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$stats['avg_completion_time'] = $stmt->get_result()->fetch_assoc()['avg_time'];
$stmt->close();

// Get agent's ratings
$rating_stmt = $db->prepare("
    SELECT 
        COUNT(*) as total_ratings,
        AVG(rating) as avg_rating,
        AVG(punctuality) as avg_punctuality,
        AVG(professionalism) as avg_professionalism,
        AVG(communication) as avg_communication,
        SUM(CASE WHEN rating = 5 THEN 1 ELSE 0 END) as five_star,
        SUM(CASE WHEN rating = 4 THEN 1 ELSE 0 END) as four_star,
        SUM(CASE WHEN rating = 3 THEN 1 ELSE 0 END) as three_star,
        SUM(CASE WHEN rating = 2 THEN 1 ELSE 0 END) as two_star,
        SUM(CASE WHEN rating = 1 THEN 1 ELSE 0 END) as one_star
    FROM agent_ratings 
    WHERE agent_id = ?
");
$rating_stmt->bind_param("i", $_SESSION['user_id']);
$rating_stmt->execute();
$ratings = $rating_stmt->get_result()->fetch_assoc();

// Get recent reviews
$reviews_stmt = $db->prepare("
    SELECT ar.*, u.full_name as reviewer_name, c.category_name, ar.created_at
    FROM agent_ratings ar
    JOIN users u ON ar.user_id = u.user_id
    JOIN assignments a ON ar.assignment_id = a.assignment_id
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    WHERE ar.agent_id = ?
    ORDER BY ar.created_at DESC
    LIMIT 5
");
$reviews_stmt->bind_param("i", $_SESSION['user_id']);
$reviews_stmt->execute();
$recent_reviews = $reviews_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get pending assignments (highest priority)
$pending = $db->prepare("
    SELECT 
        a.*,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        r.description,
        r.pickup_address,
        r.preferred_date,
        r.preferred_time,
        c.category_name,
        c.hazard_level,
        u.full_name as reporter_name,
        u.phone as reporter_phone,
        u.address as reporter_address,
        DATEDIFF(NOW(), a.assigned_date) as days_waiting
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    WHERE a.agent_id = ? AND a.status IN ('pending', 'in_progress')
    ORDER BY 
        CASE c.hazard_level
            WHEN 'high' THEN 1
            WHEN 'medium' THEN 2
            WHEN 'low' THEN 3
        END,
        a.scheduled_date ASC,
        a.assigned_date ASC
    LIMIT 10
");
$pending->bind_param("i", $_SESSION['user_id']);
$pending->execute();
$pending_assignments = $pending->get_result()->fetch_all(MYSQLI_ASSOC);

// Get recent assignments
$recent = $db->prepare("
    SELECT 
        a.*,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        c.category_name,
        u.full_name as reporter_name,
        DATE(a.completed_date) as completed_date_only
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON r.user_id = u.user_id
    WHERE a.agent_id = ? AND a.status = 'completed'
    ORDER BY a.completed_date DESC
    LIMIT 5
");
$recent->bind_param("i", $_SESSION['user_id']);
$recent->execute();
$recent_assignments = $recent->get_result()->fetch_all(MYSQLI_ASSOC);

// Get performance metrics for charts
$monthly_data = $db->prepare("
    SELECT 
        DATE_FORMAT(assigned_date, '%Y-%m') as month,
        COUNT(*) as total,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed
    FROM assignments
    WHERE agent_id = ? AND assigned_date >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(assigned_date, '%Y-%m')
    ORDER BY month DESC
");
$monthly_data->bind_param("i", $_SESSION['user_id']);
$monthly_data->execute();
$performance_data = $monthly_data->get_result()->fetch_all(MYSQLI_ASSOC);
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
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-dark sidebar">
                <div class="position-sticky pt-3">
                    <div class="text-center text-white mb-4">
                        <h5><?php echo APP_NAME; ?></h5>
                        <small>Welcome, <?php echo htmlspecialchars($user['full_name']); ?></small>
                    </div>
                    <ul class="nav flex-column">
                        <li class="nav-item">
                            <a class="nav-link active" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="my_assignments.php">
                                <i class="fas fa-tasks me-2"></i>My Assignments
                                <?php if (($stats['by_status']['pending'] ?? 0) > 0): ?>
                                    <span class="badge bg-danger float-end"><?php echo $stats['by_status']['pending']; ?></span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="collection_history.php">
                                <i class="fas fa-history me-2"></i>Collection History
                            </a>
                        </li>
                        <!-- Recycling Stations Link -->
                        <li class="nav-item">
                            <a class="nav-link" href="../stations.php">
                                <i class="fas fa-building me-2"></i>Recycling Stations
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../users/rate_system.php">
                                <i class="fas fa-star me-2"></i>Rate System
                                <?php if (!$has_rated): ?>
                                    <span class="badge bg-warning float-end">+20</span>
                                <?php endif; ?>
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../users/referrals.php">
                                <i class="fas fa-users me-2"></i>Refer & Earn
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="../users/points.php">
                                <i class="fas fa-coins me-2"></i>My Points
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
                    <h1 class="h2">Agent Dashboard</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <a href="my_assignments.php" class="btn btn-sm btn-success me-2">
                            <i class="fas fa-tasks"></i> View All Assignments
                        </a>
                        <a href="collection_history.php" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-history"></i> Collection History
                        </a>
                    </div>
                </div>

                <!-- Rating Banner -->
                <?php if (!$has_rated): ?>
                <div class="alert alert-info alert-dismissible fade show mb-4" role="alert">
                    <i class="fas fa-star me-2"></i>
                    <strong>Help us improve!</strong> 
                    <a href="../users/rate_system.php" class="alert-link">Rate the EWMS system</a> and earn 20 points!
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php endif; ?>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card text-white bg-primary">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Total Assignments</h6>
                                        <h2 class="mb-0"><?php echo $stats['total']; ?></h2>
                                    </div>
                                    <i class="fas fa-clipboard-list fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-warning">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Pending</h6>
                                        <h2 class="mb-0"><?php echo $stats['by_status']['pending'] ?? 0; ?></h2>
                                    </div>
                                    <i class="fas fa-clock fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-info">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">In Progress</h6>
                                        <h2 class="mb-0"><?php echo $stats['by_status']['in_progress'] ?? 0; ?></h2>
                                    </div>
                                    <i class="fas fa-truck fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-success">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <h6 class="card-title">Completed</h6>
                                        <h2 class="mb-0"><?php echo $stats['by_status']['completed'] ?? 0; ?></h2>
                                    </div>
                                    <i class="fas fa-check-circle fa-3x opacity-50"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Ratings Summary Card -->
                <?php if ($ratings['total_ratings'] > 0): ?>
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card border-warning">
                            <div class="card-header bg-warning text-white">
                                <h5 class="mb-0"><i class="fas fa-star me-2"></i>Your Performance Ratings</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-3 text-center">
                                        <h1 class="text-warning display-4"><?php echo number_format($ratings['avg_rating'], 1); ?></h1>
                                        <div class="text-warning mb-2">
                                            <?php 
                                            $avg = round($ratings['avg_rating']);
                                            for ($i = 1; $i <= 5; $i++): 
                                            ?>
                                                <i class="fas fa-star<?php echo $i <= $avg ? '' : '-o'; ?> fa-2x"></i>
                                            <?php endfor; ?>
                                        </div>
                                        <p class="mb-0"><strong><?php echo $ratings['total_ratings']; ?></strong> total reviews</p>
                                    </div>
                                    <div class="col-md-3">
                                        <h6>Punctuality</h6>
                                        <div class="d-flex align-items-center mb-3">
                                            <div class="text-warning me-2">
                                                <?php 
                                                $punct = round($ratings['avg_punctuality']);
                                                for ($i = 1; $i <= 5; $i++): 
                                                ?>
                                                    <i class="fas fa-star<?php echo $i <= $punct ? '' : '-o'; ?>"></i>
                                                <?php endfor; ?>
                                            </div>
                                            <span class="badge bg-secondary"><?php echo number_format($ratings['avg_punctuality'], 1); ?></span>
                                        </div>
                                        
                                        <h6>Professionalism</h6>
                                        <div class="d-flex align-items-center mb-3">
                                            <div class="text-warning me-2">
                                                <?php 
                                                $prof = round($ratings['avg_professionalism']);
                                                for ($i = 1; $i <= 5; $i++): 
                                                ?>
                                                    <i class="fas fa-star<?php echo $i <= $prof ? '' : '-o'; ?>"></i>
                                                <?php endfor; ?>
                                            </div>
                                            <span class="badge bg-secondary"><?php echo number_format($ratings['avg_professionalism'], 1); ?></span>
                                        </div>
                                        
                                        <h6>Communication</h6>
                                        <div class="d-flex align-items-center">
                                            <div class="text-warning me-2">
                                                <?php 
                                                $comm = round($ratings['avg_communication']);
                                                for ($i = 1; $i <= 5; $i++): 
                                                ?>
                                                    <i class="fas fa-star<?php echo $i <= $comm ? '' : '-o'; ?>"></i>
                                                <?php endfor; ?>
                                            </div>
                                            <span class="badge bg-secondary"><?php echo number_format($ratings['avg_communication'], 1); ?></span>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <h6>Rating Distribution</h6>
                                        <?php
                                        $rating_counts = [
                                            5 => $ratings['five_star'] ?? 0,
                                            4 => $ratings['four_star'] ?? 0,
                                            3 => $ratings['three_star'] ?? 0,
                                            2 => $ratings['two_star'] ?? 0,
                                            1 => $ratings['one_star'] ?? 0
                                        ];
                                        
                                        foreach ($rating_counts as $stars => $count):
                                            $percentage = $ratings['total_ratings'] > 0 ? round(($count / $ratings['total_ratings']) * 100) : 0;
                                        ?>
                                        <div class="d-flex align-items-center mb-2">
                                            <span style="width: 60px;"><?php echo $stars; ?> star</span>
                                            <div class="progress flex-grow-1 mx-2" style="height: 8px;">
                                                <div class="progress-bar bg-warning" style="width: <?php echo $percentage; ?>%"></div>
                                            </div>
                                            <span style="width: 40px;"><?php echo $count; ?></span>
                                        </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                
                                <?php if (!empty($recent_reviews)): ?>
                                <hr>
                                <h6 class="mb-3">Recent Reviews</h6>
                                <div class="row">
                                    <?php foreach ($recent_reviews as $review): ?>
                                    <div class="col-md-6 mb-3">
                                        <div class="card bg-light">
                                            <div class="card-body py-2">
                                                <div class="d-flex justify-content-between">
                                                    <strong><?php echo htmlspecialchars($review['reviewer_name']); ?></strong>
                                                    <small class="text-muted"><?php echo formatDate($review['created_at'], 'd M Y'); ?></small>
                                                </div>
                                                <div class="text-warning small mb-2">
                                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                                        <i class="fas fa-star<?php echo $i <= $review['rating'] ? '' : '-o'; ?>"></i>
                                                    <?php endfor; ?>
                                                </div>
                                                <?php if ($review['review']): ?>
                                                    <p class="small mb-0">"<?php echo htmlspecialchars(substr($review['review'], 0, 100)) . (strlen($review['review']) > 100 ? '...' : ''); ?>"</p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Second Row Stats -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6 class="card-title text-muted">This Week's Assignments</h6>
                                <h3><?php echo $stats['this_week']; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6 class="card-title text-muted">Avg Completion Time</h6>
                                <h3><?php echo $stats['avg_completion_time'] ? round($stats['avg_completion_time'], 1) . ' hours' : 'N/A'; ?></h3>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card bg-light">
                            <div class="card-body">
                                <h6 class="card-title text-muted">Completion Rate</h6>
                                <?php 
                                $completion_rate = $stats['total'] > 0 
                                    ? round(($stats['by_status']['completed'] / $stats['total']) * 100, 1) 
                                    : 0;
                                ?>
                                <h3><?php echo $completion_rate; ?>%</h3>
                                <div class="progress mt-2">
                                    <div class="progress-bar bg-success" style="width: <?php echo $completion_rate; ?>%"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Performance Chart -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Monthly Performance (Last 6 Months)</h5>
                            </div>
                            <div class="card-body">
                                <canvas id="performanceChart" style="height: 300px;"></canvas>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pending Assignments -->
                <div class="card mb-4">
                    <div class="card-header bg-warning text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-clock me-2"></i>Priority Assignments</h5>
                        <a href="my_assignments.php" class="btn btn-sm btn-light">View All</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($pending_assignments)): ?>
                            <p class="text-muted text-center py-3">No pending assignments. Great job!</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Priority</th>
                                            <th>Category</th>
                                            <th>Hazard</th>
                                            <th>Reporter</th>
                                            <th>Address</th>
                                            <th>Scheduled</th>
                                            <th>Waiting</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($pending_assignments as $assignment): ?>
                                        <tr class="<?php 
                                            echo $assignment['hazard_level'] == 'high' ? 'table-danger' : 
                                                ($assignment['days_waiting'] > 3 ? 'table-warning' : ''); 
                                        ?>">
                                            <td>
                                                <?php if ($assignment['hazard_level'] == 'high'): ?>
                                                    <span class="badge bg-danger">High Priority</span>
                                                <?php elseif ($assignment['hazard_level'] == 'medium'): ?>
                                                    <span class="badge bg-warning">Medium</span>
                                                <?php else: ?>
                                                    <span class="badge bg-success">Low</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <strong><?php echo htmlspecialchars($assignment['category_name']); ?></strong>
                                                <br><small><?php echo $assignment['quantity'] . ' ' . $assignment['quantity_unit']; ?></small>
                                            </td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $assignment['hazard_level'] == 'high' ? 'danger' : 
                                                        ($assignment['hazard_level'] == 'medium' ? 'warning' : 'success'); 
                                                ?>">
                                                    <?php echo ucfirst($assignment['hazard_level']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php echo htmlspecialchars($assignment['reporter_name']); ?>
                                                <br><small><?php echo $assignment['reporter_phone']; ?></small>
                                            </td>
                                            <td>
                                                <small><?php echo htmlspecialchars(substr($assignment['pickup_address'], 0, 30)); ?>...</small>
                                            </td>
                                            <td>
                                                <?php 
                                                if ($assignment['scheduled_date']) {
                                                    echo formatDate($assignment['scheduled_date'], 'd M Y');
                                                    if ($assignment['scheduled_time']) {
                                                        echo '<br><small>' . $assignment['scheduled_time'] . '</small>';
                                                    }
                                                } else {
                                                    echo 'Not scheduled';
                                                }
                                                ?>
                                            </td>
                                            <td>
                                                <?php echo $assignment['days_waiting']; ?> days
                                            </td>
                                            <td>
                                                <a href="update_status.php?id=<?php echo $assignment['assignment_id']; ?>" 
                                                   class="btn btn-sm btn-success">
                                                    <i class="fas fa-edit"></i> Update
                                                </a>
                                                <a href="view_assignment.php?id=<?php echo $assignment['assignment_id']; ?>" 
                                                   class="btn btn-sm btn-outline-info">
                                                    <i class="fas fa-eye"></i>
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

                <!-- Recent Completions -->
                <div class="card">
                    <div class="card-header bg-success text-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0"><i class="fas fa-check-circle me-2"></i>Recent Completions</h5>
                        <a href="collection_history.php" class="btn btn-sm btn-light">View History</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recent_assignments)): ?>
                            <p class="text-muted text-center py-3">No completed assignments yet.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date Completed</th>
                                            <th>Category</th>
                                            <th>Quantity</th>
                                            <th>Reporter</th>
                                            <th>Notes</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_assignments as $assignment): ?>
                                        <tr>
                                            <td><?php echo formatDate($assignment['completed_date'], 'd M Y'); ?></td>
                                            <td><?php echo htmlspecialchars($assignment['category_name']); ?></td>
                                            <td><?php echo $assignment['quantity'] . ' ' . $assignment['quantity_unit']; ?></td>
                                            <td><?php echo htmlspecialchars($assignment['reporter_name']); ?></td>
                                            <td>
                                                <?php if ($assignment['completion_notes']): ?>
                                                    <small><?php echo htmlspecialchars(substr($assignment['completion_notes'], 0, 30)); ?>...</small>
                                                <?php else: ?>
                                                    <span class="text-muted">-</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <a href="view_assignment.php?id=<?php echo $assignment['assignment_id']; ?>" 
                                                   class="btn btn-sm btn-outline-secondary">
                                                    <i class="fas fa-eye"></i> View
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Performance Chart
        new Chart(document.getElementById('performanceChart'), {
            type: 'line',
            data: {
                labels: <?php echo json_encode(array_reverse(array_column($performance_data, 'month'))); ?>,
                datasets: [{
                    label: 'Total Assignments',
                    data: <?php echo json_encode(array_reverse(array_column($performance_data, 'total'))); ?>,
                    borderColor: '#ffc107',
                    backgroundColor: 'rgba(255, 193, 7, 0.1)',
                    tension: 0.1,
                    fill: true
                }, {
                    label: 'Completed',
                    data: <?php echo json_encode(array_reverse(array_column($performance_data, 'completed'))); ?>,
                    borderColor: '#28a745',
                    backgroundColor: 'rgba(40, 167, 69, 0.1)',
                    tension: 0.1,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
    </script>
</body>
</html>