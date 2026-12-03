<?php
require_once '../includes/functions.php';

// Allow all logged-in users except admins to rate the system
if (!isLoggedIn()) {
    header('Location: ../login.php');
    exit();
}

$user = getUserById($_SESSION['user_id']);

// Optional: Prevent admins from rating (since they manage the system)
if ($user['user_type'] == 'admin') {
    $_SESSION['error'] = 'Admins cannot rate the system.';
    header('Location: ../admin/dashboard.php');
    exit();
}

$page_title = 'Rate Our System';
$db = getDB();

// Check if user has already rated the system
$check_stmt = $db->prepare("SELECT system_rating_id FROM system_ratings WHERE user_id = ?");
$check_stmt->bind_param("i", $_SESSION['user_id']);
$check_stmt->execute();
$existing_rating = $check_stmt->get_result()->fetch_assoc();

// Handle rating submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token.';
    } else {
        $rating = (int)$_POST['rating'];
        $feedback = sanitize($_POST['feedback']);
        $feature_suggestions = sanitize($_POST['feature_suggestions']);
        
        if ($rating < 1 || $rating > 5) {
            $error = 'Please select a valid rating.';
        } else {
            if ($existing_rating) {
                // Update existing rating
                $stmt = $db->prepare("
                    UPDATE system_ratings 
                    SET rating = ?, feedback = ?, feature_suggestions = ?, created_at = NOW()
                    WHERE user_id = ?
                ");
                $stmt->bind_param("issi", $rating, $feedback, $feature_suggestions, $_SESSION['user_id']);
            } else {
                // Insert new rating
                $stmt = $db->prepare("
                    INSERT INTO system_ratings (user_id, rating, feedback, feature_suggestions)
                    VALUES (?, ?, ?, ?)
                ");
                $stmt->bind_param("iiss", $_SESSION['user_id'], $rating, $feedback, $feature_suggestions);
            }
            
            if ($stmt->execute()) {
                // Award points for feedback (first time only)
                if (!$existing_rating) {
                    // Award points to user for providing feedback
                    $points_stmt = $db->prepare("
                        INSERT INTO user_points (user_id, total_points, lifetime_points) 
                        VALUES (?, 20, 20)
                        ON DUPLICATE KEY UPDATE 
                        total_points = total_points + 20,
                        lifetime_points = lifetime_points + 20
                    ");
                    $points_stmt->bind_param("i", $_SESSION['user_id']);
                    $points_stmt->execute();
                    
                    // Log points history
                    $history_stmt = $db->prepare("
                        INSERT INTO points_history (user_id, points, action, description)
                        VALUES (?, 20, 'SYSTEM_RATING', 'Rated the E-Waste Management System')
                    ");
                    $history_stmt->bind_param("i", $_SESSION['user_id']);
                    $history_stmt->execute();
                    
                    $_SESSION['success'] = 'Thank you for rating our system! You earned 20 points!';
                } else {
                    $_SESSION['success'] = 'Thank you for updating your rating!';
                }
                
                // Redirect based on user type
                if ($user['user_type'] == 'household') {
                    header('Location: dashboard.php');
                } elseif ($user['user_type'] == 'agent') {
                    header('Location: ../agents/dashboard.php');
                } elseif ($user['user_type'] == 'recycler') {
                    header('Location: ../recyclers/dashboard.php');
                } else {
                    header('Location: ../index.php');
                }
                exit();
            } else {
                $error = 'Failed to submit rating. Please try again.';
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
    <style>
        .rating-container {
            max-width: 600px;
            margin: 0 auto;
        }
        .system-star-rating {
            display: flex;
            flex-direction: row-reverse;
            justify-content: center;
            gap: 10px;
            margin: 20px 0;
        }
        .system-star-rating input {
            display: none;
        }
        .system-star-rating label {
            cursor: pointer;
            font-size: 3rem;
            color: #ddd;
            transition: color 0.2s;
        }
        .system-star-rating label:hover,
        .system-star-rating label:hover ~ label,
        .system-star-rating input:checked ~ label {
            color: #ffc107;
        }
        .points-badge {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 10px 20px;
            border-radius: 30px;
            font-weight: bold;
            display: inline-block;
        }
        .emoji-container {
            font-size: 2rem;
            text-align: center;
            margin: 10px 0;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar - Dynamic based on user type -->
            <nav class="col-md-3 col-lg-2 d-md-block bg-dark sidebar">
                <div class="position-sticky pt-3">
                    <div class="text-center text-white mb-4">
                        <h5><?php echo APP_NAME; ?></h5>
                        <small>Welcome, <?php echo htmlspecialchars($user['full_name']); ?></small>
                    </div>
                    <ul class="nav flex-column">
                        <?php if ($user['user_type'] == 'household'): ?>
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
                        <?php elseif ($user['user_type'] == 'agent'): ?>
                            <li class="nav-item">
                                <a class="nav-link" href="../agents/dashboard.php">
                                    <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="../agents/my_assignments.php">
                                    <i class="fas fa-tasks me-2"></i>My Assignments
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="../agents/collection_history.php">
                                    <i class="fas fa-history me-2"></i>Collection History
                                </a>
                            </li>
                        <?php elseif ($user['user_type'] == 'recycler'): ?>
                            <li class="nav-item">
                                <a class="nav-link" href="../recyclers/dashboard.php">
                                    <i class="fas fa-tachometer-alt me-2"></i>Dashboard
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="../recyclers/pending_processing.php">
                                    <i class="fas fa-clock me-2"></i>Pending Processing
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link" href="../recyclers/processing_history.php">
                                    <i class="fas fa-history me-2"></i>Processing History
                                </a>
                            </li>
                        <?php endif; ?>
                        
                        <!-- Common links for all users -->
                        <li class="nav-item">
                            <a class="nav-link active" href="rate_system.php">
                                <i class="fas fa-star me-2"></i>Rate System
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link" href="referrals.php">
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
                <div class="rating-container">
                    <div class="card shadow mt-4">
                        <div class="card-header bg-primary text-white text-center">
                            <h4 class="mb-0"><i class="fas fa-star me-2"></i>Rate Our System</h4>
                        </div>
                        <div class="card-body">
                            <?php if (isset($error)): ?>
                                <div class="alert alert-danger"><?php echo $error; ?></div>
                            <?php endif; ?>

                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Your feedback matters!</strong> Help us improve the EWMS platform.
                            </div>

                            <?php if ($existing_rating): ?>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i>
                                    You've already rated the system. You can update your rating below.
                                </div>
                            <?php else: ?>
                                <div class="alert alert-success text-center">
                                    <div class="points-badge mb-3">
                                        <i class="fas fa-coins me-2"></i>Earn 20 Points for Your Feedback!
                                    </div>
                                    <p class="mb-0">Share your experience as a <?php echo ucfirst($user['user_type']); ?></p>
                                </div>
                            <?php endif; ?>

                            <form method="POST" id="systemRatingForm">
                                <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">

                                <!-- Interactive Star Rating -->
                                <div class="text-center mb-4">
                                    <label class="form-label fw-bold">How would you rate your overall experience?</label>
                                    <div class="system-star-rating" id="starRating">
                                        <input type="radio" name="rating" value="5" id="star5" <?php echo ($existing_rating && $existing_rating['rating'] == 5) ? 'checked' : ''; ?> required>
                                        <label for="star5" title="Excellent"><i class="fas fa-star"></i></label>
                                        <input type="radio" name="rating" value="4" id="star4" <?php echo ($existing_rating && $existing_rating['rating'] == 4) ? 'checked' : ''; ?>>
                                        <label for="star4" title="Very Good"><i class="fas fa-star"></i></label>
                                        <input type="radio" name="rating" value="3" id="star3" <?php echo ($existing_rating && $existing_rating['rating'] == 3) ? 'checked' : ''; ?>>
                                        <label for="star3" title="Good"><i class="fas fa-star"></i></label>
                                        <input type="radio" name="rating" value="2" id="star2" <?php echo ($existing_rating && $existing_rating['rating'] == 2) ? 'checked' : ''; ?>>
                                        <label for="star2" title="Fair"><i class="fas fa-star"></i></label>
                                        <input type="radio" name="rating" value="1" id="star1" <?php echo ($existing_rating && $existing_rating['rating'] == 1) ? 'checked' : ''; ?>>
                                        <label for="star1" title="Poor"><i class="fas fa-star"></i></label>
                                    </div>
                                    <div class="emoji-container" id="ratingEmoji">😊</div>
                                </div>

                                <!-- Feedback Form -->
                                <div class="mb-3">
                                    <label for="feedback" class="form-label">Your Feedback</label>
                                    <textarea class="form-control" id="feedback" name="feedback" rows="4" 
                                              placeholder="What do you like about the system? What could be improved?"><?php echo $existing_rating ? htmlspecialchars($existing_rating['feedback']) : ''; ?></textarea>
                                </div>

                                <div class="mb-4">
                                    <label for="feature_suggestions" class="form-label">Feature Suggestions</label>
                                    <textarea class="form-control" id="feature_suggestions" name="feature_suggestions" rows="3" 
                                              placeholder="What features would you like to see added?"><?php echo $existing_rating ? htmlspecialchars($existing_rating['feature_suggestions']) : ''; ?></textarea>
                                </div>

                                <div class="d-grid gap-2">
                                    <button type="submit" class="btn btn-primary btn-lg">
                                        <i class="fas fa-paper-plane me-2"></i><?php echo $existing_rating ? 'Update Rating' : 'Submit Rating'; ?>
                                    </button>
                                    <?php 
                                    // Back button based on user type
                                    $back_link = '#';
                                    if ($user['user_type'] == 'household') {
                                        $back_link = 'dashboard.php';
                                    } elseif ($user['user_type'] == 'agent') {
                                        $back_link = '../agents/dashboard.php';
                                    } elseif ($user['user_type'] == 'recycler') {
                                        $back_link = '../recyclers/dashboard.php';
                                    }
                                    ?>
                                    <a href="<?php echo $back_link; ?>" class="btn btn-outline-secondary">Maybe Later</a>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Testimonials from other users -->
                    <div class="card mt-4">
                        <div class="card-header bg-success text-white">
                            <h5 class="mb-0"><i class="fas fa-comments me-2"></i>What Others Are Saying</h5>
                        </div>
                        <div class="card-body">
                            <?php
                            $testimonials = $db->query("
                                SELECT sr.*, u.full_name, u.user_type
                                FROM system_ratings sr
                                JOIN users u ON sr.user_id = u.user_id
                                WHERE sr.rating >= 4 AND sr.feedback IS NOT NULL
                                ORDER BY sr.created_at DESC
                                LIMIT 3
                            ")->fetch_all(MYSQLI_ASSOC);
                            ?>
                            
                            <?php if (empty($testimonials)): ?>
                                <p class="text-muted text-center">No testimonials yet. Be the first to share!</p>
                            <?php else: ?>
                                <div class="row">
                                    <?php foreach ($testimonials as $testimonial): ?>
                                        <div class="col-md-4 mb-3">
                                            <div class="card h-100">
                                                <div class="card-body">
                                                    <div class="text-warning mb-2">
                                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                                            <i class="fas fa-star<?php echo $i <= $testimonial['rating'] ? '' : '-o'; ?>"></i>
                                                        <?php endfor; ?>
                                                    </div>
                                                    <p class="card-text">"<?php echo htmlspecialchars(substr($testimonial['feedback'], 0, 100)) . '...'; ?>"</p>
                                                    <footer class="blockquote-footer">
                                                        <?php echo htmlspecialchars($testimonial['full_name']); ?> 
                                                        (<?php echo ucfirst($testimonial['user_type']); ?>)
                                                    </footer>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Emoji based on rating
        const ratingEmojis = {
            1: '😞', 2: '😐', 3: '🙂', 4: '😊', 5: '🥰'
        };
        
        document.querySelectorAll('input[name="rating"]').forEach(radio => {
            radio.addEventListener('change', function() {
                const rating = this.value;
                document.getElementById('ratingEmoji').textContent = ratingEmojis[rating] || '😊';
                
                // Update star colors
                const labels = document.querySelectorAll('.system-star-rating label i');
                labels.forEach(icon => icon.className = 'far fa-star');
                
                let next = this.nextElementSibling;
                while (next) {
                    next.querySelector('i').className = 'fas fa-star';
                    next = next.nextElementSibling;
                }
            });
        });

        // Trigger initial emoji if rating exists
        const checkedRating = document.querySelector('input[name="rating"]:checked');
        if (checkedRating) {
            document.getElementById('ratingEmoji').textContent = ratingEmojis[checkedRating.value];
        }
    </script>
</body>
</html>