<?php
require_once '../includes/functions.php';
requireRole('admin');

$page_title = 'Agent Ratings';
$db = getDB();

// Get all agents with their ratings
$agents = $db->query("
    SELECT 
        u.user_id,
        u.username,
        u.full_name,
        u.email,
        u.phone,
        u.avg_rating,
        u.total_ratings,
        COUNT(ar.rating_id) as actual_review_count,
        AVG(ar.punctuality) as avg_punctuality,
        AVG(ar.professionalism) as avg_professionalism,
        AVG(ar.communication) as avg_communication
    FROM users u
    LEFT JOIN agent_ratings ar ON u.user_id = ar.agent_id
    WHERE u.user_type = 'agent'
    GROUP BY u.user_id
    ORDER BY u.avg_rating DESC, u.total_ratings DESC
")->fetch_all(MYSQLI_ASSOC);

// Get recent reviews
$recent_reviews = $db->query("
    SELECT 
        ar.*,
        u.full_name as agent_name,
        reviewer.full_name as reviewer_name,
        DATE(ar.created_at) as review_date
    FROM agent_ratings ar
    JOIN users u ON ar.agent_id = u.user_id
    JOIN users reviewer ON ar.user_id = reviewer.user_id
    ORDER BY ar.created_at DESC
    LIMIT 20
")->fetch_all(MYSQLI_ASSOC);

// Get statistics
$stats = $db->query("
    SELECT 
        COUNT(DISTINCT agent_id) as agents_with_ratings,
        COUNT(*) as total_reviews,
        AVG(rating) as overall_avg_rating
    FROM agent_ratings
")->fetch_assoc();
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
                            <a class="nav-link active" href="agent_ratings.php">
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
                    <h1 class="h2">Agent Ratings</h1>
                </div>

                <!-- Statistics -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="card text-white bg-primary">
                            <div class="card-body">
                                <h6 class="card-title">Agents with Ratings</h6>
                                <h2 class="mb-0"><?php echo $stats['agents_with_ratings'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card text-white bg-success">
                            <div class="card-body">
                                <h6 class="card-title">Total Reviews</h6>
                                <h2 class="mb-0"><?php echo $stats['total_reviews'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card text-white bg-info">
                            <div class="card-body">
                                <h6 class="card-title">Overall Average</h6>
                                <h2 class="mb-0"><?php echo number_format($stats['overall_avg_rating'] ?? 0, 1); ?></h2>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Agents Ratings Table -->
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0">Agent Performance Ratings</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($agents)): ?>
                            <p class="text-muted text-center py-4">No agents found.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Agent</th>
                                            <th>Overall Rating</th>
                                            <th>Reviews</th>
                                            <th>Punctuality</th>
                                            <th>Professionalism</th>
                                            <th>Communication</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($agents as $agent): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars($agent['full_name']); ?></strong>
                                                <br><small><?php echo htmlspecialchars($agent['email']); ?></small>
                                            </td>
                                            <td class="text-center">
                                                <h4 class="text-warning mb-0"><?php echo number_format($agent['avg_rating'] ?? 0, 1); ?></h4>
                                                <div class="text-warning small">
                                                    <?php 
                                                    $avg = round($agent['avg_rating'] ?? 0);
                                                    for ($i = 1; $i <= 5; $i++): 
                                                    ?>
                                                        <i class="fas fa-star<?php echo $i <= $avg ? '' : '-o'; ?>"></i>
                                                    <?php endfor; ?>
                                                </div>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-info"><?php echo $agent['actual_review_count'] ?? 0; ?></span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-<?php 
                                                    $p = $agent['avg_punctuality'] ?? 0;
                                                    echo $p >= 4 ? 'success' : ($p >= 3 ? 'warning' : 'danger'); 
                                                ?>">
                                                    <?php echo number_format($p, 1); ?>
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-<?php 
                                                    $pr = $agent['avg_professionalism'] ?? 0;
                                                    echo $pr >= 4 ? 'success' : ($pr >= 3 ? 'warning' : 'danger'); 
                                                ?>">
                                                    <?php echo number_format($pr, 1); ?>
                                                </span>
                                            </td>
                                            <td class="text-center">
                                                <span class="badge bg-<?php 
                                                    $c = $agent['avg_communication'] ?? 0;
                                                    echo $c >= 4 ? 'success' : ($c >= 3 ? 'warning' : 'danger'); 
                                                ?>">
                                                    <?php echo number_format($c, 1); ?>
                                                </span>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Recent Reviews -->
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0">Recent Reviews</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recent_reviews)): ?>
                            <p class="text-muted text-center py-3">No reviews yet.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-sm">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Agent</th>
                                            <th>Reviewer</th>
                                            <th>Rating</th>
                                            <th>Review</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($recent_reviews as $review): ?>
                                        <tr>
                                            <td><?php echo formatDate($review['review_date'], 'd M Y'); ?></td>
                                            <td><strong><?php echo htmlspecialchars($review['agent_name']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($review['reviewer_name']); ?></td>
                                            <td>
                                                <span class="badge bg-<?php 
                                                    echo $review['rating'] >= 4 ? 'success' : 
                                                        ($review['rating'] >= 3 ? 'warning' : 'danger'); 
                                                ?>">
                                                    <?php echo $review['rating']; ?>/5
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($review['review']): ?>
                                                    <small><?php echo htmlspecialchars(substr($review['review'], 0, 50)); ?>...</small>
                                                <?php else: ?>
                                                    <span class="text-muted">No written review</span>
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