<?php
require_once 'includes/functions.php';

$db = getDB();
$user = isLoggedIn() ? getUserById($_SESSION['user_id']) : null;

// Get filter parameters
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';
$city = isset($_GET['city']) ? sanitize($_GET['city']) : '';
$service = isset($_GET['service']) ? (int)$_GET['service'] : 0;

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 9;
$offset = ($page - 1) * $limit;

// Build query
$where_clauses = ["status = 'active'"];
$params = [];
$types = "";

if (!empty($search)) {
    $where_clauses[] = "(station_name LIKE ? OR address LIKE ? OR description LIKE ?)";
    $search_term = "%$search%";
    $params = array_merge($params, [$search_term, $search_term, $search_term]);
    $types .= "sss";
}

if (!empty($city)) {
    $where_clauses[] = "address LIKE ?";
    $params[] = "%$city%";
    $types .= "s";
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Get total count
$count_sql = "SELECT COUNT(*) as total FROM recycling_stations $where_sql";
$count_stmt = $db->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_stations = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_stations / $limit);

// Get stations
$sql = "
    SELECT s.*, 
           (SELECT COUNT(*) FROM station_reviews WHERE station_id = s.station_id) as review_count,
           (SELECT AVG(rating) FROM station_reviews WHERE station_id = s.station_id) as avg_rating,
           (SELECT COUNT(*) FROM station_services WHERE station_id = s.station_id) as service_count
    FROM recycling_stations s
    $where_sql
    ORDER BY s.created_at DESC
    LIMIT ? OFFSET ?
";

$stmt = $db->prepare($sql);
$all_params = $params;
$all_types = $types;
$all_params[] = $limit;
$all_params[] = $offset;
$all_types .= "ii";

