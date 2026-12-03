<?php
require_once '../includes/functions.php';
require_once '../includes/staff_permissions.php';
requireRole('station_staff');

$page_title = 'Station Overview';
$user = getUserById($_SESSION['user_id']);
$position = $user['position'] ?? 'staff';
$permissions = getStaffPermissions($position);
$db = getDB();

$station_id = $user['station_id'];

// Get station details with all fields - REMOVED subqueries that use a.station_id
$stmt = $db->prepare("
    SELECT s.*, 
           (SELECT COUNT(*) FROM station_reviews WHERE station_id = s.station_id) as review_count,
           (SELECT AVG(rating) FROM station_reviews WHERE station_id = s.station_id) as avg_rating,
           (SELECT COUNT(*) FROM users WHERE station_id = s.station_id AND user_type = 'station_staff' AND is_active = 1) as staff_count
    FROM recycling_stations s
    WHERE s.station_id = ?
");
$stmt->bind_param("i", $station_id);
$stmt->execute();
$station = $stmt->get_result()->fetch_assoc();

// Set default values for counts since assignments table doesn't have station_id
$station['active_pickups'] = 0;
$station['pending_processing'] = 0;

// Parse JSON fields if they exist
$waste_types = !empty($station['waste_types']) ? json_decode($station['waste_types'], true) : [];
$facilities = !empty($station['facilities']) ? json_decode($station['facilities'], true) : [];
$certifications = !empty($station['certifications']) ? json_decode($station['certifications'], true) : [];
$social_media = !empty($station['social_media']) ? json_decode($station['social_media'], true) : [];

// Get all staff members
$staff = $db->prepare("
    SELECT user_id, full_name, position, employee_id, phone, email, hire_date
    FROM users
    WHERE station_id = ? AND user_type = 'station_staff' AND is_active = 1
    ORDER BY 
        CASE position
            WHEN 'station_manager' THEN 1
            WHEN 'supervisor' THEN 2
            WHEN 'technician' THEN 3
            WHEN 'receptionist' THEN 4
            WHEN 'driver' THEN 5
            ELSE 6
        END,
        full_name
");
$staff->bind_param("i", $station_id);
$staff->execute();
$station_staff = $staff->get_result()->fetch_all(MYSQLI_ASSOC);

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

// Get recent reviews
$reviews = $db->prepare("
    SELECT sr.*, u.full_name
    FROM station_reviews sr
    JOIN users u ON sr.user_id = u.user_id
    WHERE sr.station_id = ?
    ORDER BY sr.created_at DESC
    LIMIT 5
");
$reviews->bind_param("i", $station_id);
$reviews->execute();
$station_reviews = $reviews->get_result()->fetch_all(MYSQLI_ASSOC);

// Get monthly processing stats - REMOVED JOIN to assignments
$monthly_stats = $db->prepare("
    SELECT 
        DATE_FORMAT(po.processed_date, '%Y-%m') as month,
        COUNT(*) as total_items,
        SUM(po.weight_processed) as total_weight
    FROM processing_outcomes po
    WHERE po.recycler_id IN (SELECT user_id FROM users WHERE station_id = ?)
    GROUP BY DATE_FORMAT(po.processed_date, '%Y-%m')
    ORDER BY month DESC
    LIMIT 6
");
$monthly_stats->bind_param("i", $station_id);
$monthly_stats->execute();
$monthly = $monthly_stats->get_result()->fetch_all(MYSQLI_ASSOC);

// Calculate totals
$total_weight = 0;
$total_items = 0;
foreach ($monthly as $m) {
    $total_weight += $m['total_weight'];
    $total_items += $m['total_items'];
}

$current_page_file = basename($_SERVER['PHP_SELF']);
?>
<!-- REST OF YOUR HTML REMAINS EXACTLY THE SAME -->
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
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
            height: 100%;
            border-left: 4px solid #1b8368;
            transition: 0.3s;
        }
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(27,131,104,0.1);
        }
        .info-section {
            background: white;
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.05);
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
        }
        .service-tag {
            background: #e8f5e9;
            color: #1b8368;
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 0.9rem;
            display: inline-block;
            margin: 0 5px 10px 0;
            border: 1px solid rgba(27,131,104,0.2);
        }
        .facility-tag {
            background: #f8f9fa;
            color: #495057;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-block;
            margin: 0 5px 10px 0;
        }
        .cert-tag {
            background: #fff3cd;
            color: #856404;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            display: inline-block;
            margin: 0 5px 10px 0;
        }
        .rating {
            color: #ffc107;
        }
        .review-card {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 10px;
        }
        .manager-badge {
            background: gold;
            color: #333;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <?php include 'sidebar.php'; ?>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Station Overview</h1>
                    <div>
                        <span class="badge bg-success p-2">Station Code: <?php echo $station['station_code'] ?? 'N/A'; ?></span>
                        <?php if ($position == 'station_manager'): ?>
                            <span class="badge bg-warning text-dark p-2 ms-2"><i class="fas fa-crown"></i> Manager</span>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Station Header -->
                <div class="info-section">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h3 class="mb-2"><?php echo htmlspecialchars($station['station_name']); ?></h3>
                            <p class="text-muted mb-2">
                                <i class="fas fa-map-marker-alt text-success me-2"></i>
                                <?php echo htmlspecialchars($station['address']); ?>
                            </p>
                            <div class="rating mb-2">
                                <?php 
                                $rating = round($station['avg_rating'] ?? 0);
                                for ($i = 1; $i <= 5; $i++): 
                                ?>
                                    <i class="fas fa-star<?php echo $i <= $rating ? '' : '-o'; ?>"></i>
                                <?php endfor; ?>
                                <span class="text-muted ms-2">(<?php echo $station['review_count'] ?? 0; ?> reviews)</span>
                            </div>
                            <p class="mb-0">
                                <i class="fas fa-calendar-alt text-success me-2"></i>
                                Established: <?php echo formatDate($station['established_date'] ?? $station['created_at'], 'd M Y'); ?>
                            </p>
                        </div>
                        <div class="col-md-4 text-md-end">
                            <div class="d-inline-block text-center">
                                <div class="display-4 fw-bold text-success"><?php echo $station['staff_count'] ?? 0; ?></div>
                                <small class="text-muted">Staff Members</small>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Statistics Cards -->
                <div class="row g-4 mb-4">
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="text-muted mb-1">Active Pickups</h6>
                                    <h3 class="mb-0"><?php echo $station['active_pickups'] ?? 0; ?></h3>
                                </div>
                                <div class="text-success">
                                    <i class="fas fa-truck fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="text-muted mb-1">Pending Processing</h6>
                                    <h3 class="mb-0"><?php echo $station['pending_processing'] ?? 0; ?></h3>
                                </div>
                                <div class="text-warning">
                                    <i class="fas fa-clock fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="text-muted mb-1">Total Processed</h6>
                                    <h3 class="mb-0"><?php echo round($total_weight); ?> kg</h3>
                                </div>
                                <div class="text-success">
                                    <i class="fas fa-recycle fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h6 class="text-muted mb-1">Services</h6>
                                    <h3 class="mb-0"><?php echo count($station_services); ?></h3>
                                </div>
                                <div class="text-info">
                                    <i class="fas fa-tags fa-2x"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row">
                    <!-- Left Column - Station Details -->
                    <div class="col-md-6">
                        <!-- Contact Information -->
                        <div class="info-section">
                            <h5 class="mb-3"><i class="fas fa-phone text-success me-2"></i>Contact Information</h5>
                            <div class="row">
                                <div class="col-md-6">
                                    <p class="mb-2">
                                        <strong><i class="fas fa-phone-alt me-2"></i>Phone:</strong><br>
                                        <?php echo htmlspecialchars($station['phone'] ?? 'Not available'); ?>
                                    </p>
                                    <p class="mb-2">
                                        <strong><i class="fas fa-envelope me-2"></i>Email:</strong><br>
                                        <?php echo htmlspecialchars($station['email'] ?? 'Not available'); ?>
                                    </p>
                                </div>
                                <div class="col-md-6">
                                    <p class="mb-2">
                                        <strong><i class="fas fa-globe me-2"></i>Website:</strong><br>
                                        <?php if ($station['website']): ?>
                                            <a href="<?php echo $station['website']; ?>" target="_blank">Visit Website</a>
                                        <?php else: ?>
                                            Not available
                                        <?php endif; ?>
                                    </p>
                                    <p class="mb-2">
                                        <strong><i class="fas fa-user-tie me-2"></i>Manager:</strong><br>
                                        <?php echo htmlspecialchars($station['manager_name'] ?? 'Not specified'); ?>
                                    </p>
                                </div>
                            </div>

                            <!-- Social Media -->
                            <?php if (!empty($social_media)): ?>
                                <hr>
                                <h6 class="mb-2">Social Media</h6>
                                <div>
                                    <?php if (isset($social_media['facebook'])): ?>
                                        <a href="<?php echo $social_media['facebook']; ?>" class="btn btn-sm btn-outline-primary me-1" target="_blank">
                                            <i class="fab fa-facebook-f"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (isset($social_media['twitter'])): ?>
                                        <a href="<?php echo $social_media['twitter']; ?>" class="btn btn-sm btn-outline-info me-1" target="_blank">
                                            <i class="fab fa-twitter"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (isset($social_media['instagram'])): ?>
                                        <a href="<?php echo $social_media['instagram']; ?>" class="btn btn-sm btn-outline-danger me-1" target="_blank">
                                            <i class="fab fa-instagram"></i>
                                        </a>
                                    <?php endif; ?>
                                    <?php if (isset($social_media['linkedin'])): ?>
                                        <a href="<?php echo $social_media['linkedin']; ?>" class="btn btn-sm btn-outline-secondary" target="_blank">
                                            <i class="fab fa-linkedin-in"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Operating Hours -->
                        <div class="info-section">
                            <h5 class="mb-3"><i class="fas fa-clock text-success me-2"></i>Operating Hours</h5>
                            <p><?php echo nl2br(htmlspecialchars($station['operating_hours'] ?? 'Monday - Friday: 8:00 AM - 5:00 PM')); ?></p>
                        </div>

                        <!-- Accepted Items -->
                        <div class="info-section">
                            <h5 class="mb-3"><i class="fas fa-recycle text-success me-2"></i>Accepted Items</h5>
                            <?php if (empty($station_services)): ?>
                                <p class="text-muted">No services configured.</p>
                            <?php else: ?>
                                <?php foreach ($station_services as $service): ?>
                                    <span class="service-tag">
                                        <i class="fas fa-<?php echo $service['hazard_level'] == 'high' ? 'exclamation-triangle' : 'check-circle'; ?> me-1"></i>
                                        <?php echo htmlspecialchars($service['category_name']); ?>
                                        <?php if ($service['price_per_kg'] > 0): ?>
                                            <small class="text-muted">(Ksh <?php echo $service['price_per_kg']; ?>/kg)</small>
                                        <?php endif; ?>
                                    </span>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Right Column -->
                    <div class="col-md-6">
                        <!-- Staff Members -->
                        <div class="info-section">
                            <h5 class="mb-3"><i class="fas fa-users text-success me-2"></i>Staff Members (<?php echo count($station_staff); ?>)</h5>
                            <?php if (empty($station_staff)): ?>
                                <p class="text-muted">No staff members.</p>
                            <?php else: ?>
                                <?php foreach ($station_staff as $staff_member): ?>
                                    <div class="d-flex align-items-center mb-3 pb-2 border-bottom">
                                        <div class="staff-avatar me-3">
                                            <?php echo strtoupper(substr($staff_member['full_name'], 0, 1)); ?>
                                        </div>
                                        <div class="flex-grow-1">
                                            <h6 class="mb-1">
                                                <?php echo htmlspecialchars($staff_member['full_name']); ?>
                                                <?php if ($staff_member['position'] == 'station_manager'): ?>
                                                    <span class="manager-badge ms-2">Manager</span>
                                                <?php endif; ?>
                                                <?php if ($staff_member['user_id'] == $_SESSION['user_id']): ?>
                                                    <span class="badge bg-success ms-2">You</span>
                                                <?php endif; ?>
                                            </h6>
                                            <small class="text-muted">
                                                <?php echo ucfirst(str_replace('_', ' ', $staff_member['position'])); ?>
                                                <?php if ($staff_member['employee_id']): ?>
                                                    | ID: <?php echo $staff_member['employee_id']; ?>
                                                <?php endif; ?>
                                            </small>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <!-- Monthly Statistics -->
                        <div class="info-section">
                            <h5 class="mb-3"><i class="fas fa-chart-line text-success me-2"></i>Monthly Processing</h5>
                            <?php if (empty($monthly)): ?>
                                <p class="text-muted">No processing data available.</p>
                            <?php else: ?>
                                <div class="table-responsive">
                                    <table class="table table-sm">
                                        <thead>
                                            <tr>
                                                <th>Month</th>
                                                <th>Items</th>
                                                <th>Weight (kg)</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($monthly as $m): ?>
                                                <tr>
                                                    <td><?php echo date('M Y', strtotime($m['month'] . '-01')); ?></td>
                                                    <td><?php echo $m['total_items']; ?></td>
                                                    <td><?php echo round($m['total_weight']); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <p class="small text-muted mt-2">
                                    <strong>Total:</strong> <?php echo $total_items; ?> items | <?php echo round($total_weight); ?> kg
                                </p>
                            <?php endif; ?>
                        </div>

                        <!-- Recent Reviews -->
                        <?php if (!empty($station_reviews)): ?>
                        <div class="info-section">
                            <h5 class="mb-3"><i class="fas fa-star text-success me-2"></i>Recent Reviews</h5>
                            <?php foreach ($station_reviews as $review): ?>
                                <div class="review-card">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <h6 class="mb-0"><?php echo htmlspecialchars($review['full_name']); ?></h6>
                                        <small class="text-muted"><?php echo formatDate($review['created_at'], 'd M Y'); ?></small>
                                    </div>
                                    <div class="rating mb-2">
                                        <?php for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="fas fa-star<?php echo $i <= $review['rating'] ? '' : '-o'; ?>"></i>
                                        <?php endfor; ?>
                                    </div>
                                    <p class="small mb-0"><?php echo nl2br(htmlspecialchars($review['review'])); ?></p>
                                </div>
                            <?php endforeach; ?>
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