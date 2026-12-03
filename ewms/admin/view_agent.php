<?php
require_once '../includes/functions.php';
requireRole('admin');

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: agent_ratings.php');
    exit();
}

$agent_id = (int)$_GET['id'];
$db = getDB();

// Get agent details
$agent = $db->prepare("
    SELECT user_id, username, full_name, email, phone, created_at, avg_rating, total_ratings
    FROM users
    WHERE user_id = ? AND user_type = 'agent'
");
$agent->bind_param("i", $agent_id);
$agent->execute();
$agent_data = $agent->get_result()->fetch_assoc();

if (!$agent_data) {
    header('Location: agent_ratings.php');
    exit();
}

// Get all reviews for this agent
$reviews = $db->prepare("
    SELECT 
        ar.*,
        u.full_name as reviewer_name,
        u.user_type as reviewer_type,
        c.category_name,
        DATE(ar.created_at) as review_date
    FROM agent_ratings ar
    JOIN users u ON ar.user_id = u.user_id
    LEFT JOIN assignments a ON ar.assignment_id = a.assignment_id
    LEFT JOIN e_waste_reports r ON a.report_id = r.report_id
    LEFT JOIN categories c ON r.category_id = c.category_id
    WHERE ar.agent_id = ?
    ORDER BY ar.created_at DESC
");
$reviews->bind_param("i", $agent_id);
$reviews->execute();
$agent_reviews = $reviews->get_result()->fetch_all(MYSQLI_ASSOC);

// Get rating statistics
$stats = $db->prepare("
    SELECT 
        COUNT(*) as total_reviews,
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
$stats->bind_param("i", $agent_id);
$stats->execute();
$rating_stats = $stats->get_result()->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agent Details - <?php echo htmlspecialchars($agent_data['full_name']); ?></title>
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
                            <a class="nav-link" href="agent_ratings.php">
                                <i class="fas fa-star me-2"></i>Agent Ratings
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
                    <h1 class="h2">Agent Details: <?php echo htmlspecialchars($agent_data['full_name']); ?></h1>
                    <a href="agent_ratings.php" class="btn btn-outline-secondary">
                        <i class="fas fa-arrow-left"></i> Back to Ratings
                    </a>
                </div>

                <!-- Agent Info Card -->
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Agent Information</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3">
                                <strong>Username:</strong>
                                <p><?php echo htmlspecialchars($agent_data['username']); ?></p>
                            </div>
                            <div class="col-md-3">
                                <strong>Email:</strong>
                                <p><?php echo htmlspecialchars($agent_data['email']); ?></p>
                            </div>
                            <div class="col-md-3">
                                <strong>Phone:</strong>
                                <p><?php echo htmlspecialchars($agent_data['phone'] ?? 'N/A'); ?></p>
                            </div>
                            <div class="col-md-3">
                                <strong>Member Since:</strong>
                                <p><?php echo formatDate($agent_data['created_at'], 'd M Y'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Rating Statistics -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="card text-white bg-success">
                            <div class="card-body">
                                <h6 class="card-title">Average Rating</h6>
                                <h2 class="mb-0"><?php echo number_format($rating_stats['avg_rating'] ?? 0, 1); ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-info">
                            <div class="card-body">
                                <h6 class="card-title">Total Reviews</h6>
                                <h2 class="mb-0"><?php echo $rating_stats['total_reviews'] ?? 0; ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-warning">
                            <div class="card-body">
                                <h6 class="card-title">Punctuality</h6>
                                <h2 class="mb-0"><?php echo number_format($rating_stats['avg_punctuality'] ?? 0, 1); ?></h2>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="card text-white bg-primary">
                            <div class="card-body">
                                <h6 class="card-title">Professionalism</h6>
                                <h2 class="mb-0"><?php echo number_format($rating_stats['avg_professionalism'] ?? 0, 1); ?></h2>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- All Reviews -->
                <div class="card">
                    <div class="card-header bg-info text-white">
                        <h5 class="mb-0">All Reviews (<?php echo count($agent_reviews); ?>)</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($agent_reviews)): ?>
                            <p class="text-muted text-center py-4">No reviews yet for this agent.</p>
                        <?php else: ?>
                            <?php foreach ($agent_reviews as $review): ?>
                            <div class="card mb-3">
                                <div class="card-body">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <h6 class="mb-1"><?php echo htmlspecialchars($review['reviewer_name']); ?></h6>
                                            <small class="text-muted">
                                                <?php echo ucfirst($review['reviewer_type']); ?> • 
                                                <?php echo formatDate($review['review_date'], 'd M Y'); ?>
                                                <?php if ($review['category_name']): ?> • 
                                                    Category: <?php echo $review['category_name']; ?>
                                                <?php endif; ?>
                                            </small>
                                        </div>
                                        <div class="text-warning">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <i class="fas fa-star<?php echo $i <= $review['rating'] ? '' : '-o'; ?>"></i>
                                            <?php endfor; ?>
                                        </div>
                                    </div>
                                    
                                    <div class="row mt-2">
                                        <div class="col-md-3">
                                            <small>Punctuality: 
                                                <span class="badge bg-<?php echo $review['punctuality'] >= 4 ? 'success' : 'warning'; ?>">
                                                    <?php echo $review['punctuality']; ?>/5
                                                </span>
                                            </small>
                                        </div>
                                        <div class="col-md-3">
                                            <small>Professionalism: 
                                                <span class="badge bg-<?php echo $review['professionalism'] >= 4 ? 'success' : 'warning'; ?>">
                                                    <?php echo $review['professionalism']; ?>/5
                                                </span>
                                            </small>
                                        </div>
                                        <div class="col-md-3">
                                            <small>Communication: 
                                                <span class="badge bg-<?php echo $review['communication'] >= 4 ? 'success' : 'warning'; ?>">
                                                    <?php echo $review['communication']; ?>/5
                                                </span>
                                            </small>
                                        </div>
                                    </div>
                                    
                                    <?php if ($review['review']): ?>
                                        <p class="mt-2 mb-0 p-2 bg-light rounded">
                                            "<?php echo nl2br(htmlspecialchars($review['review'])); ?>"
                                        </p>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>