if (!empty($all_params)) {
    $stmt->bind_param($all_types, ...$all_params);
}
$stmt->execute();
$stations = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get unique cities for filter
$cities = $db->query("
    SELECT DISTINCT 
        TRIM(SUBSTRING_INDEX(address, ',', -1)) as city 
    FROM recycling_stations 
    WHERE status = 'active'
    ORDER BY city
")->fetch_all(MYSQLI_ASSOC);

// Get categories for service filter
$categories = $db->query("SELECT * FROM categories ORDER BY category_name")->fetch_all(MYSQLI_ASSOC);

// Get user's points for displaying
$user_points = 0;
if ($user) {
    $points_query = $db->prepare("SELECT total_points FROM user_points WHERE user_id = ?");
    $points_query->bind_param("i", $_SESSION['user_id']);
    $points_query->execute();
    $points_result = $points_query->get_result();
    $user_points = $points_result->fetch_assoc()['total_points'] ?? 0;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recycling Stations - EWMS</title>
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
            box-shadow: 0 10px 40px rgba(0,20,30,0.1);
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
        
        /* User Points Badge */
        .points-badge {
            background: linear-gradient(135deg, #f7971e, #ffd200);
            color: #333;
            padding: 5px 15px;
            border-radius: 30px;
            font-weight: 600;
            font-size: 0.9rem;
        }
        
        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, #0d4838, #1b8368);
            color: white;
            padding: 140px 0 60px;
            margin-top: 70px;
        }
        
        /* Station Cards */
        .station-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.08);
            transition: 0.3s;
            height: 100%;
            border: 1px solid rgba(27,131,104,0.1);
        }
        .station-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(27,131,104,0.15);
        }
        .station-image {
            height: 200px;
            background-size: cover;
            background-position: center;
            position: relative;
        }
        .station-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: #1b8368;
            color: white;
            padding: 5px 15px;
            border-radius: 25px;
            font-size: 0.85rem;
            font-weight: 600;
        }
        .station-content {
            padding: 20px;
        }
        .rating {
            color: #ffc107;
        }
        
        /* Map */
        #map {
            height: 400px;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        
        /* Filter Section */
        .filter-card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            margin-bottom: 30px;
        }
        
        .pagination .page-link {
            color: #1b8368;
            border-radius: 10px;
            margin: 0 3px;
        }
        .pagination .active .page-link {
            background: #1b8368;
            border-color: #1b8368;
            color: white;
        }
        
        /* Quick Action Buttons */
        .quick-action {
            background: #f8f9fa;
            border-radius: 15px;
            padding: 15px;
            margin-bottom: 20px;
            border-left: 4px solid #1b8368;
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
            <div class="d-flex align-items-center gap-2">
                <?php if ($user): ?>
                    <span class="points-badge me-2">
                        <i class="fas fa-coins me-1"></i> <?php echo $user_points; ?> pts
                    </span>
                    <?php if ($user['user_type'] == 'household'): ?>
                        <a href="users/dashboard.php" class="btn-outline-ewms me-2">Dashboard</a>
                    <?php elseif ($user['user_type'] == 'agent'): ?>
                        <a href="agents/dashboard.php" class="btn-outline-ewms me-2">Dashboard</a>
                    <?php elseif ($user['user_type'] == 'recycler'): ?>
                        <a href="recyclers/dashboard.php" class="btn-outline-ewms me-2">Dashboard</a>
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

<!-- Page Header -->
<section class="page-header">
    <div class="container">
        <h1 class="display-4 fw-bold" data-aos="fade-up">Recycling Stations</h1>
        <p class="lead" data-aos="fade-up" data-aos-delay="100">Find certified e-waste recycling centers near you</p>
    </div>
</section>

<!-- Main Content -->
<section class="py-5">
    <div class="container">
        <!-- Quick Actions for Logged-in Users -->
        <?php if ($user): ?>
        <div class="quick-action" data-aos="fade-up">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h5 class="mb-1"><i class="fas fa-map-signs me-2 text-success"></i>Quick Actions</h5>
                    <p class="text-muted mb-0">Use stations to drop off e-waste directly or find partners for collection</p>
                </div>
                <div class="col-md-4 text-md-end">
                    <?php if ($user['user_type'] == 'household'): ?>
                        <a href="users/submit_report.php" class="btn btn-sm btn-outline-ewms me-2">
                            <i class="fas fa-plus-circle"></i> Report E-Waste
                        </a>
                    <?php elseif ($user['user_type'] == 'recycler'): ?>
                        <a href="recyclers/record_outcome.php" class="btn btn-sm btn-outline-ewms">
                            <i class="fas fa-check-circle"></i> Record Processing
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Map Preview -->
        <div class="mb-5" data-aos="fade-up">
            <div id="map"></div>
        </div>
        
        <!-- Filters -->
        <div class="filter-card" data-aos="fade-up">
            <form method="GET" class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Search</label>
                    <input type="text" class="form-control" name="search" placeholder="Station name or location" value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">City</label>
                    <select class="form-select" name="city">
                        <option value="">All Cities</option>
                        <?php foreach ($cities as $c): ?>
                            <option value="<?php echo trim($c['city']); ?>" <?php echo $city == trim($c['city']) ? 'selected' : ''; ?>>
                                <?php echo trim($c['city']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold">Accepts</label>
                    <select class="form-select" name="service">
                        <option value="0">All Items</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo $cat['category_id']; ?>" <?php echo $service == $cat['category_id'] ? 'selected' : ''; ?>>
                                <?php echo $cat['category_name']; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary-ewms w-100 py-2">Apply Filters</button>
                </div>
            </form>
        </div>
        
        <!-- Results Count -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <p class="text-muted">Found <strong><?php echo $total_stations; ?></strong> stations</p>
            <p class="text-muted">Page <?php echo $page; ?> of <?php echo $total_pages; ?></p>
        </div>
        
        <!-- Stations Grid -->
        <?php if (empty($stations)): ?>
            <div class="text-center py-5">
                <img src="https://cdn-icons-png.flaticon.com/512/7486/7486754.png" alt="No stations" style="width: 150px; opacity: 0.5;">
                <h4 class="mt-4">No stations found</h4>
                <p class="text-muted">Try adjusting your filters</p>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($stations as $index => $station): ?>
                    <div class="col-md-4" data-aos="fade-up" data-aos-delay="<?php echo ($index % 3) * 100; ?>">
                        <div class="station-card">
                            <div class="station-image" style="background-image: url('<?php echo $station['image_url'] ?? 'https://cdn-icons-png.flaticon.com/512/3004/3004454.png'; ?>');">
                                <span class="station-badge">
                                    <i class="fas fa-star me-1"></i> <?php echo number_format($station['avg_rating'] ?? 0, 1); ?>
                                </span>
                            </div>
                            <div class="station-content">
                                <h4 class="fw-bold mb-2"><?php echo htmlspecialchars($station['station_name']); ?></h4>
                                <div class="rating mb-2">
                                    <?php 
                                    $rating = round($station['avg_rating'] ?? 0);
                                    for ($i = 1; $i <= 5; $i++): 
                                    ?>
                                        <i class="fas fa-star<?php echo $i <= $rating ? '' : '-o'; ?>"></i>
                                    <?php endfor; ?>
                                    <span class="text-muted ms-2">(<?php echo $station['review_count'] ?? 0; ?> reviews)</span>
                                </div>
                                <p class="text-muted small mb-2">
                                    <i class="fas fa-map-marker-alt me-2 text-success"></i> <?php echo htmlspecialchars(substr($station['address'], 0, 50)); ?>...
                                </p>
                                <p class="text-muted small mb-3">
                                    <i class="fas fa-clock me-2 text-success"></i> <?php echo htmlspecialchars($station['operating_hours'] ?? 'Mon-Sat 8am-6pm'); ?>
                                </p>
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="badge bg-light text-dark p-2">
                                        <i class="fas fa-recycle me-1"></i> <?php echo $station['service_count'] ?? 0; ?> services
                                    </span>
                                    <div>
                                        <?php if ($user && $user['user_type'] == 'household'): ?>
                                            <a href="users/submit_report.php?station=<?php echo $station['station_id']; ?>" 
                                               class="btn btn-sm btn-outline-success me-1" title="Report to this station">
                                                <i class="fas fa-plus-circle"></i>
                                            </a>
                                        <?php endif; ?>
                                        <a href="station-details.php?id=<?php echo $station['station_id']; ?>" class="btn btn-outline-ewms btn-sm">View Details</a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            
            <!-- Pagination -->
            <?php if ($total_pages > 1): ?>
            <nav class="mt-5">
                <ul class="pagination justify-content-center">
                    <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&city=<?php echo urlencode($city); ?>&service=<?php echo $service; ?>">Previous</a>
                    </li>
                    
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                            <a class="page-link" href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&city=<?php echo urlencode($city); ?>&service=<?php echo $service; ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                    
                    <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                        <a class="page-link" href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&city=<?php echo urlencode($city); ?>&service=<?php echo $service; ?>">Next</a>
                    </li>
                </ul>
            </nav>
            <?php endif; ?>
        <?php endif; ?>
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
    var map = L.map('map').setView([-1.2864, 36.8172], 7);
    
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap contributors'
    }).addTo(map);
    
    // Add station markers
    <?php foreach ($stations as $station): ?>
        <?php if ($station['latitude'] && $station['longitude']): ?>
            L.marker([<?php echo $station['latitude']; ?>, <?php echo $station['longitude']; ?>])
                .bindPopup('<b><?php echo addslashes($station['station_name']); ?></b><br><?php echo addslashes($station['address']); ?>')
                .addTo(map);
        <?php endif; ?>
    <?php endforeach; ?>
</script>
</body>
</html>