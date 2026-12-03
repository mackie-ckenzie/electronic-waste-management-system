<?php
require_once '../includes/functions.php';
requireLogin(); // Any logged-in user can refer others

$page_title = 'Refer & Earn';
$user = getUserById($_SESSION['user_id']);
$db = getDB();

// Generate unique referral code for user if they don't have one
$check_code = $db->prepare("SELECT referral_code FROM referrals WHERE referrer_user_id = ? LIMIT 1");
$check_code->bind_param("i", $_SESSION['user_id']);
$check_code->execute();
$existing_code = $check_code->get_result()->fetch_assoc();

if (!$existing_code) {
    // Generate a unique referral code for this user
    $referral_code = strtoupper(substr(md5($_SESSION['user_id'] . time()), 0, 8));
} else {
    $referral_code = $existing_code['referral_code'];
}

// Handle referral submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_referral'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $referred_email = sanitize($_POST['email']);
        $referred_name = sanitize($_POST['name']);
        
        if (empty($referred_email) || !validateEmail($referred_email)) {
            $error = 'Please enter a valid email address.';
        } else {
            // Check if email already referred
            $check_stmt = $db->prepare("SELECT referral_id FROM referrals WHERE referred_email = ? AND referrer_user_id = ?");
            $check_stmt->bind_param("si", $referred_email, $_SESSION['user_id']);
            $check_stmt->execute();
            if ($check_stmt->get_result()->num_rows > 0) {
                $error = 'You have already referred this email address.';
            } else {
                // Generate unique referral code for this invitation
                $unique_code = strtoupper(substr(md5($_SESSION['user_id'] . $referred_email . time()), 0, 8));
                
                $insert_stmt = $db->prepare("
                    INSERT INTO referrals (referrer_user_id, referred_email, referred_name, referral_code)
                    VALUES (?, ?, ?, ?)
                ");
                $insert_stmt->bind_param("isss", $_SESSION['user_id'], $referred_email, $referred_name, $unique_code);
                
                if ($insert_stmt->execute()) {
                    $referral_id = $db->insert_id;
                    
                    // In a real app, send email here
                    $referral_link = APP_URL . "/register.php?ref=" . $unique_code;
                    
                    logActivity($_SESSION['user_id'], 'REFERRAL_SENT', "Sent referral to $referred_email");
                    
                    $_SESSION['success'] = "Referral sent successfully! You'll earn 50 points when they register.";
                    
                    // For demo, show the link
                    $_SESSION['info'] = "Demo - Referral link: <a href='$referral_link'>$referral_link</a>";
                    
                    header('Location: referrals.php');
                    exit();
                } else {
                    $error = 'Failed to send referral. Please try again.';
                }
            }
        }
    }
}

