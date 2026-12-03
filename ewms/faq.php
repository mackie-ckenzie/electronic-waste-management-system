<?php
require_once 'includes/functions.php';

$db = getDB();

// Get filter parameters
$category = isset($_GET['category']) ? sanitize($_GET['category']) : 'all';
$search = isset($_GET['search']) ? sanitize($_GET['search']) : '';

// Build query
$where_clauses = ["is_published = 1"];
$params = [];
$types = "";

if ($category != 'all') {
    $where_clauses[] = "category = ?";
    $params[] = $category;
    $types .= "s";
}

if (!empty($search)) {
    $where_clauses[] = "(question LIKE ? OR answer LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $types .= "ss";
}

$where_sql = "WHERE " . implode(" AND ", $where_clauses);

// Get FAQs
$sql = "
    SELECT * FROM faqs 
    $where_sql 
    ORDER BY sort_order ASC, faq_id ASC
";
$stmt = $db->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$faqs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get categories with counts
$categories = $db->query("
    SELECT category, COUNT(*) as count 
    FROM faqs 
    WHERE is_published = 1 
    GROUP BY category 
    ORDER BY category
")->fetch_all(MYSQLI_ASSOC);

// Get popular FAQs (most viewed - simulated)
$popular_faqs = $db->query("
    SELECT question, faq_id 
    FROM faqs 
    WHERE is_published = 1 
    ORDER BY sort_order ASC 
    LIMIT 5
")->fetch_all(MYSQLI_ASSOC);

// Get top questions for "Did this answer your question?" section
$top_questions = $db->query("
    SELECT question, faq_id 
    FROM faqs 
    WHERE is_published = 1 
    ORDER BY sort_order ASC 
    LIMIT 3
")->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FAQ - Frequently Asked Questions - EWMS</title>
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
        
        /* Search Section */
        .search-section {
            margin-top: -40px;
            position: relative;
            z-index: 10;
        }
        .search-card {
            background: white;
            border-radius: 30px;
            padding: 40px;
            box-shadow: 0 20px 40px rgba(0,0,0,0.1);
        }
        
        /* Category Pills */
        .category-pill {
            display: inline-block;
            padding: 10px 25px;
            background: #f1f8f5;
            color: #1b8368;
            border-radius: 40px;
            text-decoration: none;
            font-weight: 500;
            transition: 0.3s;
            border: 2px solid transparent;
        }
        .category-pill:hover {
            background: #e0efe8;
            color: #0e5e4a;
            transform: translateY(-2px);
        }
        .category-pill.active {
            background: #1b8368;
            color: white;
            border-color: #1b8368;
        }
        .category-pill .count {
            background: rgba(0,0,0,0.1);
            padding: 2px 8px;
            border-radius: 20px;
            font-size: 0.8rem;
            margin-left: 8px;
        }
        .category-pill.active .count {
            background: rgba(255,255,255,0.2);
        }
        
        /* FAQ Accordion */
        .faq-container {
            max-width: 900px;
            margin: 0 auto;
        }
        .faq-item {
            background: white;
            border-radius: 15px;
            margin-bottom: 15px;
            border: 1px solid rgba(27,131,104,0.1);
            overflow: hidden;
            transition: 0.3s;
        }
        .faq-item:hover {
            border-color: #1b8368;
            box-shadow: 0 5px 20px rgba(27,131,104,0.1);
        }
        .faq-question {
            padding: 20px 25px;
            cursor: pointer;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 600;
            color: #2c3e50;
            transition: 0.3s;
        }
        .faq-question:hover {
            background: #f8fbfa;
        }
        .faq-question i {
            color: #1b8368;
            transition: 0.3s;
        }
        .faq-item.active .faq-question i {
            transform: rotate(180deg);
        }
        .faq-answer {
            padding: 0 25px;
            max-height: 0;
            overflow: hidden;
            transition: 0.3s;
            background: #f8fbfa;
        }
        .faq-item.active .faq-answer {
            padding: 0 25px 20px;
            max-height: 500px;
        }
        .faq-category {
            display: inline-block;
            padding: 3px 12px;
            background: #e8f5e9;
            color: #1b8368;
            border-radius: 30px;
            font-size: 0.75rem;
            font-weight: 600;
            margin-right: 10px;
            text-transform: uppercase;
        }
        
        /* Help Section */
        .help-card {
            background: linear-gradient(135deg, #0d4838, #1b8368);
            border-radius: 30px;
            padding: 50px;
            color: white;
            text-align: center;
        }
        .help-card .btn-light {
            padding: 12px 35px;
            border-radius: 40px;
            font-weight: 600;
        }
        
        /* Category Cards */
        .category-card {
            background: white;
            border-radius: 20px;
            padding: 30px 20px;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            transition: 0.3s;
            height: 100%;
            border: 1px solid rgba(27,131,104,0.1);
            text-decoration: none;
            display: block;
        }
        .category-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(27,131,104,0.15);
        }
        .category-icon {
            width: 70px;
            height: 70px;
            background: #e8f5e9;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: #1b8368;
            margin: 0 auto 15px;
        }
        
        /* Contact Sidebar */
        .contact-card {
            background: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            text-align: center;
        }
        .contact-icon {
            width: 50px;
            height: 50px;
            background: #e8f5e9;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            color: #1b8368;
            margin: 0 auto 15px;
        }
        
        /* Feedback Section */
        .feedback-btns .btn {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            font-size: 1.5rem;
            margin: 0 10px;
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
    <div class="container text-center">
        <h1 class="display-4 fw-bold mb-3" data-aos="fade-up">Frequently Asked Questions</h1>
        <p class="lead mx-auto" style="max-width: 700px;" data-aos="fade-up" data-aos-delay="100">
            Find answers to common questions about e-waste management, recycling, and our platform
        </p>
    </div>
</section>

<!-- Search Section -->
<section class="search-section">
    <div class="container">
        <div class="search-card" data-aos="fade-up">
            <div class="row g-4 align-items-center">
                <div class="col-lg-6">
                    <h4 class="fw-bold mb-2">How can we help you?</h4>
                    <p class="text-muted">Search our FAQ database or browse by category</p>
                </div>
                <div class="col-lg-6">
                    <form method="GET" class="d-flex">
                        <input type="text" class="form-control form-control-lg" name="search" placeholder="Search questions..." value="<?php echo htmlspecialchars($search); ?>">
                        <input type="hidden" name="category" value="<?php echo htmlspecialchars($category); ?>">
                        <button type="submit" class="btn btn-primary-ewms ms-2 px-4">
                            <i class="fas fa-search"></i>
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Category Pills -->
<section class="py-4">
    <div class="container">
        <div class="d-flex flex-wrap gap-2 justify-content-center" data-aos="fade-up">
            <a href="faq.php" class="category-pill <?php echo $category == 'all' ? 'active' : ''; ?>">
                All Categories <span class="count"><?php echo array_sum(array_column($categories, 'count')); ?></span>
            </a>
            <?php foreach ($categories as $cat): ?>
                <a href="?category=<?php echo $cat['category']; ?>" class="category-pill <?php echo $category == $cat['category'] ? 'active' : ''; ?>">
                    <?php echo ucfirst($cat['category']); ?> <span class="count"><?php echo $cat['count']; ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Main FAQ Section -->
<section class="py-4">
    <div class="container">
        <div class="row">
            <div class="col-lg-8">
                <!-- FAQ Accordion -->
                <div class="faq-container">
                    <?php if (empty($faqs)): ?>
                        <div class="text-center py-5" data-aos="fade-up">
                            <img src="https://cdn-icons-png.flaticon.com/512/7486/7486754.png" alt="No results" style="width: 120px; opacity: 0.5;">
                            <h4 class="mt-4">No questions found</h4>
                            <p class="text-muted">Try adjusting your search or category filter</p>
                            <a href="faq.php" class="btn-outline-ewms mt-3">Clear Filters</a>
                        </div>
                    <?php else: ?>
                        <?php foreach ($faqs as $index => $faq): ?>
                            <div class="faq-item" data-aos="fade-up" data-aos-delay="<?php echo ($index % 5) * 50; ?>">
                                <div class="faq-question" onclick="toggleFaq(this)">
                                    <div>
                                        <span class="faq-category"><?php echo ucfirst($faq['category']); ?></span>
                                        <span><?php echo htmlspecialchars($faq['question']); ?></span>
                                    </div>
                                    <i class="fas fa-chevron-down"></i>
                                </div>
                                <div class="faq-answer">
                                    <p class="text-muted mb-0"><?php echo nl2br(htmlspecialchars($faq['answer'])); ?></p>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <!-- Did this help? -->
                <?php if (!empty($faqs)): ?>
                <div class="text-center mt-5 p-4 bg-light rounded-4" data-aos="fade-up">
                    <h5 class="fw-bold mb-3">Did this answer your question?</h5>
                    <div class="feedback-btns">
                        <button class="btn btn-outline-success" onclick="feedback('yes')">
                            <i class="fas fa-smile me-2"></i>Yes
                        </button>
                        <button class="btn btn-outline-danger" onclick="feedback('no')">
                            <i class="fas fa-frown me-2"></i>No
                        </button>
                    </div>
                </div>
                <?php endif; ?>
            </div>
            
            <!-- Sidebar -->
            <div class="col-lg-4">
                <!-- Popular Questions -->
                <?php if (!empty($popular_faqs)): ?>
                <div class="contact-card mb-4" data-aos="fade-left">
                    <div class="contact-icon">
                        <i class="fas fa-star"></i>
                    </div>
                    <h5 class="fw-bold mb-3">Popular Questions</h5>
                    <div class="text-start">
                        <?php foreach ($popular_faqs as $popular): ?>
                            <a href="#<?php echo $popular['faq_id']; ?>" class="d-block text-decoration-none text-muted mb-2 hover-text-success" onclick="scrollToFaq(<?php echo $popular['faq_id']; ?>)">
                                <i class="fas fa-question-circle text-success me-2 small"></i>
                                <?php echo htmlspecialchars(substr($popular['question'], 0, 40)); ?>...
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Quick Categories -->
                <div class="contact-card mb-4" data-aos="fade-left" data-aos-delay="100">
                    <div class="contact-icon">
                        <i class="fas fa-tags"></i>
                    </div>
                    <h5 class="fw-bold mb-3">Browse by Topic</h5>
                    <div class="d-flex flex-wrap gap-2 justify-content-center">
                        <?php foreach ($categories as $cat): ?>
                            <a href="?category=<?php echo $cat['category']; ?>" class="badge bg-light text-dark p-2 text-decoration-none">
                                <?php echo ucfirst($cat['category']); ?> (<?php echo $cat['count']; ?>)
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Still Need Help? -->
                <div class="contact-card" data-aos="fade-left" data-aos-delay="200">
                    <div class="contact-icon">
                        <i class="fas fa-headset"></i>
                    </div>
                    <h5 class="fw-bold mb-3">Still Need Help?</h5>
                    <p class="text-muted small mb-4">Can't find what you're looking for? Contact our support team</p>
                    <div class="d-grid gap-2">
                        <a href="contact.php" class="btn-primary-ewms">
                            <i class="fas fa-envelope me-2"></i>Contact Support
                        </a>
                        <a href="tel:+254700123456" class="btn-outline-ewms mt-2">
                            <i class="fas fa-phone me-2"></i>Call Us
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Help Categories -->
<section class="py-5 bg-light">
    <div class="container">
        <div class="text-center mb-5" data-aos="fade-up">
            <h2 class="section-title">Help Categories</h2>
            <p class="section-subtitle">Browse questions by topic</p>
        </div>
        
        <div class="row g-4">
            <div class="col-md-3" data-aos="fade-up" data-aos-delay="100">
                <a href="?category=general" class="category-card">
                    <div class="category-icon">
                        <i class="fas fa-info-circle"></i>
                    </div>
                    <h5 class="fw-bold mb-2">General</h5>
                    <p class="small text-muted">Basic information about EWMS</p>
                </a>
            </div>
            <div class="col-md-3" data-aos="fade-up" data-aos-delay="150">
                <a href="?category=recycling" class="category-card">
                    <div class="category-icon">
                        <i class="fas fa-recycle"></i>
                    </div>
                    <h5 class="fw-bold mb-2">Recycling</h5>
                    <p class="small text-muted">About the recycling process</p>
                </a>
            </div>
            <div class="col-md-3" data-aos="fade-up" data-aos-delay="200">
                <a href="?category=account" class="category-card">
                    <div class="category-icon">
                        <i class="fas fa-user"></i>
                    </div>
                    <h5 class="fw-bold mb-2">Account</h5>
                    <p class="small text-muted">Managing your account</p>
                </a>
            </div>
            <div class="col-md-3" data-aos="fade-up" data-aos-delay="250">
                <a href="?category=points" class="category-card">
                    <div class="category-icon">
                        <i class="fas fa-gift"></i>
                    </div>
                    <h5 class="fw-bold mb-2">Points & Rewards</h5>
                    <p class="small text-muted">Earning and redeeming points</p>
                </a>
            </div>
        </div>
    </div>
</section>

<!-- Help CTA -->
<section class="py-5">
    <div class="container">
        <div class="help-card" data-aos="zoom-in">
            <h2 class="fw-bold mb-3">Can't find what you're looking for?</h2>
            <p class="lead mb-4">Our support team is ready to help you</p>
            <a href="contact.php" class="btn btn-light btn-lg px-5">Contact Us Now</a>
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
    
    // Toggle FAQ
    function toggleFaq(element) {
        const faqItem = element.closest('.faq-item');
        faqItem.classList.toggle('active');
        
        // Update icon
        const icon = element.querySelector('i');
        if (faqItem.classList.contains('active')) {
            icon.className = 'fas fa-chevron-up';
        } else {
            icon.className = 'fas fa-chevron-down';
        }
    }
    
    // Scroll to FAQ (for popular questions)
    function scrollToFaq(faqId) {
        // This is a simplified version - in production, you'd need to map IDs
        alert('Opening FAQ #' + faqId);
    }
    
    // Feedback function
    function feedback(type) {
        if (type === 'yes') {
            alert('Thank you for your feedback! 😊');
        } else {
            alert('Sorry we couldn\'t help. Please contact support for assistance.');
        }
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
    .section-title {
        font-size: 2.5rem;
        font-weight: 700;
        margin-bottom: 15px;
        position: relative;
        display: inline-block;
    }
    .section-title::after {
        content: '';
        position: absolute;
        bottom: -10px;
        left: 50%;
        transform: translateX(-50%);
        width: 80px;
        height: 4px;
        background: linear-gradient(90deg, #1b8368, #84c4a8);
        border-radius: 4px;
    }
    .section-subtitle {
        color: #6c757d;
        font-size: 1.1rem;
    }
    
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
    
    .hover-text-success:hover {
        color: #1b8368 !important;
    }
</style>
</body>
</html>