<?php
require_once 'includes/functions.php';

$db = getDB();

// Get filter parameters
$category = isset($_GET['category']) ? sanitize($_GET['category']) : '';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Pagination
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 6;
$offset = ($page - 1) * $limit;

// Build query
$where_clauses = ["is_published = 1"];
$params = [];
$types = "";

if (!empty($category)) {
    $where_clauses[] = "type = ?";
    $params[] = $category;
    $types .= "s";
}

if (!empty($search)) {
    $where_clauses[] = "(title LIKE ? OR content LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "ss";
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Get total count
$count_sql = "SELECT COUNT(*) as total FROM announcements $where_sql";
$count_stmt = $db->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_articles = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = ceil($total_articles / $limit);

// Get announcements
$sql = "
    SELECT a.*, u.full_name as author_name
    FROM announcements a
    JOIN users u ON a.created_by = u.user_id
    $where_sql
    ORDER BY 
        CASE priority
            WHEN 'urgent' THEN 1
            WHEN 'high' THEN 2
            WHEN 'medium' THEN 3
            WHEN 'low' THEN 4
        END,
        a.created_at DESC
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
$announcements = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get featured/urgent announcement
$featured = $db->query("
    SELECT * FROM announcements 
    WHERE is_published = 1 AND priority = 'urgent'
    AND (start_date IS NULL OR start_date <= CURDATE())
    AND (end_date IS NULL OR end_date >= CURDATE())
    ORDER BY created_at DESC
    LIMIT 1
")->fetch_assoc();

// Get upcoming events
$upcoming_events = $db->query("
    SELECT * FROM announcements 
    WHERE is_published = 1 AND type = 'event'
    AND start_date >= CURDATE()
    ORDER BY start_date ASC
    LIMIT 3
")->fetch_all(MYSQLI_ASSOC);

// Get categories for filter
$categories = $db->query("
    SELECT DISTINCT type, COUNT(*) as count 
    FROM announcements 
    WHERE is_published = 1 
    GROUP BY type
    ORDER BY type
")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>News & Events - EWMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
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
        
        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, #0d4838, #1b8368);
            color: white;
            padding: 140px 0 80px;
            margin-top: 70px;
            position: relative;
            overflow: hidden;
        }
        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40" fill="white" opacity="0.1"/></svg>') repeat;
            opacity: 0.1;
        }
        
        /* News Cards */
        .news-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            transition: 0.3s;
            height: 100%;
            border: 1px solid rgba(27,131,104,0.1);
        }
        .news-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(27,131,104,0.15);
        }
        .news-image {
            height: 200px;
            background-size: cover;
            background-position: center;
            position: relative;
        }
        .news-category {
            position: absolute;
            top: 15px;
            left: 15px;
            padding: 5px 15px;
            border-radius: 25px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }
        .news-content {
            padding: 25px;
        }
        .news-meta {
            color: #6c757d;
            font-size: 0.9rem;
            margin-bottom: 10px;
        }
        .news-meta i {
            color: #1b8368;
            margin-right: 5px;
        }
        
        /* Featured News */
        .featured-news {
            background: linear-gradient(135deg, #0d4838, #1b8368);
            border-radius: 30px;
            padding: 40px;
            color: white;
            position: relative;
            overflow: hidden;
        }
        .featured-news::before {
            content: 'URGENT';
            position: absolute;
            top: 20px;
            right: 20px;
            background: rgba(255,255,255,0.2);
            padding: 5px 20px;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 700;
            letter-spacing: 2px;
        }
        
        /* Event Cards */
        .event-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 15px;
            border-left: 4px solid #1b8368;
            transition: 0.3s;
        }
        .event-card:hover {
            transform: translateX(5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        .event-date {
            background: #1b8368;
            color: white;
            border-radius: 10px;
            padding: 10px;
            text-align: center;
            min-width: 70px;
        }
        .event-date .day {
            font-size: 1.5rem;
            font-weight: 700;
            line-height: 1;
        }
        .event-date .month {
            font-size: 0.8rem;
            text-transform: uppercase;
        }
        
        /* Filter Sidebar */
        .filter-card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        .filter-link {
            display: block;
            padding: 10px 15px;
            color: #495057;
            text-decoration: none;
            border-radius: 10px;
            transition: 0.2s;
        }
        .filter-link:hover {
            background: #e8f5e9;
            color: #1b8368;
        }
        .filter-link.active {
            background: #1b8368;
            color: white;
        }
        .filter-link .count {
            float: right;
            background: rgba(0,0,0,0.05);
            padding: 2px 8px;
            border-radius: 15px;
            font-size: 0.8rem;
        }
        .filter-link.active .count {
            background: rgba(255,255,255,0.2);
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
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="dashboard.php" class="btn-outline-ewms me-2">Dashboard</a>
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
        <div class="row">
            <div class="col-lg-8" data-aos="fade-right">
                <h1 class="display-4 fw-bold mb-3">News & Events</h1>
                <p class="lead">Stay updated with the latest in e-waste management, community events, and environmental news.</p>
            </div>
            <div class="col-lg-4 text-center" data-aos="fade-left">
                <img src="https://cdn-icons-png.flaticon.com/512/3132/3132693.png" alt="News" style="max-height: 150px;" class="img-fluid">
            </div>
        </div>
    </div>
</section>

<!-- Main Content -->
<section class="py-5">
    <div class="container">
        <div class="row">
            <!-- Left Column - News Feed -->
            <div class="col-lg-8">
                <!-- Search Bar -->
                <form method="GET" class="mb-4" data-aos="fade-up">
                    <div class="input-group">
                        <input type="text" class="form-control form-control-lg" name="search" placeholder="Search news..." value="<?php echo htmlspecialchars($search); ?>">
                        <input type="hidden" name="category" value="<?php echo htmlspecialchars($category); ?>">
                        <button class="btn btn-primary-ewms" type="submit">
                            <i class="fas fa-search me-2"></i>Search
                        </button>
                    </div>
                </form>
                
                <!-- Featured Urgent News -->
                <?php if ($featured && empty($search)): ?>
                    <div class="featured-news mb-5" data-aos="fade-up">
                        <span class="badge bg-danger mb-3">URGENT</span>
                        <h2 class="fw-bold mb-3"><?php echo htmlspecialchars($featured['title']); ?></h2>
                        <p class="mb-4"><?php echo htmlspecialchars(substr($featured['content'], 0, 200)); ?>...</p>
                        <div class="d-flex justify-content-between align-items-center">
                            <small><i class="far fa-clock me-2"></i> <?php echo formatDate($featured['created_at'], 'd M Y'); ?></small>
                            <a href="news-details.php?id=<?php echo $featured['announcement_id']; ?>" class="btn btn-light">Read More →</a>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- News Grid -->
                <?php if (empty($announcements)): ?>
                    <div class="text-center py-5" data-aos="fade-up">
                        <img src="https://cdn-icons-png.flaticon.com/512/7486/7486754.png" alt="No news" style="width: 150px; opacity: 0.5;">
                        <h4 class="mt-4">No news found</h4>
                        <p class="text-muted">Check back later for updates</p>
                    </div>
                <?php else: ?>
                    <div class="row g-4">
                        <?php foreach ($announcements as $index => $news): ?>
                            <div class="col-md-6" data-aos="fade-up" data-aos-delay="<?php echo ($index % 2) * 100; ?>">
                                <div class="news-card">
                                    <div class="news-image" style="background-image: url('<?php echo $news['image_url'] ?? 'https://images.unsplash.com/photo-1532996122724-e3c354a0b15b?ixlib=rb-1.2.1&auto=format&fit=crop&w=1350&q=80'; ?>');">
                                        <span class="news-category bg-<?php 
                                            echo $news['type'] == 'alert' ? 'danger' : 
                                                ($news['type'] == 'event' ? 'success' : 
                                                ($news['type'] == 'update' ? 'info' : 'primary')); 
                                        ?> text-white">
                                            <?php echo ucfirst($news['type']); ?>
                                        </span>
                                    </div>
                                    <div class="news-content">
                                        <?php if ($news['priority'] == 'high'): ?>
                                            <span class="badge bg-warning text-dark mb-2">High Priority</span>
                                        <?php endif; ?>
                                        <h5 class="fw-bold mb-2"><?php echo htmlspecialchars($news['title']); ?></h5>
                                        <div class="news-meta">
                                            <small><i class="far fa-calendar"></i> <?php echo formatDate($news['created_at'], 'd M Y'); ?></small>
                                            <small class="ms-3"><i class="far fa-user"></i> <?php echo htmlspecialchars($news['author_name']); ?></small>
                                        </div>
                                        <p class="text-muted mb-3"><?php echo htmlspecialchars(substr($news['content'], 0, 100)); ?>...</p>
                                        <a href="news-details.php?id=<?php echo $news['announcement_id']; ?>" class="btn-outline-ewms btn-sm">Read More →</a>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    
                    <!-- Pagination -->
                    <?php if ($total_pages > 1): ?>
                    <nav class="mt-5" data-aos="fade-up">
                        <ul class="pagination justify-content-center">
                            <li class="page-item <?php echo $page <= 1 ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page - 1; ?>&category=<?php echo urlencode($category); ?>&search=<?php echo urlencode($search); ?>">Previous</a>
                            </li>
                            
                            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&category=<?php echo urlencode($category); ?>&search=<?php echo urlencode($search); ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>
                            
                            <li class="page-item <?php echo $page >= $total_pages ? 'disabled' : ''; ?>">
                                <a class="page-link" href="?page=<?php echo $page + 1; ?>&category=<?php echo urlencode($category); ?>&search=<?php echo urlencode($search); ?>">Next</a>
                            </li>
                        </ul>
                    </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
            
            <!-- Right Column - Sidebar -->
            <div class="col-lg-4">
                <!-- Categories Filter -->
                <div class="filter-card mb-4" data-aos="fade-left">
                    <h5 class="fw-bold mb-3">Categories</h5>
                    <a href="news.php" class="filter-link <?php echo empty($category) ? 'active' : ''; ?>">
                        All News <span class="count"><?php echo array_sum(array_column($categories, 'count')); ?></span>
                    </a>
                    <?php foreach ($categories as $cat): ?>
                        <a href="?category=<?php echo $cat['type']; ?>" class="filter-link <?php echo $category == $cat['type'] ? 'active' : ''; ?>">
                            <?php echo ucfirst($cat['type']); ?> <span class="count"><?php echo $cat['count']; ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
                
                <!-- Upcoming Events -->
                <?php if (!empty($upcoming_events)): ?>
                <div class="filter-card mb-4" data-aos="fade-left" data-aos-delay="100">
                    <h5 class="fw-bold mb-3"><i class="far fa-calendar-alt me-2 text-success"></i>Upcoming Events</h5>
                    <?php foreach ($upcoming_events as $event): ?>
                        <div class="event-card d-flex">
                            <div class="event-date me-3">
                                <div class="day"><?php echo date('d', strtotime($event['start_date'])); ?></div>
                                <div class="month"><?php echo date('M', strtotime($event['start_date'])); ?></div>
                            </div>
                            <div>
                                <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($event['title']); ?></h6>
                                <small class="text-muted"><?php echo htmlspecialchars(substr($event['content'], 0, 50)); ?>...</small>
                                <br>
                                <a href="news-details.php?id=<?php echo $event['announcement_id']; ?>" class="small text-success">Learn more →</a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                
                <!-- Newsletter Signup -->
                <div class="filter-card" data-aos="fade-left" data-aos-delay="200">
                    <h5 class="fw-bold mb-3">Newsletter</h5>
                    <p class="small text-muted">Subscribe to get the latest news and updates</p>
                    <form id="newsletterSidebar">
                        <div class="input-group mb-3">
                            <input type="email" class="form-control" placeholder="Your email" required>
                            <button class="btn btn-primary-ewms" type="submit">
                                <i class="fas fa-paper-plane"></i>
                            </button>
                        </div>
                    </form>
                    <div class="text-center">
                        <span class="badge bg-light text-dark p-2">
                            <i class="fas fa-newspaper me-1"></i> Weekly digest
                        </span>
                    </div>
                </div>
                
                <!-- Connect With Us -->
                <div class="filter-card mt-4 text-center" data-aos="fade-left" data-aos-delay="300">
                    <h5 class="fw-bold mb-3">Connect With Us</h5>
                    <div class="d-flex justify-content-center gap-2">
                        <a href="#" class="btn btn-outline-primary rounded-circle p-3"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" class="btn btn-outline-info rounded-circle p-3"><i class="fab fa-twitter"></i></a>
                        <a href="#" class="btn btn-outline-danger rounded-circle p-3"><i class="fab fa-instagram"></i></a>
                        <a href="#" class="btn btn-outline-primary rounded-circle p-3"><i class="fab fa-linkedin-in"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Call to Action -->
<section class="py-5 bg-light">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-8" data-aos="fade-right">
                <h2 class="fw-bold mb-3">Want to share your story?</h2>
                <p class="lead mb-0">If you have news or events related to e-waste management, let us know!</p>
            </div>
            <div class="col-lg-4 text-lg-end" data-aos="fade-left">
                <a href="contact.php" class="btn-primary-ewms btn-lg py-3 px-5">Contact Us →</a>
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
<script src="https://unpkg.com/aos@next/dist/aos.js"></script>
<script>
    AOS.init({ duration: 900, once: true });
    
    // Navbar scroll
    window.addEventListener('scroll', ()=>{
        const nav = document.getElementById('navbar');
        if (window.scrollY > 40) nav.classList.add('scrolled'); else nav.classList.remove('scrolled');
    });
    
    // Newsletter form
    document.querySelectorAll('form').forEach(form => {
        form.addEventListener('submit', (e)=>{
            e.preventDefault();
            alert('📧 Thank you for subscribing! You’ll receive green updates.');
            form.reset();
        });
    });
</script>

<style>
    .footer-title {
        font-weight: 600;
        margin-bottom: 20px;
        position: relative;
    }
    .footer-title::after {
        content: '';
        position: absolute;
        bottom: -8px;
        left: 0;
        width: 40px;
        height: 3px;
        background: #65b891;
    }
    .footer-link {
        color: #bdd9cf;
        text-decoration: none;
        transition: 0.2s;
        display: inline-block;
        margin-bottom: 8px;
    }
    .footer-link:hover { color: white; transform: translateX(5px); }
    .social-icon {
        width: 38px;
        height: 38px;
        background: #1f4d3b;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        color: white;
        margin-right: 8px;
        transition: 0.2s;
    }
    .social-icon:hover { background: #338a65; transform: translateY(-4px); }
</style>
</body>
</html>