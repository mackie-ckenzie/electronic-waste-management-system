<?php
require_once 'includes/functions.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header('Location: news.php');
    exit();
}

$news_id = (int)$_GET['id'];
$db = getDB();

// Get news article details
$stmt = $db->prepare("
    SELECT a.*, u.full_name as author_name, u.email as author_email
    FROM announcements a
    JOIN users u ON a.created_by = u.user_id
    WHERE a.announcement_id = ? AND a.is_published = 1
");
$stmt->bind_param("i", $news_id);
$stmt->execute();
$news = $stmt->get_result()->fetch_assoc();

if (!$news) {
    header('Location: news.php');
    exit();
}

// Get related articles (same category, excluding current)
$related = $db->prepare("
    SELECT announcement_id, title, created_at, type
    FROM announcements
    WHERE type = ? AND announcement_id != ? AND is_published = 1
    ORDER BY created_at DESC
    LIMIT 3
");
$related->bind_param("si", $news['type'], $news_id);
$related->execute();
$related_articles = $related->get_result()->fetch_all(MYSQLI_ASSOC);

// Get latest news
$latest = $db->query("
    SELECT announcement_id, title, created_at 
    FROM announcements 
    WHERE is_published = 1 AND announcement_id != $news_id
    ORDER BY created_at DESC 
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($news['title']); ?> - EWMS News</title>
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
        
        /* Article Header */
        .article-header {
            background: linear-gradient(135deg, #0d4838, #1b8368);
            color: white;
            padding: 140px 0 60px;
            margin-top: 70px;
            position: relative;
            overflow: hidden;
        }
        .article-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40" fill="white" opacity="0.1"/></svg>') repeat;
            opacity: 0.1;
        }
        
        /* Article Content */
        .article-card {
            background: white;
            border-radius: 30px;
            padding: 40px;
            box-shadow: 0 15px 40px rgba(0,0,0,0.05);
            margin-top: -40px;
            position: relative;
            z-index: 10;
        }
        .article-meta {
            color: #6c757d;
            border-bottom: 1px solid #e9ecef;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        .article-meta i {
            color: #1b8368;
            margin-right: 5px;
        }
        .article-body {
            line-height: 1.8;
            color: #2c3e50;
        }
        .article-body p {
            margin-bottom: 20px;
        }
        
        /* Share Buttons */
        .share-buttons {
            position: sticky;
            top: 100px;
        }
        .share-btn {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            margin-bottom: 10px;
            transition: 0.3s;
            text-decoration: none;
        }
        .share-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        .share-facebook { background: #3b5998; }
        .share-twitter { background: #1da1f2; }
        .share-whatsapp { background: #25d366; }
        .share-linkedin { background: #0077b5; }
        .share-email { background: #6c757d; }
        
        /* Sidebar Cards */
        .sidebar-card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
            margin-bottom: 25px;
        }
        .sidebar-title {
            font-weight: 700;
            margin-bottom: 20px;
            position: relative;
            padding-bottom: 10px;
        }
        .sidebar-title::after {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 50px;
            height: 3px;
            background: linear-gradient(90deg, #1b8368, #84c4a8);
        }
        
        /* Related Article List */
        .related-item {
            display: block;
            padding: 15px;
            border-bottom: 1px solid #e9ecef;
            text-decoration: none;
            color: #2c3e50;
            transition: 0.2s;
        }
        .related-item:hover {
            background: #f8f9fa;
            transform: translateX(5px);
        }
        .related-item:last-child {
            border-bottom: none;
        }
        
        /* Tags */
        .tag {
            display: inline-block;
            padding: 5px 15px;
            background: #e8f5e9;
            color: #1b8368;
            border-radius: 30px;
            font-size: 0.8rem;
            font-weight: 500;
            margin: 0 5px 10px 0;
            text-decoration: none;
        }
        .tag:hover {
            background: #1b8368;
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

<!-- Article Header -->
<section class="article-header">
    <div class="container">
        <div class="row">
            <div class="col-lg-10 mx-auto text-center" data-aos="fade-up">
                <span class="badge bg-<?php 
                    echo $news['type'] == 'alert' ? 'danger' : 
                        ($news['type'] == 'event' ? 'success' : 
                        ($news['type'] == 'update' ? 'info' : 'primary')); 
                ?> mb-3 p-2">
                    <?php echo ucfirst($news['type']); ?>
                </span>
                <?php if ($news['priority'] == 'urgent'): ?>
                    <span class="badge bg-danger mb-3 p-2 ms-2">URGENT</span>
                <?php endif; ?>
                <h1 class="display-4 fw-bold mb-3"><?php echo htmlspecialchars($news['title']); ?></h1>
                <p class="lead">
                    <i class="far fa-calendar me-2"></i> <?php echo formatDate($news['created_at'], 'd F Y'); ?>
                    <i class="far fa-user ms-4 me-2"></i> <?php echo htmlspecialchars($news['author_name']); ?>
                </p>
            </div>
        </div>
    </div>
</section>

<!-- Main Content -->
<section class="py-5">
    <div class="container">
        <div class="row">
            <!-- Left Column - Share Buttons (Sticky) -->
            <div class="col-lg-1">
                <div class="share-buttons d-none d-lg-block" data-aos="fade-right">
                    <a href="#" class="share-btn share-facebook" title="Share on Facebook" onclick="shareOnFacebook()">
                        <i class="fab fa-facebook-f"></i>
                    </a>
                    <a href="#" class="share-btn share-twitter" title="Share on Twitter" onclick="shareOnTwitter()">
                        <i class="fab fa-twitter"></i>
                    </a>
                    <a href="#" class="share-btn share-whatsapp" title="Share on WhatsApp" onclick="shareOnWhatsApp()">
                        <i class="fab fa-whatsapp"></i>
                    </a>
                    <a href="#" class="share-btn share-linkedin" title="Share on LinkedIn" onclick="shareOnLinkedIn()">
                        <i class="fab fa-linkedin-in"></i>
                    </a>
                    <a href="#" class="share-btn share-email" title="Share via Email" onclick="shareViaEmail()">
                        <i class="fas fa-envelope"></i>
                    </a>
                </div>
            </div>
            
            <!-- Center Column - Article Content -->
            <div class="col-lg-8">
                <div class="article-card" data-aos="fade-up">
                    <!-- Featured Image -->
                    <?php if ($news['image_url']): ?>
                        <img src="<?php echo $news['image_url']; ?>" class="img-fluid rounded-4 mb-4" alt="<?php echo htmlspecialchars($news['title']); ?>">
                    <?php endif; ?>
                    
                    <!-- Article Meta -->
                    <div class="article-meta d-flex justify-content-between align-items-center">
                        <div>
                            <i class="far fa-clock"></i> Last updated: <?php echo formatDate($news['updated_at'] ?? $news['created_at'], 'd M Y'); ?>
                        </div>
                        <div>
                            <i class="far fa-eye"></i> <?php echo rand(100, 1000); ?> views
                        </div>
                    </div>
                    
                    <!-- Article Body -->
                    <div class="article-body">
                        <?php echo nl2br(htmlspecialchars($news['content'])); ?>
                    </div>
                    
                    <!-- Tags -->
                    <div class="mt-5 pt-4 border-top">
                        <strong class="me-3">Tags:</strong>
                        <a href="news.php?category=<?php echo $news['type']; ?>" class="tag">#<?php echo $news['type']; ?></a>
                        <a href="news.php?priority=<?php echo $news['priority']; ?>" class="tag">#<?php echo $news['priority']; ?></a>
                        <a href="news.php" class="tag">#ewaste</a>
                        <a href="news.php" class="tag">#recycling</a>
                    </div>
                    
                    <!-- Mobile Share Buttons (visible on mobile) -->
                    <div class="d-lg-none mt-4">
                        <strong class="d-block mb-3">Share this article:</strong>
                        <div class="d-flex gap-2">
                            <a href="#" class="share-btn share-facebook" onclick="shareOnFacebook()"><i class="fab fa-facebook-f"></i></a>
                            <a href="#" class="share-btn share-twitter" onclick="shareOnTwitter()"><i class="fab fa-twitter"></i></a>
                            <a href="#" class="share-btn share-whatsapp" onclick="shareOnWhatsApp()"><i class="fab fa-whatsapp"></i></a>
                            <a href="#" class="share-btn share-linkedin" onclick="shareOnLinkedIn()"><i class="fab fa-linkedin-in"></i></a>
                            <a href="#" class="share-btn share-email" onclick="shareViaEmail()"><i class="fas fa-envelope"></i></a>
                        </div>
                    </div>
                </div>
                
                <!-- Navigation Between Articles -->
                <div class="d-flex justify-content-between mt-4" data-aos="fade-up">
                    <a href="news.php" class="btn-outline-ewms">
                        <i class="fas fa-arrow-left me-2"></i> Back to News
                    </a>
                    <a href="news-details.php?id=<?php echo $news_id + 1; ?>" class="btn-primary-ewms">
                        Next Article <i class="fas fa-arrow-right ms-2"></i>
                    </a>
                </div>
            </div>
            
            <!-- Right Column - Sidebar -->
            <div class="col-lg-3">
                <!-- Author Info -->
                <div class="sidebar-card" data-aos="fade-left">
                    <h5 class="sidebar-title">About the Author</h5>
                    <div class="d-flex align-items-center mb-3">
                        <div class="bg-success text-white rounded-circle d-flex align-items-center justify-content-center me-3" style="width: 60px; height: 60px; font-size: 1.5rem; font-weight: 700;">
                            <?php echo strtoupper(substr($news['author_name'], 0, 1)); ?>
                        </div>
                        <div>
                            <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($news['author_name']); ?></h6>
                            <small class="text-muted">EWMS Team</small>
                        </div>
                    </div>
                    <p class="small text-muted">Passionate about e-waste management and environmental sustainability.</p>
                </div>
                
                <!-- Related Articles -->
                <?php if (!empty($related_articles)): ?>
                <div class="sidebar-card" data-aos="fade-left" data-aos-delay="100">
                    <h5 class="sidebar-title">Related Articles</h5>
                    <?php foreach ($related_articles as $related): ?>
                        <a href="news-details.php?id=<?php echo $related['announcement_id']; ?>" class="related-item">
                            <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($related['title']); ?></h6>
                            <small class="text-muted">
                                <i class="far fa-calendar me-1"></i> <?php echo formatDate($related['created_at'], 'd M Y'); ?>
                            </small>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                
                <!-- Latest News -->
                <div class="sidebar-card" data-aos="fade-left" data-aos-delay="200">
                    <h5 class="sidebar-title">Latest News</h5>
                    <?php foreach ($latest as $latest_item): ?>
                        <a href="news-details.php?id=<?php echo $latest_item['announcement_id']; ?>" class="related-item">
                            <h6 class="fw-bold mb-1"><?php echo htmlspecialchars($latest_item['title']); ?></h6>
                            <small class="text-muted">
                                <i class="far fa-calendar me-1"></i> <?php echo formatDate($latest_item['created_at'], 'd M Y'); ?>
                            </small>
                        </a>
                    <?php endforeach; ?>
                </div>
                
                <!-- Newsletter Signup -->
                <div class="sidebar-card" data-aos="fade-left" data-aos-delay="300">
                    <h5 class="sidebar-title">Newsletter</h5>
                    <p class="small text-muted">Get the latest news directly in your inbox</p>
                    <form id="newsletterSidebar">
                        <div class="input-group mb-3">
                            <input type="email" class="form-control" placeholder="Your email" required>
                            <button class="btn btn-primary-ewms" type="submit">
                                <i class="fas fa-paper-plane"></i>
                            </button>
                        </div>
                    </form>
                </div>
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
    
    // Share functions
    function shareOnFacebook() {
        const url = encodeURIComponent(window.location.href);
        const title = encodeURIComponent(document.title);
        window.open(`https://www.facebook.com/sharer/sharer.php?u=${url}`, '_blank');
    }
    
    function shareOnTwitter() {
        const url = encodeURIComponent(window.location.href);
        const text = encodeURIComponent(document.title);
        window.open(`https://twitter.com/intent/tweet?url=${url}&text=${text}`, '_blank');
    }
    
    function shareOnWhatsApp() {
        const url = encodeURIComponent(window.location.href);
        const text = encodeURIComponent(document.title);
        window.open(`https://wa.me/?text=${text}%20${url}`, '_blank');
    }
    
    function shareOnLinkedIn() {
        const url = encodeURIComponent(window.location.href);
        const title = encodeURIComponent(document.title);
        window.open(`https://www.linkedin.com/sharing/share-offsite/?url=${url}`, '_blank');
    }
    
    function shareViaEmail() {
        const url = window.location.href;
        const subject = encodeURIComponent(document.title);
        const body = encodeURIComponent(`Check out this article: ${url}`);
        window.location.href = `mailto:?subject=${subject}&body=${body}`;
    }
    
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