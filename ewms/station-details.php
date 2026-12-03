<?php
require_once 'includes/functions.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: stations.php');
    exit();
}

$station_id = (int)$_GET['id'];
$db = getDB();
$user = isLoggedIn() ? getUserById($_SESSION['user_id']) : null;

// Get station details with all new fields
$stmt = $db->prepare("
    SELECT s.*, 
           (SELECT COUNT(*) FROM station_reviews WHERE station_id = s.station_id) as review_count,
           (SELECT AVG(rating) FROM station_reviews WHERE station_id = s.station_id) as avg_rating,
           (SELECT COUNT(*) FROM users WHERE station_id = s.station_id AND user_type = 'station_staff' AND approval_status = 'approved') as staff_count
    FROM recycling_stations s
    WHERE s.station_id = ? AND s.status = 'active'
");
$stmt->bind_param("i", $station_id);
$stmt->execute();
$station = $stmt->get_result()->fetch_assoc();

if (!$station) {
    header('Location: stations.php');
    exit();
}

// Parse JSON fields if they exist
$waste_types = !empty($station['waste_types']) ? json_decode($station['waste_types'], true) : [];
$facilities = !empty($station['facilities']) ? json_decode($station['facilities'], true) : [];
$certifications = !empty($station['certifications']) ? json_decode($station['certifications'], true) : [];
$social_media = !empty($station['social_media']) ? json_decode($station['social_media'], true) : [];

// Get services offered
$services = $db->prepare("
    SELECT ss.*, c.category_name, c.hazard_level
    FROM station_services ss
    JOIN categories c ON ss.category_id = c.category_id
    WHERE ss.station_id = ? AND ss.accepts = 1
    ORDER BY c.category_name
");
$services->bind_param("i", $station_id);
$services->execute();
$station_services = $services->get_result()->fetch_all(MYSQLI_ASSOC);

// Get station staff/employees - FIXED: removed u.avatar
$staff = $db->prepare("
    SELECT u.user_id, u.full_name, u.position, u.employee_id, u.phone, u.email, u.hire_date
    FROM users u
    WHERE u.station_id = ? AND u.user_type = 'station_staff' AND u.approval_status = 'approved'
    ORDER BY 
        CASE u.position
            WHEN 'station_manager' THEN 1
            WHEN 'supervisor' THEN 2
            WHEN 'technician' THEN 3
            WHEN 'receptionist' THEN 4
            WHEN 'driver' THEN 5
            ELSE 6
        END,
        u.full_name
");
$staff->bind_param("i", $station_id);
$staff->execute();
$station_staff = $staff->get_result()->fetch_all(MYSQLI_ASSOC);

// Get recent processing activity at this station
$recent_processing = $db->prepare("
    SELECT 
        po.*,
        r.report_id,
        r.quantity,
        r.quantity_unit,
        c.category_name,
        u.full_name as recycler_name,
        DATE(po.processed_date) as processed_date_only
    FROM processing_outcomes po
    JOIN assignments a ON po.assignment_id = a.assignment_id
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN categories c ON r.category_id = c.category_id
    JOIN users u ON po.recycler_id = u.user_id
    WHERE u.station_id = ?
    ORDER BY po.processed_date DESC
    LIMIT 5
");
$recent_processing->bind_param("i", $station_id);
$recent_processing->execute();
$recent_items = $recent_processing->get_result()->fetch_all(MYSQLI_ASSOC);

// Get reviews - FIXED: removed u.avatar
$reviews = $db->prepare("
    SELECT sr.*, u.full_name
    FROM station_reviews sr
    JOIN users u ON sr.user_id = u.user_id
    WHERE sr.station_id = ?
    ORDER BY sr.created_at DESC
    LIMIT 10
");
$reviews->bind_param("i", $station_id);
$reviews->execute();
$station_reviews = $reviews->get_result()->fetch_all(MYSQLI_ASSOC);

// Get similar stations nearby
$similar = $db->prepare("
    SELECT station_id, station_name, address, 
           (SELECT AVG(rating) FROM station_reviews WHERE station_id = s.station_id) as avg_rating
    FROM recycling_stations s
    WHERE s.status = 'active' AND s.station_id != ?
    ORDER BY s.created_at DESC
    LIMIT 3
");
$similar->bind_param("i", $station_id);
$similar->execute();
$similar_stations = $similar->get_result()->fetch_all(MYSQLI_ASSOC);

// Get total waste processed at this station
$total_processed = $db->prepare("
    SELECT SUM(po.weight_processed) as total_weight
    FROM processing_outcomes po
    JOIN assignments a ON po.assignment_id = a.assignment_id
    JOIN e_waste_reports r ON a.report_id = r.report_id
    JOIN users u ON po.recycler_id = u.user_id
    WHERE u.station_id = ?
");
$total_processed->bind_param("i", $station_id);
$total_processed->execute();
$total_weight = $total_processed->get_result()->fetch_assoc()['total_weight'] ?? 0;

// Handle review submission
$review_error = '';
$review_success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_review'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $review_error = 'Invalid security token.';
    } elseif (!isset($_SESSION['user_id'])) {
        $review_error = 'Please login to leave a review.';
    } else {
        $rating = (int)$_POST['rating'];
        $review_text = sanitize($_POST['review']);
        $visited_date = sanitize($_POST['visited_date']);
        
        if ($rating < 1 || $rating > 5) {
            $review_error = 'Please select a valid rating.';
        } elseif (empty($review_text)) {
            $review_error = 'Please enter your review.';
        } else {
            // Check if user already reviewed
            $check = $db->prepare("SELECT review_id FROM station_reviews WHERE station_id = ? AND user_id = ?");
            $check->bind_param("ii", $station_id, $_SESSION['user_id']);
            $check->execute();
            if ($check->get_result()->num_rows > 0) {
                $review_error = 'You have already reviewed this station.';
            } else {
                $insert = $db->prepare("
                    INSERT INTO station_reviews (station_id, user_id, rating, review, visited_date)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $insert->bind_param("iiiss", $station_id, $_SESSION['user_id'], $rating, $review_text, $visited_date);
                
                if ($insert->execute()) {
                    $review_success = 'Thank you for your review!';
                    // Refresh reviews
                    $reviews->execute();
                    $station_reviews = $reviews->get_result()->fetch_all(MYSQLI_ASSOC);
                } else {
                    $review_error = 'Failed to submit review.';
                }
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
    <title><?php echo htmlspecialchars($station['station_name']); ?> - EWMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="https://unpkg.com/aos@next/dist/aos.css" />
    <style>
        * { font-family: 'Poppins', sans-serif; }
        body { background: #f8fafc; }
        
        /* Navbar */
        .navbar-modern {
            background: rgba(255,255,255,0.92);
            backdrop-filter: blur(12px);
            box-shadow: 0 4px 30px rgba(0,0,0,0.05);
            padding: 16px 0;
            position: fixed;
            width: 100%;
            top: 0;
            z-index: 1050;
            transition: 0.3s;
        }
        .navbar-modern.scrolled {
            padding: 10px 0;
            background: rgba(255,255,255,0.98);
        }
        .brand {
            font-size: 1.9rem;
            font-weight: 800;
            background: linear-gradient(145deg, #1b8368, #2b5e3b);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            text-decoration: none;
        }
        .nav-link-modern {
            color: #1f2a3a;
            font-weight: 500;
            margin: 0 16px;
            position: relative;
            text-decoration: none;
        }
        .nav-link-modern:hover { color: #1b8368; }
        .nav-link-modern::after {
            content: '';
            position: absolute;
            bottom: -6px;
            left: 0;
            width: 0;
            height: 2.5px;
            background: linear-gradient(90deg, #1b8368, #4cb08b);
            transition: 0.25s;
        }
        .nav-link-modern:hover::after { width: 100%; }
        
        .btn-outline-ewms {
            background: transparent;
            border: 2px solid #1b8368;
            color: #1b8368;
            padding: 8px 24px;
            border-radius: 40px;
            font-weight: 600;
            transition: 0.2s;
            text-decoration: none;
        }
        .btn-outline-ewms:hover {
            background: #1b8368;
            color: white;
        }
        .btn-primary-ewms {
            background: linear-gradient(145deg, #1b8368, #2e8b6c);
            border: none;
            color: white;
            padding: 8px 24px;
            border-radius: 40px;
            font-weight: 600;
            transition: 0.2s;
            text-decoration: none;
        }
        
        /* Station Hero */
        .station-hero {
            background: linear-gradient(135deg, #0d4838, #1b8368);
            color: white;
            padding: 140px 0 80px;
            margin-top: 70px;
            position: relative;
            overflow: hidden;
        }
        .station-hero::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40" fill="white" opacity="0.1"/></svg>') repeat;
            opacity: 0.1;
        }
        
        /* Info Cards */
        .info-card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            height: 100%;
            transition: 0.3s;
            border: 1px solid rgba(27,131,104,0.1);
        }
        .info-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(27,131,104,0.1);
        }
        
        /* Staff Card */
        .staff-card {
            display: flex;
            align-items: center;
            padding: 15px;
            border-bottom: 1px solid #e9ecef;
        }
        .staff-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: #1b8368;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 1.2rem;
            margin-right: 15px;
        }
        .position-badge {
            font-size: 0.7rem;
            padding: 3px 10px;
            border-radius: 20px;
            background: #e8f5e9;
            color: #1b8368;
            display: inline-block;
        }
        
        /* Service Tags */
        .service-tag {
            background: #e8f5e9;
            color: #1b8368;
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 0.9rem;
            font-weight: 500;
            display: inline-block;
            margin: 0 5px 10px 0;
        }
        
        /* Facility Tags */
        .facility-tag {
            background: #f0f0f0;
            color: #495057;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-block;
            margin: 0 5px 10px 0;
        }
        
        /* Certification Tags */
        .cert-tag {
            background: #fff3cd;
            color: #856404;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-block;
            margin: 0 5px 10px 0;
        }
        
        /* Rating Stars */
        .rating {
            color: #ffc107;
        }
        
        /* Map */
        #map {
            height: 300px;
            border-radius: 20px;
            overflow: hidden;
        }
        
        /* Review Cards */
        .review-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            border: 1px solid rgba(0,0,0,0.05);
        }
        .review-avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: #1b8368;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 1.2rem;
        }
        
        /* Social Links */
        .social-link-small {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            background: #f0f0f0;
            color: #1b8368;
            border-radius: 50%;
            margin-right: 8px;
            transition: 0.2s;
        }
        .social-link-small:hover {
            background: #1b8368;
            color: white;
            transform: translateY(-3px);
        }
    </style>
</head>
<body>

<!-- Navbar -->
<nav class="navbar-modern" id="navbar">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center w-100">
            <a href="index.php" class="brand"><i class="fas fa-recycle me-2"></i>EWMS</a>
            <div class="d-none d-lg-flex align-items-center">
                <a href="index.php" class="nav-link-modern">Home</a>
                <a href="stations.php" class="nav-link-modern">Stations</a>
                <a href="how-it-works.php" class="nav-link-modern">How it works</a>
                <a href="news.php" class="nav-link-modern">News</a>
                <a href="faq.php" class="nav-link-modern">FAQ</a>
                <a href="contact.php" class="nav-link-modern">Contact</a>
            </div>
            <div>
                <?php if ($user): ?>
                    <?php if ($user['user_type'] == 'household'): ?>
                        <a href="users/dashboard.php" class="btn-outline-ewms me-2">Dashboard</a>
                    <?php elseif ($user['user_type'] == 'agent'): ?>
                        <a href="agents/dashboard.php" class="btn-outline-ewms me-2">Dashboard</a>
                    <?php elseif ($user['user_type'] == 'recycler'): ?>
                        <a href="recyclers/dashboard.php" class="btn-outline-ewms me-2">Dashboard</a>
                    <?php elseif ($user['user_type'] == 'station_staff'): ?>
                        <a href="station_staff/dashboard.php" class="btn-outline-ewms me-2">Dashboard</a>
                    <?php elseif ($user['user_type'] == 'admin'): ?>
                        <a href="admin/dashboard.php" class="btn-outline-ewms me-2">Dashboard</a>
                    <?php endif; ?>
                    <a href="logout.php" class="btn-primary-ewms">Logout</a>
                <?php else: ?>
                    <a href="login.php" class="btn-outline-ewms me-2">Login</a>
                    <a href="register.php" class="btn-primary-ewms">Join now</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<!-- Station Hero -->
<section class="station-hero">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-8" data-aos="fade-right">
                <h1 class="display-4 fw-bold mb-3"><?php echo htmlspecialchars($station['station_name']); ?></h1>
                <p class="lead mb-4"><?php echo htmlspecialchars($station['description']); ?></p>
                <div class="d-flex gap-4 flex-wrap">
                    <div>
                        <span class="h3 fw-bold"><?php echo number_format($station['avg_rating'] ?? 0, 1); ?></span>
                        <div class="rating">
                            <?php 
                            $rating = round($station['avg_rating'] ?? 0);
                            for ($i = 1; $i <= 5; $i++): 
                            ?>
                                <i class="fas fa-star<?php echo $i <= $rating ? '' : '-o'; ?>"></i>
                            <?php endfor; ?>
                        </div>
                        <small class="text-white-50"><?php echo $station['review_count'] ?? 0; ?> reviews</small>
                    </div>
                    <div>
                        <span class="h3 fw-bold"><?php echo count($station_services); ?></span>
                        <p class="mb-0">Services</p>
                        <small class="text-white-50">offered</small>
                    </div>
                    <div>
                        <span class="h3 fw-bold"><?php echo $station['staff_count'] ?? 0; ?></span>
                        <p class="mb-0">Staff</p>
                        <small class="text-white-50">members</small>
                    </div>
                    <div>
                        <span class="h3 fw-bold"><?php echo round($total_weight / 1000, 1); ?>T</span>
                        <p class="mb-0">Processed</p>
                        <small class="text-white-50">total</small>
                    </div>
                </div>
            </div>
            <div class="col-lg-4 text-center" data-aos="fade-left">
                <img src="https://cdn-icons-png.flaticon.com/512/3004/3004454.png" alt="recycling" style="max-height: 200px;" class="img-fluid">
            </div>
        </div>
    </div>
</section>

<!-- Main Content -->
<section class="py-5">
    <div class="container">
        <div class="row g-4">
            <!-- Left Column - Station Info -->
            <div class="col-lg-8">
                <!-- Quick Info Cards -->
                <div class="row g-4 mb-4">
                    <div class="col-md-6" data-aos="fade-up">
                        <div class="info-card">
                            <h5><i class="fas fa-map-marker-alt text-success me-2"></i>Location</h5>
                            <p class="mb-1"><?php echo nl2br(htmlspecialchars($station['address'])); ?></p>
                            <?php if ($station['latitude'] && $station['longitude']): ?>
                                <a href="https://maps.google.com/?q=<?php echo $station['latitude']; ?>,<?php echo $station['longitude']; ?>" target="_blank" class="btn btn-sm btn-outline-ewms mt-2">
                                    <i class="fas fa-directions me-1"></i> Get Directions
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-md-6" data-aos="fade-up" data-aos-delay="100">
                        <div class="info-card">
                            <h5><i class="fas fa-clock text-success me-2"></i>Operating Hours</h5>
                            <p class="mb-0"><?php echo nl2br(htmlspecialchars($station['operating_hours'] ?? 'Monday - Saturday: 8:00 AM - 6:00 PM')); ?></p>
                        </div>
                    </div>
                </div>
                
                <!-- Map -->
                <div class="info-card mb-4" data-aos="fade-up">
                    <h5 class="mb-3"><i class="fas fa-map text-success me-2"></i>Location Map</h5>
                    <div id="map"></div>
                </div>
                
                <!-- Waste Types (from JSON) -->
                <?php if (!empty($waste_types)): ?>
                <div class="info-card mb-4" data-aos="fade-up">
                    <h5 class="mb-3"><i class="fas fa-trash-alt text-success me-2"></i>Accepted Waste Types</h5>
                    <div class="row">
                        <?php foreach ($waste_types as $type): ?>
                            <div class="col-md-6 mb-2">
                                <i class="fas fa-check-circle text-success me-2"></i>
                                <?php echo htmlspecialchars($type); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Services Offered (from station_services table) -->
                <div class="info-card mb-4" data-aos="fade-up">
                    <h5 class="mb-3"><i class="fas fa-recycle text-success me-2"></i>Accepted Items</h5>
                    <?php if (empty($station_services)): ?>
                        <p class="text-muted">Contact station for accepted items</p>
                    <?php else: ?>
                        <?php foreach ($station_services as $service): ?>
                            <span class="service-tag">
                                <i class="fas fa-<?php echo $service['hazard_level'] == 'high' ? 'exclamation-triangle text-danger' : 'check-circle'; ?> me-1"></i>
                                <?php echo htmlspecialchars($service['category_name']); ?>
                                <?php if ($service['price_per_kg'] > 0): ?>
                                    <small class="text-muted">(Ksh <?php echo $service['price_per_kg']; ?>/kg)</small>
                                <?php endif; ?>
                            </span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Facilities -->
                <?php if (!empty($facilities)): ?>
                <div class="info-card mb-4" data-aos="fade-up">
                    <h5 class="mb-3"><i class="fas fa-building text-success me-2"></i>Facilities</h5>
                    <?php foreach ($facilities as $facility): ?>
                        <span class="facility-tag">
                            <i class="fas fa-check-circle me-1"></i>
                            <?php echo htmlspecialchars($facility); ?>
                        </span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                
                <!-- Certifications -->
                <?php if (!empty($certifications)): ?>
                <div class="info-card mb-4" data-aos="fade-up">
                    <h5 class="mb-3"><i class="fas fa-certificate text-success me-2"></i>Certifications</h5>
                    <?php foreach ($certifications as $cert): ?>
                        <span class="cert-tag">
                            <i class="fas fa-award me-1"></i>
                            <?php echo htmlspecialchars($cert); ?>
                        </span>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                
                <!-- Staff/Employees -->
                <?php if (!empty($station_staff)): ?>
                <div class="info-card mb-4" data-aos="fade-up">
                    <h5 class="mb-3"><i class="fas fa-users text-success me-2"></i>Our Team (<?php echo count($station_staff); ?>)</h5>
                    <?php foreach ($station_staff as $staff_member): ?>
                        <div class="staff-card">
                            <div class="staff-avatar">
                                <?php echo strtoupper(substr($staff_member['full_name'], 0, 1)); ?>
                            </div>
                            <div class="flex-grow-1">
                                <div class="d-flex justify-content-between align-items-start">
                                    <h6 class="mb-1"><?php echo htmlspecialchars($staff_member['full_name']); ?></h6>
                                    <span class="position-badge">
                                        <?php 
                                        $position = str_replace('_', ' ', $staff_member['position']);
                                        echo ucwords($position); 
                                        ?>
                                    </span>
                                </div>
                                <p class="small text-muted mb-0">
                                    <i class="fas fa-envelope me-1"></i> <?php echo htmlspecialchars($staff_member['email']); ?><br>
                                    <?php if ($staff_member['phone']): ?>
                                        <i class="fas fa-phone me-1"></i> <?php echo htmlspecialchars($staff_member['phone']); ?>
                                    <?php endif; ?>
                                </p>
                                <?php if ($staff_member['employee_id']): ?>
                                    <small class="text-muted">ID: <?php echo htmlspecialchars($staff_member['employee_id']); ?></small>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                
                <!-- Recent Processing Activity -->
                <?php if (!empty($recent_items)): ?>
                <div class="info-card mb-4" data-aos="fade-up">
                    <h5 class="mb-3"><i class="fas fa-history text-success me-2"></i>Recent Processing</h5>
                    <div class="list-group">
                        <?php foreach ($recent_items as $item): ?>
                            <div class="list-group-item">
                                <div class="d-flex justify-content-between">
                                    <h6 class="mb-1"><?php echo htmlspecialchars($item['category_name']); ?></h6>
                                    <small class="text-muted"><?php echo formatDate($item['processed_date'], 'd M Y'); ?></small>
                                </div>
                                <p class="mb-1">
                                    <strong>Method:</strong> <?php echo ucfirst($item['processing_method']); ?> |
                                    <strong>Weight:</strong> <?php echo $item['weight_processed']; ?> kg
                                </p>
                                <small class="text-muted">Processed by: <?php echo htmlspecialchars($item['recycler_name']); ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Reviews Section -->
                <div class="info-card" data-aos="fade-up">
                    <h5 class="mb-3"><i class="fas fa-star text-success me-2"></i>Reviews</h5>
                    
                    <?php if ($review_success): ?>
                        <div class="alert alert-success"><?php echo $review_success; ?></div>
                    <?php endif; ?>
                    
                    <?php if ($review_error): ?>
                        <div class="alert alert-danger"><?php echo $review_error; ?></div>
                    <?php endif; ?>
                    
                    <!-- Review Form -->
                    <?php if ($user && $user['user_type'] == 'household'): ?>
                        <form method="POST" class="mb-4 p-3 bg-light rounded">
                            <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                            
                            <h6 class="mb-3">Leave a Review</h6>
                            
                            <div class="mb-3">
                                <label class="form-label">Rating</label>
                                <div class="rating">
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                        <input type="radio" name="rating" value="<?php echo $i; ?>" id="star<?php echo $i; ?>" class="btn-check" required>
                                        <label for="star<?php echo $i; ?>" class="btn btn-outline-warning btn-sm p-2"><i class="fas fa-star"></i></label>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="review" class="form-label">Your Review</label>
                                <textarea class="form-control" id="review" name="review" rows="3" required></textarea>
                            </div>
                            
                            <div class="mb-3">
                                <label for="visited_date" class="form-label">Date Visited</label>
                                <input type="date" class="form-control" id="visited_date" name="visited_date" max="<?php echo date('Y-m-d'); ?>">
                            </div>
                            
                            <button type="submit" name="submit_review" class="btn btn-primary-ewms">Submit Review</button>
                        </form>
                    <?php elseif (!$user): ?>
                        <div class="alert alert-info mb-4">
                            <a href="login.php">Login</a> to leave a review.
                        </div>
                    <?php endif; ?>
                    
                    <!-- Reviews List -->
                    <?php if (empty($station_reviews)): ?>
                        <p class="text-muted text-center py-4">No reviews yet. Be the first to review!</p>
                    <?php else: ?>
                        <?php foreach ($station_reviews as $review): ?>
                            <div class="review-card">
                                <div class="d-flex align-items-center mb-2">
                                    <div class="review-avatar me-3">
                                        <?php echo strtoupper(substr($review['full_name'], 0, 1)); ?>
                                    </div>
                                    <div>
                                        <h6 class="mb-0"><?php echo htmlspecialchars($review['full_name']); ?></h6>
                                        <small class="text-muted"><?php echo formatDate($review['created_at'], 'd M Y'); ?></small>
                                    </div>
                                </div>
                                <div class="rating mb-2">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <i class="fas fa-star<?php echo $i <= $review['rating'] ? '' : '-o'; ?>"></i>
                                    <?php endfor; ?>
                                </div>
                                <p class="mb-0"><?php echo nl2br(htmlspecialchars($review['review'])); ?></p>
                                <?php if ($review['visited_date']): ?>
                                    <small class="text-muted mt-2 d-block">Visited: <?php echo formatDate($review['visited_date'], 'd M Y'); ?></small>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- Right Column - Contact & Similar -->
            <div class="col-lg-4">
                <!-- Contact Card -->
                <div class="info-card mb-4" data-aos="fade-left">
                    <h5 class="mb-3"><i class="fas fa-phone text-success me-2"></i>Contact</h5>
                    <?php if ($station['phone']): ?>
                        <p><i class="fas fa-phone-alt me-2 text-muted"></i> <a href="tel:<?php echo $station['phone']; ?>"><?php echo $station['phone']; ?></a></p>
                    <?php endif; ?>
                    <?php if ($station['email']): ?>
                        <p><i class="fas fa-envelope me-2 text-muted"></i> <a href="mailto:<?php echo $station['email']; ?>"><?php echo $station['email']; ?></a></p>
                    <?php endif; ?>
                    <?php if ($station['website']): ?>
                        <p><i class="fas fa-globe me-2 text-muted"></i> <a href="<?php echo $station['website']; ?>" target="_blank">Visit Website</a></p>
                    <?php endif; ?>
                    
                    <!-- Social Media -->
                    <?php if (!empty($social_media)): ?>
                        <div class="mt-3">
                            <h6>Follow Us</h6>
                            <?php if (isset($social_media['facebook'])): ?>
                                <a href="<?php echo $social_media['facebook']; ?>" class="social-link-small" target="_blank"><i class="fab fa-facebook-f"></i></a>
                            <?php endif; ?>
                            <?php if (isset($social_media['twitter'])): ?>
                                <a href="<?php echo $social_media['twitter']; ?>" class="social-link-small" target="_blank"><i class="fab fa-twitter"></i></a>
                            <?php endif; ?>
                            <?php if (isset($social_media['instagram'])): ?>
                                <a href="<?php echo $social_media['instagram']; ?>" class="social-link-small" target="_blank"><i class="fab fa-instagram"></i></a>
                            <?php endif; ?>
                            <?php if (isset($social_media['linkedin'])): ?>
                                <a href="<?php echo $social_media['linkedin']; ?>" class="social-link-small" target="_blank"><i class="fab fa-linkedin-in"></i></a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    
                    <hr>
                    
                    <h6>Manager</h6>
                    <p class="mb-1"><strong><?php echo htmlspecialchars($station['manager_name'] ?? 'Not specified'); ?></strong></p>
                    <?php if ($station['manager_phone']): ?>
                        <p class="small"><i class="fas fa-phone me-1"></i> <?php echo $station['manager_phone']; ?></p>
                    <?php endif; ?>
                    <?php if ($station['manager_email']): ?>
                        <p class="small"><i class="fas fa-envelope me-1"></i> <?php echo $station['manager_email']; ?></p>
                    <?php endif; ?>
                </div>
                
                <!-- Statistics Card -->
                <div class="info-card mb-4" data-aos="fade-left" data-aos-delay="100">
                    <h5 class="mb-3"><i class="fas fa-chart-line text-success me-2"></i>Statistics</h5>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Monthly Capacity:</span>
                        <strong><?php echo number_format($station['capacity'] ?? 0); ?> kg</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span>Current Occupancy:</span>
                        <strong><?php echo number_format($station['current_occupancy'] ?? 0); ?> kg</strong>
                    </div>
                    <?php 
                    $percentage = ($station['capacity'] > 0) ? round(($station['current_occupancy'] / $station['capacity']) * 100) : 0;
                    ?>
                    <div class="progress mt-2">
                        <div class="progress-bar bg-success" style="width: <?php echo $percentage; ?>%">
                            <?php echo $percentage; ?>% Full
                        </div>
                    </div>
                    <div class="d-flex justify-content-between mt-3">
                        <span>Total Processed:</span>
                        <strong><?php echo round($total_weight); ?> kg</strong>
                    </div>
                    <p class="small text-muted mt-2">Established: <?php echo formatDate($station['established_date'] ?? $station['created_at'], 'M Y'); ?></p>
                    <p class="small text-muted">Station Code: <strong><?php echo $station['station_code']; ?></strong></p>
                </div>
                
                <!-- Quick Actions for Logged-in Users -->
                <?php if ($user && $user['user_type'] == 'household'): ?>
                <div class="info-card mb-4" data-aos="fade-left" data-aos-delay="150">
                    <h5 class="mb-3"><i class="fas fa-bolt text-success me-2"></i>Quick Actions</h5>
                    <div class="d-grid gap-2">
                        <a href="users/submit_report.php?station=<?php echo $station_id; ?>" class="btn btn-primary-ewms">
                            <i class="fas fa-plus-circle me-2"></i>Report E-Waste to this Station
                        </a>
                        <a href="users/track_status.php" class="btn btn-outline-ewms">
                            <i class="fas fa-truck me-2"></i>Track Your Reports
                        </a>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Similar Stations -->
                <?php if (!empty($similar_stations)): ?>
                <div class="info-card" data-aos="fade-left" data-aos-delay="200">
                    <h5 class="mb-3"><i class="fas fa-building text-success me-2"></i>Similar Stations</h5>
                    <?php foreach ($similar_stations as $similar): ?>
                        <div class="d-flex align-items-center mb-3 p-2 border-bottom">
                            <div class="flex-grow-1">
                                <h6 class="mb-1"><?php echo htmlspecialchars($similar['station_name']); ?></h6>
                                <small class="text-muted d-block"><?php echo htmlspecialchars(substr($similar['address'], 0, 30)); ?>...</small>
                                <div class="rating small">
                                    <?php 
                                    $sim_rating = round($similar['avg_rating'] ?? 0);
                                    for ($i = 1; $i <= 5; $i++): 
                                    ?>
                                        <i class="fas fa-star<?php echo $i <= $sim_rating ? '' : '-o'; ?>"></i>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <a href="station-details.php?id=<?php echo $similar['station_id']; ?>" class="btn btn-outline-ewms btn-sm">View</a>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Footer -->
<footer class="footer-modern bg-dark text-white py-5">
    <div class="container">
        <div class="row gy-5">
            <div class="col-md-4">
                <h4 class="footer-title text-white">EWMS</h4>
                <p class="text-white-50 w-75">Kenya's fastest growing e‑waste platform – turn trash into green future.</p>
                <div class="mt-4">
                    <a href="#" class="social-icon"><i class="fab fa-facebook-f"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-twitter"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-instagram"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-linkedin-in"></i></a>
                </div>
            </div>
            <div class="col-md-2">
                <h5 class="footer-title text-white">Quick</h5>
                <ul class="list-unstyled">
                    <li><a href="stations.php" class="footer-link">Stations</a></li>
                    <li><a href="how-it-works.php" class="footer-link">How it works</a></li>
                    <li><a href="faq.php" class="footer-link">FAQ</a></li>
                    <li><a href="news.php" class="footer-link">News</a></li>
                </ul>
            </div>
            <div class="col-md-3">
                <h5 class="footer-title text-white">Contact</h5>
                <ul class="list-unstyled">
                    <li><i class="fas fa-map-marker-alt me-2"></i> Nairobi, Kenya</li>
                    <li><i class="fas fa-phone me-2"></i> +254 700 123 456</li>
                    <li><i class="fas fa-envelope me-2"></i> hello@ewms.ke</li>
                </ul>
            </div>
            <div class="col-md-3">
                <h5 class="footer-title text-white">Subscribe</h5>
                <p class="text-white-50 small">Get green tips & rewards</p>
                <form>
                    <div class="input-group">
                        <input type="email" class="form-control bg-dark text-white border-0" placeholder="Email">
                        <button class="btn btn-success" type="submit"><i class="fas fa-paper-plane"></i></button>
                    </div>
                </form>
            </div>
        </div>
        <hr class="text-white-50 mt-5">
        <div class="text-center text-white-50 small">© 2025 EWMS – Electronic Waste Management System. All rights reserved.</div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="https://unpkg.com/aos@next/dist/aos.js"></script>
<script>
    AOS.init({ duration: 900, once: true });
    
    // Navbar scroll
    window.addEventListener('scroll', ()=>{
        const nav = document.getElementById('navbar');
        if (window.scrollY > 40) nav.classList.add('scrolled'); else nav.classList.remove('scrolled');
    });

    // Initialize map
    <?php if ($station['latitude'] && $station['longitude']): ?>
        var map = L.map('map').setView([<?php echo $station['latitude']; ?>, <?php echo $station['longitude']; ?>], 15);
        
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(map);
        
        L.marker([<?php echo $station['latitude']; ?>, <?php echo $station['longitude']; ?>])
            .bindPopup('<b><?php echo addslashes($station['station_name']); ?></b><br><?php echo addslashes($station['address']); ?>')
            .addTo(map);
    <?php endif; ?>
</script>
</body>
</html>