<?php
// Enable error reporting for debugging (remove in production)
ini_set('display_errors', 1);
error_reporting(E_ALL);

// Start session at the VERY TOP before any output
session_start();

// Define database connection function
function getDB() {
    // Database configuration - UPDATE THESE WITH YOUR CREDENTIALS
    $host = 'localhost';
    $username = 'root';      // Change this to your database username
    $password = '';          // Change this to your database password
    $database = 'ewms_db';   // CHANGED: from 'ewms' to 'ewms_db'
    
    // Create connection - FIXED: removed incorrect assignment
    $conn = new mysqli($host, $username, $password, $database);
    
    // Check connection
    if ($conn->connect_error) {
        // Log error instead of displaying to users in production
        error_log("Database connection failed: " . $conn->connect_error);
        return false;
    }
    
    // Set charset to UTF-8
    $conn->set_charset("utf8");
    
    return $conn;
}

// Function to get current language
if (!function_exists('getCurrentLanguage')) {
    function getCurrentLanguage() {
        return isset($_SESSION['lang']) ? $_SESSION['lang'] : 'en';
    }
}

// Handle language switching - FIXED: added redirect
if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'sw'])) {
    $_SESSION['lang'] = $_GET['lang'];
    header("Location: " . strtok($_SERVER["REQUEST_URI"], '?'));
    exit;
}

// Get current language
$current_lang = getCurrentLanguage();

// Load translations
$translations = [];

// Load English translations (default)
if (file_exists("languages/en.php")) {
    $translations['en'] = include "languages/en.php";
} else {
    // Fallback English translations
    $translations['en'] = [
        'app_name' => 'EWMS',
        'app_slogan' => 'Electronic Waste Management System',
        'nav_home' => 'Home',
        'nav_stations' => 'Stations',
        'nav_how_it_works' => 'How it works',
        'nav_news' => 'News',
        'nav_faq' => 'FAQ',
        'nav_contact' => 'Contact',
        'nav_dashboard' => 'Dashboard',
        'nav_logout' => 'Logout',
        'nav_login' => 'Login',
        'nav_register' => 'Register',
        'hero_title' => 'Turn E-Waste into Green Impact',
        'hero_subtitle' => 'Kenya\'s trusted platform for responsible electronics recycling. Earn rewards while protecting our planet.',
        'hero_get_started' => 'Get Started',
        'hero_find_stations' => 'Find Stations',
        'hero_happy_users' => 'Happy Users',
        'hero_stations' => 'Active Stations',
        'hero_recycled' => 'Recycled',
        'how_it_works_title' => 'How It Works',
        'how_it_works_subtitle' => 'Three simple steps to responsible recycling',
        'step1_title' => '1. Register',
        'step1_desc' => 'Create your free account in minutes and join the green movement.',
        'step2_title' => '2. Schedule',
        'step2_desc' => 'Book a pickup or find the nearest drop-off station.',
        'step3_title' => '3. Earn Rewards',
        'step3_desc' => 'Get points for every item recycled and redeem amazing rewards.',
        'stations_title' => 'Collection Stations',
        'stations_subtitle' => 'Find a drop-off point near you',
        'stations_accepts' => 'Accepts all electronics',
        'stations_batteries' => 'Specializes in batteries',
        'stations_rewards' => 'Double points weekend',
        'stations_view_all' => 'View All Stations',
        'testimonials_title' => 'Success Stories',
        'testimonials_subtitle' => 'Join thousands of satisfied recyclers',
        'cta_title' => 'Ready to Make a Difference?',
        'cta_subtitle' => 'Join EWMS today and start earning rewards for recycling',
        'cta_button' => 'Join Now - It\'s Free',
        'cta_nospam' => 'No spam, just green updates',
        'footer_description' => 'Making e-waste management accessible, rewarding, and impactful for everyone.',
        'footer_quick' => 'Quick Links',
        'footer_contact' => 'Contact Us',
        'footer_subscribe' => 'Stay Updated',
        'footer_subscribe_text' => 'Get tips and news about e-waste recycling',
        'footer_subscribe_button' => 'Subscribe',
        'footer_copyright' => '© 2025 EWMS - Electronic Waste Management System. All rights reserved.'
    ];
}

