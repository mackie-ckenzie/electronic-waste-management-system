<?php
require_once '../includes/functions.php';
requireLogin(); // Any logged-in user can view their points

$page_title = 'My Points';
$user = getUserById($_SESSION['user_id']);
$db = getDB();

// Get user points
$points_stmt = $db->prepare("SELECT total_points, lifetime_points FROM user_points WHERE user_id = ?");
$points_stmt->bind_param("i", $_SESSION['user_id']);
$points_stmt->execute();
$points = $points_stmt->get_result()->fetch_assoc();

// Get points history with pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 20;
$offset = ($page - 1) * $limit;

// Get total history count
$count_stmt = $db->prepare("SELECT COUNT(*) as total FROM points_history WHERE user_id = ?");
$count_stmt->bind_param("i", $_SESSION['user_id']);
$count_stmt->execute();
$total_records = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_records / $limit);

// Get points history
$history_stmt = $db->prepare("
    SELECT * FROM points_history 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT ? OFFSET ?
");
$history_stmt->bind_param("iii", $_SESSION['user_id'], $limit, $offset);
$history_stmt->execute();
$history = $history_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get points breakdown
$breakdown_stmt = $db->prepare("
    SELECT action, SUM(points) as total, COUNT(*) as count
    FROM points_history 
    WHERE user_id = ?
    GROUP BY action
    ORDER BY total DESC
");
$breakdown_stmt->bind_param("i", $_SESSION['user_id']);
$breakdown_stmt->execute();
$breakdown = $breakdown_stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Points earning rules
$earning_rules = [
    ['action' => 'REFERRAL_COMPLETED', 'points' => 50, 'description' => 'Friend registered via your referral'],
    ['action' => 'RATING_GIVEN', 'points' => 10, 'description' => 'Rated an agent after collection'],
    ['action' => 'SYSTEM_RATING', 'points' => 20, 'description' => 'Rated the overall system'],
    ['action' => 'REPORT_SUBMITTED', 'points' => 5, 'description' => 'Submitted an e-waste report'],
    ['action' => 'COLLECTION_COMPLETED', 'points' => 10, 'description' => 'Collection completed successfully']
];

// Get available rewards
$rewards = [
    ['name' => 'E-Waste Collection Voucher', 'points' => 100, 'description' => 'Free collection for your next e-waste'],
    ['name' => 'Environment Badge', 'points' => 200, 'description' => 'Special eco-warrior badge on your profile'],
    ['name' => 'Tree Planted', 'points' => 500, 'description' => 'We plant a tree in your name'],
    ['name' => 'Premium Support', 'points' => 1000, 'description' => 'Priority support for 6 months'],
    ['name' => 'Cash Reward', 'points' => 5000, 'description' => 'Ksh 1,000 cash reward']
];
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
    <style>
        .points-hero {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 20px;
            padding: 40px;
            margin-bottom: 30px;
        }
        .points-circle {
            width: 150px;
            height: 150px;
            background: rgba(255,255,255,0.2);
            border-radius: 50%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            margin: 0 auto;
            border: 3px solid white;
        }
        .points-number {
            font-size: 3.5rem;
            font-weight: bold;
            line-height: 1;
        }
        .points-label {
            font-size: 1rem;
            opacity: 0.9;
        }
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 5px 15px rgba(0,0,0,0.1);
            transition: transform 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .badge-points {
            background: #28a745;
            color: white;
            padding: 5px 15px;
            border-radius: 20px;
            font-weight: bold;
        }
        .reward-card {
            border: 2px solid #e0e0e0;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            transition: all 0.3s;
            position: relative;
            overflow: hidden;
        }
        .reward-card.affordable {
            border-color: #28a745;
            background: #f8fff9;
        }
        .reward-card.unaffordable {
            opacity: 0.7;
            filter: grayscale(50%);
        }
        .reward-points {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #ffc107;
            color: #212529;
            padding: 5px 10px;
            border-radius: 20px;
            font-weight: bold;
            font-size: 0.9rem;
        }
        .progress-points {
            height: 10px;
            border-radius: 5px;
        }
        .entry-positive {
            border-left: 4px solid #28a745;
        }
        .entry-negative {
            border-left: 4px solid #dc3545;
        }
    </style>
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
                            <a class="nav-link" href="dashboard.php">
                                <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="submit_report.php">
                                <i class="fas fa-plus-circle me-2"></i>Report E-Waste
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="my_reports.php">
                                <i class="fas fa-list me-2"></i>My Reports
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="track_status.php">
                                <i class="fas fa-truck me-2"></i>Track Collections
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="rate_system.php">
                                <i class="fas fa-star me-2"></i>Rate System
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="referrals.php">
                                <i class="fas fa-users me-2"></i>Refer & Earn
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link active" href="points.php">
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
                <!-- Points Hero Section -->
                <div class="points-hero">
                    <div class="row align-items-center">
                        <div class="col-md-4">
                            <div class="points-circle">
                                <span class="points-number"><?php echo number_format($points['total_points'] ?? 0); ?></span>
                                <span class="points-label">Available Points</span>
                            </div>
                        </div>
                        <div class="col-md-8">
                            <h2><i class="fas fa-coins me-2"></i>Your Points Dashboard</h2>
                            <p class="lead mb-3">You've earned <?php echo number_format($points['lifetime_points'] ?? 0); ?> points in total!</p>
                            <div class="row mt-4">
                                <div class="col-6">
                                    <div class="d-flex align-items-center">
                                        <i class="fas fa-trophy fa-2x me-3"></i>
                                        <div>
                                            <small>Current Level</small>
                                            <h4 class="mb-0">
                                                <?php 
                                                $level = floor(($points['lifetime_points'] ?? 0) / 100) + 1;
                                                echo "Level $level";
                                                ?>
                                            </h4>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="d-flex align-items-center">
                                        <i class="fas fa-rocket fa-2x me-3"></i>
                                        <div>
                                            <small>Next Level</small>
                                            <h4 class="mb-0"><?php echo ($level * 100); ?> points</h4>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="row mb-4">
                    <?php foreach ($breakdown as $item): ?>
                        <div class="col-md-3 mb-3">
                            <div class="stat-card">
                                <?php
                                $icon = 'fa-star';
                                $color = 'primary';
                                if ($item['action'] == 'REFERRAL_COMPLETED') {
                                    $icon = 'fa-users';
                                    $color = 'success';
                                } elseif ($item['action'] == 'RATING_GIVEN') {
                                    $icon = 'fa-thumbs-up';
                                    $color = 'info';
                                } elseif ($item['action'] == 'SYSTEM_RATING') {
                                    $icon = 'fa-heart';
                                    $color = 'danger';
                                }
                                ?>
                                <i class="fas <?php echo $icon; ?> fa-2x text-<?php echo $color; ?> mb-2"></i>
                                <h3 class="mb-1"><?php echo $item['total']; ?></h3>
                                <p class="text-muted mb-0">
                                    <?php echo str_replace('_', ' ', $item['action']); ?>
                                    <br><small>(<?php echo $item['count']; ?> times)</small>
                                </p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- How to Earn More -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-graduation-cap me-2"></i>How to Earn More Points</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php foreach ($earning_rules as $rule): ?>
                                        <div class="col-md-4 mb-3">
                                            <div class="d-flex align-items-center">
                                                <span class="badge-points me-3">+<?php echo $rule['points']; ?></span>
                                                <div>
                                                    <strong><?php echo $rule['description']; ?></strong>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Available Rewards -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header bg-success text-white">
                                <h5 class="mb-0"><i class="fas fa-gift me-2"></i>Redeem Your Points</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <?php foreach ($rewards as $reward): ?>
                                        <?php 
                                        $can_afford = ($points['total_points'] ?? 0) >= $reward['points'];
                                        $progress = min(100, (($points['total_points'] ?? 0) / $reward['points']) * 100);
                                        ?>
                                        <div class="col-md-4 mb-4">
                                            <div class="reward-card <?php echo $can_afford ? 'affordable' : 'unaffordable'; ?>">
                                                <span class="reward-points"><?php echo $reward['points']; ?> pts</span>
                                                <i class="fas fa-<?php echo $reward['points'] < 200 ? 'tag' : ($reward['points'] < 1000 ? 'gift' : 'crown'); ?> fa-3x text-warning mb-3"></i>
                                                <h5><?php echo $reward['name']; ?></h5>
                                                <p class="text-muted small"><?php echo $reward['description']; ?></p>
                                                
                                                <?php if ($can_afford): ?>
                                                    <div class="progress progress-points mb-2">
                                                        <div class="progress-bar bg-success" style="width: 100%"></div>
                                                    </div>
                                                    <button class="btn btn-sm btn-success w-100" 
                                                            onclick="redeemReward('<?php echo $reward['name']; ?>', <?php echo $reward['points']; ?>)">
                                                        Redeem Now
                                                    </button>
                                                <?php else: ?>
                                                    <div class="progress progress-points mb-2">
                                                        <div class="progress-bar bg-warning" style="width: <?php echo $progress; ?>%"></div>
                                                    </div>
                                                    <p class="small text-muted mb-0">
                                                        Need <?php echo number_format($reward['points'] - ($points['total_points'] ?? 0)); ?> more points
                                                    </p>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Points History -->
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-history me-2"></i>Points History</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($history)): ?>
                            <p class="text-muted text-center py-4">No points history yet. Start earning points by participating in the system!</p>
                        <?php else: ?>
                            <div class="timeline">
                                <?php foreach ($history as $entry): ?>
                                    <div class="d-flex mb-3 p-3 bg-light rounded entry-<?php echo $entry['points'] > 0 ? 'positive' : 'negative'; ?>">
                                        <div class="me-3">
                                            <?php if ($entry['points'] > 0): ?>
                                                <span class="badge bg-success p-3">
                                                    <i class="fas fa-plus"></i>
                                                </span>
                                            <?php else: ?>
                                                <span class="badge bg-danger p-3">
                                                    <i class="fas fa-minus"></i>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="d-flex justify-content-between">
                                                <h6 class="mb-1"><?php echo str_replace('_', ' ', $entry['action']); ?></h6>
                                                <strong class="<?php echo $entry['points'] > 0 ? 'text-success' : 'text-danger'; ?>">
                                                    <?php echo $entry['points'] > 0 ? '+' : ''; ?><?php echo $entry['points']; ?> points
                                                </strong>
                                            </div>
                                            <p class="mb-1 text-muted"><?php echo htmlspecialchars($entry['description']); ?></p>
                                            <small class="text-muted"><?php echo formatDate($entry['created_at']); ?></small>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Pagination -->
                            <?php if ($total_pages > 1): ?>
                            <nav aria-label="Page navigation" class="mt-4">
                                <ul class="pagination justify-content-center">
                                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page - 1; ?>">Previous</a>
                                    </li>
                                    
                                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                            <a class="page-link" href="?page=<?php echo $i; ?>"><?php echo $i; ?></a>
                                        </li>
                                    <?php endfor; ?>
                                    
                                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                        <a class="page-link" href="?page=<?php echo $page + 1; ?>">Next</a>
                                    </li>
                                </ul>
                            </nav>
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function redeemReward(rewardName, pointsNeeded) {
            if (confirm(`Redeem ${rewardName} for ${pointsNeeded} points?`)) {
                alert('This feature is coming soon! In production, this would process your reward redemption.');
            }
        }
    </script>
</body>
</html>