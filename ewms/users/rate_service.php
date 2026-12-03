<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once '../includes/functions.php';
requireRole('household');

if (!isset($_GET['assignment_id']) || !is_numeric($_GET['assignment_id'])) {
    die('No assignment ID provided');
}

$assignment_id = (int)$_GET['assignment_id'];
$db = getDB();
$user = getUserById($_SESSION['user_id']);

// Get assignment details
$stmt = $db->prepare("
    SELECT a.*, u.user_id as agent_id, u.full_name as agent_name, c.category_name, a.completed_date
    FROM assignments a
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN users u ON a.agent_id = u.user_id
    JOIN categories c ON r.category_id = c.category_id
    WHERE a.assignment_id = ? AND r.user_id = ?
");
$stmt->bind_param("ii", $assignment_id, $_SESSION['user_id']);
$stmt->execute();
$assignment = $stmt->get_result()->fetch_assoc();

if (!$assignment) {
    die('Assignment not found');
}

// Check if already rated
$check = $db->prepare("SELECT rating_id FROM agent_ratings WHERE assignment_id = ?");
$check->bind_param("i", $assignment_id);
$check->execute();
if ($check->get_result()->num_rows > 0) {
    $_SESSION['info'] = 'You have already rated this collection.';
    header('Location: track_status.php');
    exit();
}

// Handle rating submission
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rating = (int)$_POST['rating'];
    $review = sanitize($_POST['review'] ?? '');
    $punctuality = (int)$_POST['punctuality'];
    $professionalism = (int)$_POST['professionalism'];
    $communication = (int)$_POST['communication'];
    
    if ($rating >= 1 && $rating <= 5) {
        // Begin transaction
        $db->begin_transaction();
        
        try {
            // Insert rating with all details
            $insert = $db->prepare("
                INSERT INTO agent_ratings 
                (agent_id, user_id, assignment_id, rating, review, punctuality, professionalism, communication) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $insert->bind_param("iiiisiii", 
                $assignment['agent_id'], 
                $_SESSION['user_id'], 
                $assignment_id, 
                $rating, 
                $review,
                $punctuality,
                $professionalism,
                $communication
            );
            $insert->execute();
            
            // Update agent's average rating
            $update = $db->prepare("
                UPDATE users u
                SET 
                    avg_rating = (SELECT AVG(rating) FROM agent_ratings WHERE agent_id = ?),
                    total_ratings = (SELECT COUNT(*) FROM agent_ratings WHERE agent_id = ?)
                WHERE u.user_id = ?
            ");
            $update->bind_param("iii", $assignment['agent_id'], $assignment['agent_id'], $assignment['agent_id']);
            $update->execute();
            
            // Award points to user
            $points = $db->prepare("
                INSERT INTO user_points (user_id, total_points, lifetime_points) 
                VALUES (?, 10, 10)
                ON DUPLICATE KEY UPDATE 
                total_points = total_points + 10,
                lifetime_points = lifetime_points + 10
            ");
            $points->bind_param("i", $_SESSION['user_id']);
            $points->execute();
            
            // Log points history
            $history = $db->prepare("
                INSERT INTO points_history (user_id, points, action, description, reference_id)
                VALUES (?, 10, 'RATING_GIVEN', ?, ?)
            ");
            $description = "Rated agent: " . $assignment['agent_name'];
            $history->bind_param("isi", $_SESSION['user_id'], $description, $assignment['agent_id']);
            $history->execute();
            
            $db->commit();
            
            $_SESSION['success'] = 'Thank you for rating! You earned 10 points!';
            header('Location: track_status.php');
            exit();
            
        } catch (Exception $e) {
            $db->rollback();
            $message = '<div class="alert alert-danger">Error: ' . $e->getMessage() . '</div>';
        }
    } else {
        $message = '<div class="alert alert-danger">Invalid rating</div>';
    }
}

$csrf_token = generateCSRFToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rate Agent - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        .star-rating {
            display: flex;
            flex-direction: row-reverse;
            justify-content: center;
            gap: 5px;
        }
        .star-rating input {
            display: none;
        }
        .star-rating label {
            cursor: pointer;
            font-size: 1.5rem;
            color: #ddd;
            transition: color 0.2s;
        }
        .star-rating label:hover,
        .star-rating label:hover ~ label,
        .star-rating input:checked ~ label {
            color: #ffc107;
        }
        .rating-section {
            background: #f8f9fa;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 20px;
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
                <div class="container mt-4">
                    <div class="row justify-content-center">
                        <div class="col-md-8">
                            <div class="card shadow">
                                <div class="card-header bg-primary text-white">
                                    <h4 class="mb-0"><i class="fas fa-star me-2"></i>Rate Your Collection Experience</h4>
                                </div>
                                <div class="card-body">
                                    <?php echo $message; ?>
                                    
                                    <div class="alert alert-info">
                                        <p><strong>Agent:</strong> <?php echo htmlspecialchars($assignment['agent_name']); ?></p>
                                        <p><strong>Category:</strong> <?php echo htmlspecialchars($assignment['category_name']); ?></p>
                                        <p><strong>Date:</strong> <?php echo formatDate($assignment['completed_date']); ?></p>
                                        <p class="mb-0 text-success"><i class="fas fa-coins me-1"></i> You'll earn 10 points for rating!</p>
                                    </div>
                                    
                                    <form method="POST" id="ratingForm">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                        
                                        <!-- Overall Rating -->
                                        <div class="rating-section">
                                            <h5 class="mb-3">Overall Experience</h5>
                                            <div class="star-rating mb-2">
                                                <input type="radio" name="rating" value="5" id="star5" required>
                                                <label for="star5"><i class="fas fa-star"></i></label>
                                                <input type="radio" name="rating" value="4" id="star4">
                                                <label for="star4"><i class="fas fa-star"></i></label>
                                                <input type="radio" name="rating" value="3" id="star3">
                                                <label for="star3"><i class="fas fa-star"></i></label>
                                                <input type="radio" name="rating" value="2" id="star2">
                                                <label for="star2"><i class="fas fa-star"></i></label>
                                                <input type="radio" name="rating" value="1" id="star1">
                                                <label for="star1"><i class="fas fa-star"></i></label>
                                            </div>
                                        </div>
                                        
                                        <!-- Detailed Ratings -->
                                        <div class="row">
                                            <div class="col-md-4">
                                                <div class="rating-section text-center">
                                                    <h6>Punctuality</h6>
                                                    <div class="star-rating small-stars">
                                                        <input type="radio" name="punctuality" value="5" id="punct5" checked>
                                                        <label for="punct5"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="punctuality" value="4" id="punct4">
                                                        <label for="punct4"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="punctuality" value="3" id="punct3">
                                                        <label for="punct3"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="punctuality" value="2" id="punct2">
                                                        <label for="punct2"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="punctuality" value="1" id="punct1">
                                                        <label for="punct1"><i class="fas fa-star"></i></label>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="rating-section text-center">
                                                    <h6>Professionalism</h6>
                                                    <div class="star-rating small-stars">
                                                        <input type="radio" name="professionalism" value="5" id="prof5" checked>
                                                        <label for="prof5"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="professionalism" value="4" id="prof4">
                                                        <label for="prof4"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="professionalism" value="3" id="prof3">
                                                        <label for="prof3"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="professionalism" value="2" id="prof2">
                                                        <label for="prof2"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="professionalism" value="1" id="prof1">
                                                        <label for="prof1"><i class="fas fa-star"></i></label>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="rating-section text-center">
                                                    <h6>Communication</h6>
                                                    <div class="star-rating small-stars">
                                                        <input type="radio" name="communication" value="5" id="comm5" checked>
                                                        <label for="comm5"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="communication" value="4" id="comm4">
                                                        <label for="comm4"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="communication" value="3" id="comm3">
                                                        <label for="comm3"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="communication" value="2" id="comm2">
                                                        <label for="comm2"><i class="fas fa-star"></i></label>
                                                        <input type="radio" name="communication" value="1" id="comm1">
                                                        <label for="comm1"><i class="fas fa-star"></i></label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <!-- Review -->
                                        <div class="mb-3">
                                            <label for="review" class="form-label fw-bold">Write a Review (Optional)</label>
                                            <textarea class="form-control" id="review" name="review" rows="3" placeholder="Share your experience..."></textarea>
                                        </div>
                                        
                                        <div class="d-flex gap-2">
                                            <button type="submit" class="btn btn-primary flex-grow-1">
                                                <i class="fas fa-paper-plane me-2"></i>Submit Rating & Earn 10 Points
                                            </button>
                                            <a href="track_status.php" class="btn btn-secondary">Cancel</a>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Star rating interaction
        document.querySelectorAll('.star-rating input').forEach(radio => {
            radio.addEventListener('change', function() {
                const container = this.closest('.star-rating');
                const labels = container.querySelectorAll('label i');
                labels.forEach(icon => icon.className = 'far fa-star');
                
                let next = this.nextElementSibling;
                while (next) {
                    next.querySelector('i').className = 'fas fa-star';
                    next = next.nextElementSibling;
                }
            });
        });
    </script>
</body>
</html>