// Load Swahili translations
if (file_exists("languages/sw.php")) {
    $translations['sw'] = include "languages/sw.php";
}

// Translation function
function __($key) {
    global $translations, $current_lang;
    
    // Return translation for current language if exists
    if (isset($translations[$current_lang][$key])) {
        return $translations[$current_lang][$key];
    }
    
    // Fallback to English
    if (isset($translations['en'][$key])) {
        return $translations['en'][$key];
    }
    
    // Return key if no translation found
    return $key;
}

// Check if user is properly logged in with a valid user_id
$is_logged_in = false;
$user_type = '';
$db_error = false;

// FIXED: Added check for !empty and better session validation
if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id']) && is_numeric($_SESSION['user_id']) && $_SESSION['user_id'] > 0) {
    // Get database connection
    $db = getDB();
    
    if ($db) {
        // Verify the user still exists in database
        $check = $db->prepare("SELECT user_id, user_type FROM users WHERE user_id = ? AND is_active = 1");
        if ($check) {
            $check->bind_param("i", $_SESSION['user_id']);
            $check->execute();
            $result = $check->get_result();
            
            if ($result && $result->num_rows === 1) {
                $user = $result->fetch_assoc();
                $is_logged_in = true;
                $user_type = $user['user_type'];
                
                // Update session with latest user_type if it changed
                if (isset($_SESSION['user_type']) && $_SESSION['user_type'] !== $user_type) {
                    $_SESSION['user_type'] = $user_type;
                }
            } else {
                // User no longer exists or is inactive - clear session
                $_SESSION = array();
                session_destroy();
                session_start(); // FIXED: Restart session for language
                if (isset($_GET['lang'])) {
                    $_SESSION['lang'] = $_GET['lang'];
                }
            }
            $check->close();
        }
        $db->close();
    } else {
        $db_error = true;
    }
}

// Determine dashboard link based on user type
$dashboard_link = '#';
if ($is_logged_in) {
    switch ($user_type) {
        case 'household':
            $dashboard_link = 'users/dashboard.php';
            break;
        case 'agent':
            $dashboard_link = 'agents/dashboard.php';
            break;
        case 'recycler':
            $dashboard_link = 'recyclers/dashboard.php';
            break;
        case 'station_staff':
            $dashboard_link = 'station_staff/dashboard.php';
            break;
        case 'admin':
            $dashboard_link = 'admin/dashboard.php';
            break;
        default:
            $dashboard_link = 'index.php';
    }
}