// Get user's referrals
$referrals = $db->prepare("
    SELECT * FROM referrals 
    WHERE referrer_user_id = ? 
    ORDER BY created_at DESC
");
$referrals->bind_param("i", $_SESSION['user_id']);
$referrals->execute();
$my_referrals = $referrals->get_result()->fetch_all(MYSQLI_ASSOC);

// Get user's points
$points_stmt = $db->prepare("SELECT total_points, lifetime_points FROM user_points WHERE user_id = ?");
$points_stmt->bind_param("i", $_SESSION['user_id']);
$points_stmt->execute();
$points = $points_stmt->get_result()->fetch_assoc();

$csrf_token = generateCSRFToken();

// Points earned per action
$points_per_referral = 50;
$points_per_rating = 10;
$points_per_system_rating = 20;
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
        .points-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 15px;
            padding: 25px;
        }
        .referral-link-box {
            background: #f8f9fa;
            border: 2px dashed #28a745;
            border-radius: 10px;
            padding: 15px;
            cursor: pointer;
            transition: all 0.3s;
        }
        .referral-link-box:hover {
            background: #e8f5e9;
        }
        .badge-success {
            background: #28a745;
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
        }
        .badge-pending {
            background: #ffc107;
            color: #212529;
            padding: 8px 15px;
            border-radius: 20px;
        }
        .stats-box {
            text-align: center;
            padding: 20px;
            border-radius: 10px;
            background: white;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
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
                            <a class="nav-link active" href="referrals.php">
                                <i class="fas fa-users me-2"></i>Refer & Earn
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="points.php">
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
                    <h1 class="h2">Refer & Earn Points</h1>
                </div>

                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if (isset($_SESSION['info'])): ?>
                    <div class="alert alert-info alert-dismissible fade show">
                        <?php echo $_SESSION['info']; unset($_SESSION['info']); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Points Overview -->
                <div class="row mb-4">
                    <div class="col-md-6">
                        <div class="points-card">
                            <h4><i class="fas fa-coins me-2"></i>Your Points Balance</h4>
                            <div class="row mt-3">
                                <div class="col-6">
                                    <h2><?php echo number_format($points['total_points'] ?? 0); ?></h2>
                                    <p class="mb-0">Available Points</p>
                                </div>
                                <div class="col-6">
                                    <h2><?php echo number_format($points['lifetime_points'] ?? 0); ?></h2>
                                    <p class="mb-0">Lifetime Points</p>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="row">
                            <div class="col-6">
                                <div class="stats-box">
                                    <i class="fas fa-users fa-3x text-primary mb-2"></i>
                                    <h3><?php echo count($my_referrals); ?></h3>
                                    <p class="text-muted">Total Referrals</p>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="stats-box">
                                    <i class="fas fa-user-check fa-3x text-success mb-2"></i>
                                    <h3>
                                        <?php 
                                        $registered = array_filter($my_referrals, function($r) { 
                                            return $r['status'] == 'registered' || $r['status'] == 'completed'; 
                                        });
                                        echo count($registered);
                                        ?>
                                    </h3>
                                    <p class="text-muted">Registered</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- How It Works -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header bg-info text-white">
                                <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>How It Works</h5>
                            </div>
                            <div class="card-body">
                                <div class="row text-center">
                                    <div class="col-md-4">
                                        <div class="p-3">
                                            <span class="badge bg-success rounded-circle p-3 mb-3">1</span>
                                            <h6>Invite Friends</h6>
                                            <p class="text-muted">Share your referral link with friends and family</p>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="p-3">
                                            <span class="badge bg-success rounded-circle p-3 mb-3">2</span>
                                            <h6>They Register</h6>
                                            <p class="text-muted">Your friends sign up using your referral link</p>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="p-3">
                                            <span class="badge bg-success rounded-circle p-3 mb-3">3</span>
                                            <h6>You Earn Points</h6>
                                            <p class="text-muted">Get <?php echo $points_per_referral; ?> points for each successful referral!</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Referral Link -->
                <div class="card mb-4">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-link me-2"></i>Your Referral Link</h5>
                    </div>
                    <div class="card-body">
                        <div class="referral-link-box" onclick="copyReferralLink()">
                            <div class="d-flex justify-content-between align-items-center">
                                <code id="referralLink"><?php echo APP_URL; ?>/register.php?ref=<?php echo $referral_code; ?></code>
                                <span class="badge bg-success"><i class="fas fa-copy"></i> Click to copy</span>
                            </div>
                        </div>
                        <div class="row mt-3">
                            <div class="col-md-6">
                                <button class="btn btn-outline-primary w-100" onclick="shareWhatsApp()">
                                    <i class="fab fa-whatsapp me-2"></i>Share on WhatsApp
                                </button>
                            </div>
                            <div class="col-md-6">
                                <button class="btn btn-outline-info w-100" onclick="shareEmail()">
                                    <i class="fas fa-envelope me-2"></i>Share via Email
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Send Referral Form -->
                <div class="card mb-4">
                    <div class="card-header bg-warning">
                        <h5 class="mb-0"><i class="fas fa-envelope me-2"></i>Send Referral Invitation</h5>
                    </div>
                    <div class="card-body">
                        <?php if (isset($error)): ?>
                            <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php endif; ?>
                        
                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="name" class="form-label">Friend's Name</label>
                                    <input type="text" class="form-control" id="name" name="name" 
                                           placeholder="e.g., John Doe" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="email" class="form-label">Friend's Email</label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           placeholder="john@example.com" required>
                                </div>
                                <div class="col-md-4 mb-3 d-flex align-items-end">
                                    <button type="submit" name="send_referral" class="btn btn-success w-100">
                                        <i class="fas fa-paper-plane me-2"></i>Send Invitation
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- My Referrals -->
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-list me-2"></i>My Referrals</h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($my_referrals)): ?>
                            <p class="text-muted text-center py-4">You haven't referred anyone yet. Start referring to earn points!</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Date</th>
                                            <th>Name</th>
                                            <th>Email</th>
                                            <th>Status</th>
                                            <th>Points</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($my_referrals as $referral): ?>
                                        <tr>
                                            <td><?php echo formatDate($referral['created_at'], 'd M Y'); ?></td>
                                            <td><?php echo htmlspecialchars($referral['referred_name'] ?: 'Not provided'); ?></td>
                                            <td><?php echo htmlspecialchars($referral['referred_email']); ?></td>
                                            <td>
                                                <?php if ($referral['status'] == 'completed'): ?>
                                                    <span class="badge-success"><i class="fas fa-check-circle"></i> Completed</span>
                                                <?php elseif ($referral['status'] == 'registered'): ?>
                                                    <span class="badge-success"><i class="fas fa-user-check"></i> Registered</span>
                                                <?php else: ?>
                                                    <span class="badge-pending"><i class="fas fa-clock"></i> Pending</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($referral['status'] == 'completed'): ?>
                                                    <strong class="text-success">+<?php echo $referral['points_earned']; ?></strong>
                                                <?php elseif ($referral['status'] == 'registered'): ?>
                                                    <em class="text-warning">Pending confirmation</em>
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
    <script>
        function copyReferralLink() {
            const link = document.getElementById('referralLink').textContent;
            navigator.clipboard.writeText(link).then(() => {
                alert('Referral link copied to clipboard!');
            });
        }

        function shareWhatsApp() {
            const link = document.getElementById('referralLink').textContent;
            const text = encodeURIComponent(`Join me on E-Waste Management System! Help keep our environment clean by properly disposing e-waste. Sign up using my referral link: ${link}`);
            window.open(`https://wa.me/?text=${text}`, '_blank');
        }

        function shareEmail() {
            const link = document.getElementById('referralLink').textContent;
            const subject = encodeURIComponent('Join me on E-Waste Management System');
            const body = encodeURIComponent(`Hi,\n\nI've been using the E-Waste Management System to properly dispose of electronic waste. It's a great initiative to keep our environment clean. Join me using my referral link:\n\n${link}\n\nBest regards,\n<?php echo $user['full_name']; ?>`);
            window.location.href = `mailto:?subject=${subject}&body=${body}`;
        }
    </script>
</body>
</html>