// Get current language for display (already set above)
?>
<!DOCTYPE html>
<html lang="<?php echo htmlspecialchars($current_lang); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars(__('app_name')); ?> – <?php echo htmlspecialchars(__('app_slogan')); ?></title>
    <!-- Bootstrap + Font Awesome + Google Fonts + AOS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/aos@next/dist/aos.css" />
    <style>
        * { font-family: 'Poppins', sans-serif; margin: 0; padding: 0; box-sizing: border-box; }
        body { overflow-x: hidden; background: #fafbff; }

        /* ---------- modern navbar ---------- */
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
            letter-spacing: -0.5px;
        }
        .brand i { color: #2b7a4b; background: none; -webkit-text-fill-color: initial; }
        .nav-link-modern {
            color: #1f2a3a;
            font-weight: 500;
            margin: 0 16px;
            position: relative;
            text-decoration: none;
            transition: 0.2s;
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
            display: inline-block;
        }
        .btn-outline-ewms:hover {
            background: #1b8368;
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 8px 18px rgba(27,131,104,0.3);
        }
        .btn-primary-ewms {
            background: linear-gradient(145deg, #1b8368, #2e8b6c);
            border: none;
            color: white;
            padding: 10px 30px;
            border-radius: 40px;
            font-weight: 600;
            transition: 0.2s;
            box-shadow: 0 8px 20px rgba(27,131,104,0.35);
            text-decoration: none;
            display: inline-block;
        }
        .btn-primary-ewms:hover {
            background: linear-gradient(145deg, #126b53, #1b8368);
            transform: translateY(-3px);
            box-shadow: 0 15px 30px rgba(27,131,104,0.45);
            color: white;
        }

        /* Language Switcher */
        .lang-switcher {
            display: inline-flex;
            align-items: center;
            margin-right: 15px;
        }
        .lang-btn {
            background: transparent;
            border: 1px solid #1b8368;
            color: #1b8368;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            transition: 0.2s;
            text-decoration: none;
            margin: 0 3px;
        }
        .lang-btn:hover {
            background: #1b8368;
            color: white;
        }
        .lang-btn.active {
            background: #1b8368;
            color: white;
        }

        /* Database error banner */
        .db-error-banner {
            background: #ff6b6b;
            color: white;
            text-align: center;
            padding: 10px;
            position: fixed;
            top: 80px;
            left: 0;
            right: 0;
            z-index: 1040;
            font-weight: 500;
        }

        /* ---------- hero ---------- */
        .hero-modern {
            min-height: 100vh;
            display: flex;
            align-items: center;
            background: linear-gradient(125deg, #ecfdf3 0%, #d5f0e5 100%);
            position: relative;
            padding: 140px 0 90px;
            overflow: hidden;
        }
        .hero-shape {
            position: absolute;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 140px;
            background: #fafbff;
            clip-path: polygon(0 40%, 100% 0, 100% 100%, 0% 100%);
        }
        .floating-icon {
            animation: float 6s infinite ease-in-out;
            max-height: 480px;
            filter: drop-shadow(0 20px 25px rgba(0,60,30,0.2));
        }
        @keyframes float {
            0% { transform: translateY(0px); }
            50% { transform: translateY(-20px); }
        }
        .hero-title {
            font-size: 3.8rem;
            font-weight: 800;
            line-height: 1.2;
            background: linear-gradient(145deg, #174e3b, #215a42);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .hero-subtitle {
            font-size: 1.2rem;
            color: #2b4b3e;
            margin: 25px 0 25px;
        }

        /* stat cards */
        .stat-card-modern {
            background: white;
            border-radius: 28px;
            padding: 30px 15px;
            text-align: center;
            box-shadow: 0 18px 35px rgba(0,50,30,0.08);
            transition: 0.25s;
            border: 1px solid rgba(80,150,120,0.2);
            height: 100%;
        }
        .stat-card-modern:hover {
            transform: translateY(-10px);
            box-shadow: 0 25px 45px rgba(27,131,104,0.18);
        }
        .stat-icon {
            width: 80px;
            height: 80px;
            background: #e2f0ea;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: #1b8368;
            margin: 0 auto 20px;
        }
        .stat-number { font-size: 2.4rem; font-weight: 700; color: #153e2f; }
        .stat-label { color: #3f5e52; font-weight: 500; }

        /* section titles */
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
            bottom: -12px;
            left: 50%;
            transform: translateX(-50%);
            width: 90px;
            height: 4px;
            background: linear-gradient(90deg, #1b8368, #84c4a8);
            border-radius: 4px;
        }
        .section-subtitle { color: #4a5e56; font-size: 1.1rem; margin-bottom: 40px; }

        /* feature cards */
        .feature-card-modern {
            background: white;
            border-radius: 30px;
            padding: 40px 25px;
            text-align: center;
            box-shadow: 0 15px 30px rgba(0,40,20,0.06);
            transition: 0.25s;
            height: 100%;
            border: 1px solid rgba(80,150,120,0.15);
        }
        .feature-card-modern:hover {
            transform: scale(1.02);
            box-shadow: 0 25px 45px rgba(27,131,104,0.15);
        }
        .feature-icon-lg {
            width: 100px;
            height: 100px;
            background: #deefe9;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.7rem;
            color: #1b8368;
            margin: 0 auto 25px;
        }

        /* station card */
        .station-card-modern {
            background: white;
            border-radius: 26px;
            overflow: hidden;
            box-shadow: 0 12px 35px rgba(0,30,20,0.06);
            transition: 0.25s;
            height: 100%;
            border: 1px solid rgba(100,150,130,0.2);
        }
        .station-card-modern:hover { transform: translateY(-8px); box-shadow: 0 24px 45px rgba(27,131,104,0.2); }
        .station-img {
            height: 200px;
            background: #aacfc1;
            background-size: cover;
            background-position: center;
            position: relative;
        }
        .badge-ewms {
            position: absolute;
            top: 15px;
            right: 15px;
            background: #1b8368;
            color: white;
            padding: 6px 16px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.8rem;
        }
        .station-info i { color: #1b8368; width: 22px; }

        /* testimonial */
        .testimonial-card-modern {
            background: white;
            border-radius: 28px;
            padding: 30px;
            box-shadow: 0 15px 35px rgba(0,30,15,0.05);
            position: relative;
            margin-top: 30px;
            border: 1px solid rgba(0,0,0,0.02);
        }
        .testimonial-quote {
            font-size: 4rem;
            position: absolute;
            top: -10px;
            left: 20px;
            color: #1b8368;
            opacity: 0.15;
            font-family: serif;
        }
        .testimonial-avatar {
            width: 55px;
            height: 55px;
            border-radius: 50%;
            background: #1b8368;
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 1.3rem;
            margin-right: 15px;
        }

        /* cta */
        .cta-modern {
            background: linear-gradient(135deg, #185c47, #217555);
            border-radius: 40px;
            padding: 70px 40px;
            color: white;
            position: relative;
            overflow: hidden;
        }
        .cta-title { font-size: 2.8rem; font-weight: 700; }
        .cta-btn-light {
            background: white;
            color: #185c47;
            border-radius: 40px;
            padding: 14px 45px;
            font-weight: 700;
            font-size: 1.2rem;
            text-decoration: none;
            transition: 0.2s;
            display: inline-block;
            box-shadow: 0 10px 20px rgba(0,0,0,0.15);
        }
        .cta-btn-light:hover { background: #f0fff7; transform: translateY(-4px); color: #0b4635; }

        /* footer */
        .footer-modern {
            background: #0d2c21;
            color: #d6eae2;
            padding: 60px 0 20px;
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
    </style>
</head>
<body>

<!-- Database error message (if any) -->
<?php if ($db_error): ?>
    <div class="db-error-banner">
        <i class="fas fa-exclamation-triangle me-2"></i>
        Database connection error. Please check your database settings.
    </div>
<?php endif; ?>

<!-- fixed navbar -->
<nav class="navbar-modern" id="navbar">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center w-100">
            <a href="index.php" class="brand"><i class="fas fa-recycle me-2"></i><?php echo htmlspecialchars(__('app_name')); ?></a>
            <div class="d-none d-lg-flex align-items-center">
                <a href="index.php" class="nav-link-modern"><?php echo htmlspecialchars(__('nav_home')); ?></a>
                <a href="stations.php" class="nav-link-modern"><?php echo htmlspecialchars(__('nav_stations')); ?></a>
                <a href="how-it-works.php" class="nav-link-modern"><?php echo htmlspecialchars(__('nav_how_it_works')); ?></a>
                <a href="news.php" class="nav-link-modern"><?php echo htmlspecialchars(__('nav_news')); ?></a>
                <a href="faq.php" class="nav-link-modern"><?php echo htmlspecialchars(__('nav_faq')); ?></a>
                <a href="contact.php" class="nav-link-modern"><?php echo htmlspecialchars(__('nav_contact')); ?></a>
            </div>
            <div class="d-flex align-items-center">
                <!-- Language Switcher -->
                <div class="lang-switcher">
                    <a href="?lang=en" class="lang-btn <?php echo $current_lang == 'en' ? 'active' : ''; ?>">EN</a>
                    <a href="?lang=sw" class="lang-btn <?php echo $current_lang == 'sw' ? 'active' : ''; ?>">SW</a>
                </div>
                
                <?php if ($is_logged_in): ?>
                    <a href="<?php echo htmlspecialchars($dashboard_link); ?>" class="btn-outline-ewms me-2"><?php echo htmlspecialchars(__('nav_dashboard')); ?></a>
                    <a href="logout.php" class="btn-primary-ewms"><?php echo htmlspecialchars(__('nav_logout')); ?></a>
                <?php else: ?>
                    <a href="login.php" class="btn-outline-ewms me-2"><?php echo htmlspecialchars(__('nav_login')); ?></a>
                    <a href="register.php" class="btn-primary-ewms"><?php echo htmlspecialchars(__('nav_register')); ?></a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<!-- hero -->
<section class="hero-modern">
    <div class="container position-relative">
        <div class="row align-items-center gy-5">
            <div class="col-lg-6" data-aos="fade-right">
                <h1 class="hero-title"><?php echo htmlspecialchars(__('hero_title')); ?></h1>
                <p class="hero-subtitle"><?php echo htmlspecialchars(__('hero_subtitle')); ?></p>
                <div class="d-flex flex-wrap gap-3 mb-5">
                    <a href="register.php" class="btn-primary-ewms btn-lg px-4 py-3"><?php echo htmlspecialchars(__('hero_get_started')); ?></a>
                    <a href="stations.php" class="btn-outline-ewms btn-lg px-4 py-3"><?php echo htmlspecialchars(__('hero_find_stations')); ?></a>
                </div>
                <div class="d-flex gap-4 flex-wrap">
                    <div><span class="fw-bold display-6 text-dark">12K+</span> <span class="text-secondary d-block"><?php echo htmlspecialchars(__('hero_happy_users')); ?></span></div>
                    <div><span class="fw-bold display-6 text-dark">65+</span> <span class="text-secondary d-block"><?php echo htmlspecialchars(__('hero_stations')); ?></span></div>
                    <div><span class="fw-bold display-6 text-dark">180T+</span> <span class="text-secondary d-block"><?php echo htmlspecialchars(__('hero_recycled')); ?></span></div>
                </div>
            </div>
            <div class="col-lg-6 text-center" data-aos="fade-left">
                <img src="https://cdn-icons-png.flaticon.com/512/3004/3004454.png" alt="ewaste illustration" class="floating-icon img-fluid" style="max-height: 420px;">
            </div>
        </div>
    </div>
    <div class="hero-shape"></div>
</section>

<!-- stats cards (simulated dynamic values) -->
<section class="py-5" style="margin-top: -40px;">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-3" data-aos="fade-up" data-aos-delay="50">
                <div class="stat-card-modern">
                    <div class="stat-icon"><i class="fas fa-recycle"></i></div>
                    <div class="stat-number">18,450 kg</div>
                    <div class="stat-label">E-Waste recycled</div>
                </div>
            </div>
            <div class="col-md-3" data-aos="fade-up" data-aos-delay="100">
                <div class="stat-card-modern">
                    <div class="stat-icon"><i class="fas fa-file-alt"></i></div>
                    <div class="stat-number">3,280</div>
                    <div class="stat-label">Reports filed</div>
                </div>
            </div>
            <div class="col-md-3" data-aos="fade-up" data-aos-delay="150">
                <div class="stat-card-modern">
                    <div class="stat-icon"><i class="fas fa-building"></i></div>
                    <div class="stat-number">65</div>
                    <div class="stat-label">Active stations</div>
                </div>
            </div>
            <div class="col-md-3" data-aos="fade-up" data-aos-delay="200">
                <div class="stat-card-modern">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                    <div class="stat-number">2,850</div>
                    <div class="stat-label">Eco-members</div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- how it works -->
<section class="py-5 bg-white">
    <div class="container">
        <div class="text-center" data-aos="fade-up">
            <h2 class="section-title"><?php echo htmlspecialchars(__('how_it_works_title')); ?></h2>
            <p class="section-subtitle"><?php echo htmlspecialchars(__('how_it_works_subtitle')); ?></p>
        </div>
        <div class="row g-4 mt-3">
            <div class="col-md-4" data-aos="zoom-in" data-aos-delay="100">
                <div class="feature-card-modern">
                    <div class="feature-icon-lg"><i class="fas fa-clipboard-check"></i></div>
                    <h3 class="fw-bold mb-3"><?php echo htmlspecialchars(__('step1_title')); ?></h3>
                    <p class="text-secondary"><?php echo htmlspecialchars(__('step1_desc')); ?></p>
                </div>
            </div>
            <div class="col-md-4" data-aos="zoom-in" data-aos-delay="200">
                <div class="feature-card-modern">
                    <div class="feature-icon-lg"><i class="fas fa-truck"></i></div>
                    <h3 class="fw-bold mb-3"><?php echo htmlspecialchars(__('step2_title')); ?></h3>
                    <p class="text-secondary"><?php echo htmlspecialchars(__('step2_desc')); ?></p>
                </div>
            </div>
            <div class="col-md-4" data-aos="zoom-in" data-aos-delay="300">
                <div class="feature-card-modern">
                    <div class="feature-icon-lg"><i class="fas fa-gift"></i></div>
                    <h3 class="fw-bold mb-3"><?php echo htmlspecialchars(__('step3_title')); ?></h3>
                    <p class="text-secondary"><?php echo htmlspecialchars(__('step3_desc')); ?></p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- featured stations (mock) -->
<section class="py-5 bg-light">
    <div class="container">
        <div class="text-center" data-aos="fade-up">
            <h2 class="section-title"><?php echo htmlspecialchars(__('stations_title')); ?></h2>
            <p class="section-subtitle"><?php echo htmlspecialchars(__('stations_subtitle')); ?></p>
        </div>
        <div class="row g-4">
            <div class="col-md-4" data-aos="flip-up" data-aos-delay="100">
                <div class="station-card-modern">
                    <div class="station-img" style="background-image: url('https://cdn-icons-png.flaticon.com/512/3163/3163478.png'); background-size: contain; background-color: #cbe9de;"></div>
                    <div class="p-4">
                        <span class="badge-ewms"><i class="fas fa-star me-1"></i>4.9</span>
                        <h4 class="fw-bold mb-2">Green Hub Nairobi</h4>
                        <div class="station-info"><i class="fas fa-map-pin me-2"></i>Westlands, Nairobi</div>
                        <div class="station-info"><i class="fas fa-clock me-2"></i>Mon-Sat 8am-6pm</div>
                        <div class="mt-3"><i class="fas fa-recycle text-success me-1"></i> <?php echo htmlspecialchars(__('stations_accepts')); ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4" data-aos="flip-up" data-aos-delay="200">
                <div class="station-card-modern">
                    <div class="station-img" style="background-image: url('https://cdn-icons-png.flaticon.com/512/4081/4081914.png'); background-size: contain; background-color: #d9f0e7;"></div>
                    <div class="p-4">
                        <span class="badge-ewms"><i class="fas fa-star me-1"></i>4.8</span>
                        <h4 class="fw-bold mb-2">Mombasa EcoPoint</h4>
                        <div class="station-info"><i class="fas fa-map-pin me-2"></i>Nyali, Mombasa</div>
                        <div class="station-info"><i class="fas fa-clock me-2"></i>Mon-Fri 9am-5pm</div>
                        <div class="mt-3"><i class="fas fa-battery-full me-1"></i> <?php echo htmlspecialchars(__('stations_batteries')); ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4" data-aos="flip-up" data-aos-delay="300">
                <div class="station-card-modern">
                    <div class="station-img" style="background-image: url('https://cdn-icons-png.flaticon.com/512/1995/1995576.png'); background-size: contain; background-color: #c0e0d4;"></div>
                    <div class="p-4">
                        <span class="badge-ewms"><i class="fas fa-star me-1"></i>5.0</span>
                        <h4 class="fw-bold mb-2">Kisumu Recycle</h4>
                        <div class="station-info"><i class="fas fa-map-pin me-2"></i>Milimani, Kisumu</div>
                        <div class="station-info"><i class="fas fa-clock me-2"></i>Mon-Sat 8am-7pm</div>
                        <div class="mt-3"><i class="fas fa-tree me-1"></i> <?php echo htmlspecialchars(__('stations_rewards')); ?></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="text-center mt-5"><a href="stations.php" class="btn-outline-ewms py-3 px-5"><?php echo htmlspecialchars(__('stations_view_all')); ?></a></div>
    </div>
</section>

<!-- testimonials -->
<section class="py-5 bg-white">
    <div class="container">
        <div class="text-center" data-aos="fade-up">
            <h2 class="section-title"><?php echo htmlspecialchars(__('testimonials_title')); ?></h2>
            <p class="section-subtitle"><?php echo htmlspecialchars(__('testimonials_subtitle')); ?></p>
        </div>
        <div class="row">
            <div class="col-md-4" data-aos="fade-right">
                <div class="testimonial-card-modern">
                    <div class="testimonial-quote">“</div>
                    <div class="d-flex align-items-center mb-3">
                        <div class="testimonial-avatar">MN</div>
                        <div><h6 class="mb-0">Mora Ngigi</h6><small class="text-secondary">Nairobi</small></div>
                    </div>
                    <p class="fst-italic">“EWMS picked up my old laptops and gave me points for planting trees. brilliant!”</p>
                    <i class="fas fa-star text-warning me-1"></i><i class="fas fa-star text-warning"></i><i class="fas fa-star text-warning"></i><i class="fas fa-star text-warning"></i><i class="fas fa-star text-warning"></i>
                </div>
            </div>
            <div class="col-md-4" data-aos="fade-up">
                <div class="testimonial-card-modern">
                    <div class="testimonial-quote">“</div>
                    <div class="d-flex align-items-center mb-3">
                        <div class="testimonial-avatar">JO</div>
                        <div><h6 class="mb-0">James Omondi</h6><small class="text-secondary">Kisumu</small></div>
                    </div>
                    <p class="fst-italic">“I found a certified station near me in seconds. Responsible recycling feels great.”</p>
                    <i class="fas fa-star text-warning"></i><i class="fas fa-star text-warning"></i><i class="fas fa-star text-warning"></i><i class="fas fa-star text-warning"></i><i class="fas fa-star-half-alt text-warning"></i>
                </div>
            </div>
            <div class="col-md-4" data-aos="fade-left">
                <div class="testimonial-card-modern">
                    <div class="testimonial-quote">“</div>
                    <div class="d-flex align-items-center mb-3">
                        <div class="testimonial-avatar">AW</div>
                        <div><h6 class="mb-0">Aisha Wanjiku</h6><small class="text-secondary">Mombasa</small></div>
                    </div>
                    <p class="fst-italic">“The rewards program is awesome – I exchanged points for solar lights!”</p>
                    <i class="fas fa-star text-warning"></i><i class="fas fa-star text-warning"></i><i class="fas fa-star text-warning"></i><i class="fas fa-star text-warning"></i><i class="fas fa-star text-warning"></i>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- call to action -->
<section class="py-5">
    <div class="container">
        <div class="cta-modern" data-aos="zoom-in">
            <div class="row justify-content-center text-center">
                <div class="col-lg-8">
                    <h2 class="cta-title mb-4"><?php echo htmlspecialchars(__('cta_title')); ?></h2>
                    <p class="lead mb-5"><?php echo htmlspecialchars(__('cta_subtitle')); ?></p>
                    <a href="register.php" class="cta-btn-light"><?php echo htmlspecialchars(__('cta_button')); ?></a>
                    <p class="mt-4 text-white-50"><i class="fas fa-shield-alt me-1"></i> <?php echo htmlspecialchars(__('cta_nospam')); ?></p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- footer -->
<footer class="footer-modern">
    <div class="container">
        <div class="row gy-5">
            <div class="col-md-4">
                <h4 class="footer-title text-white"><?php echo htmlspecialchars(__('app_name')); ?></h4>
                <p class="text-white-50 w-75"><?php echo htmlspecialchars(__('footer_description')); ?></p>
                <div class="mt-4">
                    <a href="#" class="social-icon"><i class="fab fa-facebook-f"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-twitter"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-instagram"></i></a>
                    <a href="#" class="social-icon"><i class="fab fa-linkedin-in"></i></a>
                </div>
            </div>
            <div class="col-md-2">
                <h5 class="footer-title text-white"><?php echo htmlspecialchars(__('footer_quick')); ?></h5>
                <ul class="list-unstyled">
                    <li><a href="stations.php" class="footer-link"><?php echo htmlspecialchars(__('nav_stations')); ?></a></li>
                    <li><a href="how-it-works.php" class="footer-link"><?php echo htmlspecialchars(__('nav_how_it_works')); ?></a></li>
                    <li><a href="faq.php" class="footer-link"><?php echo htmlspecialchars(__('nav_faq')); ?></a></li>
                    <li><a href="news.php" class="footer-link"><?php echo htmlspecialchars(__('nav_news')); ?></a></li>
                </ul>
            </div>
            <div class="col-md-3">
                <h5 class="footer-title text-white"><?php echo htmlspecialchars(__('footer_contact')); ?></h5>
                <ul class="list-unstyled">
                    <li><i class="fas fa-map-marker-alt me-2"></i> Nairobi, Kenya</li>
                    <li><i class="fas fa-phone me-2"></i> +254 700 123 456</li>
                    <li><i class="fas fa-envelope me-2"></i> hello@ewms.ke</li>
                </ul>
            </div>
            <div class="col-md-3">
                <h5 class="footer-title text-white"><?php echo htmlspecialchars(__('footer_subscribe')); ?></h5>
                <p class="text-white-50 small"><?php echo htmlspecialchars(__('footer_subscribe_text')); ?></p>
                <form id="subscribeForm">
                    <div class="input-group">
                        <input type="email" class="form-control bg-dark text-white border-0" placeholder="Email" required>
                        <button class="btn btn-success" type="submit"><i class="fas fa-paper-plane"></i> <?php echo htmlspecialchars(__('footer_subscribe_button')); ?></button>
                    </div>
                </form>
            </div>
        </div>
        <hr class="text-white-50 mt-5">
        <div class="text-center text-white-50 small"><?php echo htmlspecialchars(__('footer_copyright')); ?></div>
    </div>
</footer>

<!-- scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/aos@next/dist/aos.js"></script>
<script>
    // Initialize AOS
    AOS.init({ duration: 900, once: true, offset: 60 });
    
    // Navbar scroll effect
    window.addEventListener('scroll', ()=>{
        const nav = document.getElementById('navbar');
        if (window.scrollY > 40) {
            nav.classList.add('scrolled');
        } else {
            nav.classList.remove('scrolled');
        }
    });
    
    // Newsletter subscription
    document.getElementById('subscribeForm')?.addEventListener('submit', (e) => {
        e.preventDefault();
        const email = e.target.querySelector('input[type="email"]').value;
        if (email) {
            alert('📧 Thank you for subscribing! You\'ll receive green updates at: ' + email);
            e.target.reset();
        }
    });
    
    // Handle any potential AJAX errors
    window.addEventListener('error', function(e) {
        console.log('Page loaded with some resources missing - this is normal for development');
    });
</script>

<!-- note: modern homepage for Electronic Waste Management System (EWMS) -->
</body>
</html>