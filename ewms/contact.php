<?php
require_once 'includes/functions.php';

$db = getDB();
$success = '';
$error = '';

// Handle contact form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_message'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = 'Invalid security token. Please try again.';
    } else {
        $name = sanitize($_POST['name']);
        $email = sanitize($_POST['email']);
        $phone = sanitize($_POST['phone']);
        $subject = sanitize($_POST['subject']);
        $message = sanitize($_POST['message']);
        
        if (empty($name) || empty($email) || empty($subject) || empty($message)) {
            $error = 'Please fill in all required fields.';
        } elseif (!validateEmail($email)) {
            $error = 'Please enter a valid email address.';
        } else {
            // Insert into contact_messages table
            $stmt = $db->prepare("
                INSERT INTO contact_messages (name, email, phone, subject, message, status)
                VALUES (?, ?, ?, ?, ?, 'new')
            ");
            $stmt->bind_param("sssss", $name, $email, $phone, $subject, $message);
            
            if ($stmt->execute()) {
                $success = 'Thank you for contacting us! We\'ll get back to you soon.';
                // Clear form data on success
                $_POST = array();
            } else {
                $error = 'Failed to send message. Please try again.';
            }
            $stmt->close();
        }
    }
}

$csrf_token = generateCSRFToken();

// Get contact statistics
$stats = [];
$stats['total_messages'] = $db->query("SELECT COUNT(*) as count FROM contact_messages")->fetch_assoc()['count'];
$stats['messages_today'] = $db->query("SELECT COUNT(*) as count FROM contact_messages WHERE DATE(created_at) = CURDATE()")->fetch_assoc()['count'];
$stats['avg_response'] = '24h'; // Static for now
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us - EWMS</title>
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
            padding: 10px 30px;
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
        
        /* Contact Cards */
        .contact-card {
            background: white;
            border-radius: 20px;
            padding: 30px;
            text-align: center;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            transition: 0.3s;
            height: 100%;
            border: 1px solid rgba(27,131,104,0.1);
        }
        .contact-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 40px rgba(27,131,104,0.15);
        }
        .contact-icon {
            width: 70px;
            height: 70px;
            background: #e8f5e9;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: #1b8368;
            margin: 0 auto 20px;
        }
        
        /* Form Card */
        .form-card {
            background: white;
            border-radius: 30px;
            padding: 40px;
            box-shadow: 0 15px 40px rgba(0,0,0,0.08);
        }
        
        /* Map */
        #map {
            height: 400px;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
        }
        
        /* Social Links */
        .social-link-large {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 50px;
            height: 50px;
            background: #e8f5e9;
            color: #1b8368;
            border-radius: 50%;
            font-size: 1.3rem;
            margin: 0 5px;
            transition: 0.3s;
            text-decoration: none;
        }
        .social-link-large:hover {
            background: #1b8368;
            color: white;
            transform: translateY(-3px);
        }
        
        /* Office Hours */
        .hours-item {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #e9ecef;
        }
        .hours-item:last-child {
            border-bottom: none;
        }
        
        /* FAQ Preview */
        .faq-preview-item {
            padding: 15px;
            border-radius: 10px;
            transition: 0.2s;
            cursor: pointer;
            text-decoration: none;
            display: block;
            color: inherit;
        }
        .faq-preview-item:hover {
            background: #f8f9fa;
            transform: translateX(5px);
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
        <div class="row align-items-center">
            <div class="col-lg-8" data-aos="fade-right">
                <h1 class="display-4 fw-bold mb-3">Get in Touch</h1>
                <p class="lead mb-4">Have questions? We'd love to hear from you. Send us a message and we'll respond as soon as possible.</p>
                <div class="d-flex gap-3">
                    <div class="text-center">
                        <h4 class="fw-bold mb-0"><?php echo $stats['total_messages']; ?>+</h4>
                        <small class="text-white-50">Messages</small>
                    </div>
                    <div class="text-center">
                        <h4 class="fw-bold mb-0"><?php echo $stats['messages_today']; ?></h4>
                        <small class="text-white-50">Today</small>
                    </div>
                    <div class="text-center">
                        <h4 class="fw-bold mb-0"><?php echo $stats['avg_response']; ?></h4>
                        <small class="text-white-50">Avg Response</small>
                    </div>
                </div>
            </div>
            <div class="col-lg-4 text-center" data-aos="fade-left">
                <img src="https://cdn-icons-png.flaticon.com/512/3132/3132693.png" alt="Contact" style="max-height: 200px;" class="img-fluid">
            </div>
        </div>
    </div>
</section>

<!-- Contact Cards -->
<section class="py-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-4" data-aos="fade-up" data-aos-delay="100">
                <div class="contact-card">
                    <div class="contact-icon">
                        <i class="fas fa-map-marker-alt"></i>
                    </div>
                    <h5 class="fw-bold mb-2">Visit Us</h5>
                    <p class="text-muted mb-0">Maseno University</p>
                    <p class="text-muted">Kisumu, Kenya</p>
                    <a href="https://maps.google.com/?q=Maseno+University" target="_blank" class="btn-outline-ewms btn-sm mt-3">
                        <i class="fas fa-directions me-2"></i>Get Directions
                    </a>
                </div>
            </div>
            <div class="col-md-4" data-aos="fade-up" data-aos-delay="200">
                <div class="contact-card">
                    <div class="contact-icon">
                        <i class="fas fa-phone-alt"></i>
                    </div>
                    <h5 class="fw-bold mb-2">Call Us</h5>
                    <p class="text-muted mb-1">+254 700 123 456</p>
                    <p class="text-muted">+254 712 345 678</p>
                    <a href="tel:+254700123456" class="btn-outline-ewms btn-sm mt-3">
                        <i class="fas fa-phone me-2"></i>Call Now
                    </a>
                </div>
            </div>
            <div class="col-md-4" data-aos="fade-up" data-aos-delay="300">
                <div class="contact-card">
                    <div class="contact-icon">
                        <i class="fas fa-envelope"></i>
                    </div>
                    <h5 class="fw-bold mb-2">Email Us</h5>
                    <p class="text-muted mb-1">info@ewms.ke</p>
                    <p class="text-muted">support@ewms.ke</p>
                    <a href="mailto:info@ewms.ke" class="btn-outline-ewms btn-sm mt-3">
                        <i class="fas fa-envelope me-2"></i>Send Email
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Main Contact Section -->
<section class="py-5 bg-light">
    <div class="container">
        <div class="row g-5">
            <!-- Contact Form -->
            <div class="col-lg-7">
                <div class="form-card" data-aos="fade-right">
                    <h3 class="fw-bold mb-4">Send us a Message</h3>
                    
                    <?php if ($success): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i><?php echo $success; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($error): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>
                    
                    <form method="POST" action="">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                        
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="name" class="form-label fw-semibold">Your Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control form-control-lg" id="name" name="name" 
                                       value="<?php echo htmlspecialchars($_POST['name'] ?? ''); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="email" class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                                <input type="email" class="form-control form-control-lg" id="email" name="email" 
                                       value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="phone" class="form-label fw-semibold">Phone Number</label>
                                <input type="tel" class="form-control form-control-lg" id="phone" name="phone" 
                                       value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                                       placeholder="e.g., 0712345678">
                            </div>
                            <div class="col-md-6">
                                <label for="subject" class="form-label fw-semibold">Subject <span class="text-danger">*</span></label>
                                <select class="form-select form-select-lg" id="subject" name="subject" required>
                                    <option value="">Select a subject</option>
                                    <option value="General Inquiry" <?php echo (isset($_POST['subject']) && $_POST['subject'] == 'General Inquiry') ? 'selected' : ''; ?>>General Inquiry</option>
                                    <option value="Technical Support" <?php echo (isset($_POST['subject']) && $_POST['subject'] == 'Technical Support') ? 'selected' : ''; ?>>Technical Support</option>
                                    <option value="Partnership" <?php echo (isset($_POST['subject']) && $_POST['subject'] == 'Partnership') ? 'selected' : ''; ?>>Partnership</option>
                                    <option value="Feedback" <?php echo (isset($_POST['subject']) && $_POST['subject'] == 'Feedback') ? 'selected' : ''; ?>>Feedback</option>
                                    <option value="Report Issue" <?php echo (isset($_POST['subject']) && $_POST['subject'] == 'Report Issue') ? 'selected' : ''; ?>>Report an Issue</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label for="message" class="form-label fw-semibold">Message <span class="text-danger">*</span></label>
                                <textarea class="form-control form-control-lg" id="message" name="message" rows="5" 
                                          placeholder="Write your message here..." required><?php echo htmlspecialchars($_POST['message'] ?? ''); ?></textarea>
                            </div>
                            <div class="col-12 mt-4">
                                <button type="submit" name="send_message" class="btn-primary-ewms btn-lg w-100 py-3">
                                    <i class="fas fa-paper-plane me-2"></i>Send Message
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
            
            <!-- Sidebar Information -->
            <div class="col-lg-5">
                <!-- Map -->
                <div class="mb-4" data-aos="fade-left">
                    <div id="map"></div>
                </div>
                
                <!-- Office Hours -->
                <div class="form-card mb-4" data-aos="fade-left" data-aos-delay="100">
                    <h5 class="fw-bold mb-3"><i class="fas fa-clock text-success me-2"></i>Office Hours</h5>
                    <div class="hours-item">
                        <span>Monday - Friday</span>
                        <span class="fw-semibold">8:00 AM - 6:00 PM</span>
                    </div>
                    <div class="hours-item">
                        <span>Saturday</span>
                        <span class="fw-semibold">9:00 AM - 4:00 PM</span>
                    </div>
                    <div class="hours-item">
                        <span>Sunday</span>
                        <span class="fw-semibold text-danger">Closed</span>
                    </div>
                    <div class="hours-item">
                        <span>Public Holidays</span>
                        <span class="fw-semibold text-danger">Closed</span>
                    </div>
                </div>
                
                <!-- Quick FAQ -->
                <div class="form-card" data-aos="fade-left" data-aos-delay="200">
                    <h5 class="fw-bold mb-3"><i class="fas fa-question-circle text-success me-2"></i>Quick Answers</h5>
                    <a href="faq.php#how-to-recycle" class="faq-preview-item">
                        <i class="fas fa-chevron-right text-success me-2 small"></i>
                        <span>How do I recycle my e-waste?</span>
                    </a>
                    <a href="faq.php#points-system" class="faq-preview-item">
                        <i class="fas fa-chevron-right text-success me-2 small"></i>
                        <span>How do points work?</span>
                    </a>
                    <a href="faq.php#collection-process" class="faq-preview-item">
                        <i class="fas fa-chevron-right text-success me-2 small"></i>
                        <span>How does collection work?</span>
                    </a>
                    <a href="faq.php#cost" class="faq-preview-item">
                        <i class="fas fa-chevron-right text-success me-2 small"></i>
                        <span>Is there any cost?</span>
                    </a>
                    <div class="text-center mt-3">
                        <a href="faq.php" class="btn-outline-ewms btn-sm">View All FAQs →</a>
                    </div>
                </div>
                
                <!-- Social Media -->
                <div class="text-center mt-4" data-aos="fade-left" data-aos-delay="300">
                    <h6 class="fw-bold mb-3">Connect With Us</h6>
                    <div>
                        <a href="#" class="social-link-large"><i class="fab fa-facebook-f"></i></a>
                        <a href="#" class="social-link-large"><i class="fab fa-twitter"></i></a>
                        <a href="#" class="social-link-large"><i class="fab fa-instagram"></i></a>
                        <a href="#" class="social-link-large"><i class="fab fa-linkedin-in"></i></a>
                        <a href="#" class="social-link-large"><i class="fab fa-youtube"></i></a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- FAQ CTA -->
<section class="py-5">
    <div class="container">
        <div class="row align-items-center bg-white rounded-4 p-5 shadow-sm" data-aos="fade-up">
            <div class="col-lg-8">
                <h3 class="fw-bold mb-2">Before you go...</h3>
                <p class="lead text-muted mb-0">Check our FAQ section for instant answers to common questions.</p>
            </div>
            <div class="col-lg-4 text-lg-end mt-3 mt-lg-0">
                <a href="faq.php" class="btn-primary-ewms btn-lg px-5">Visit FAQ →</a>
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
    var map = L.map('map').setView([-0.6815, 34.4245], 15); // Maseno University coordinates
    
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '© OpenStreetMap contributors'
    }).addTo(map);
    
    L.marker([-0.6815, 34.4245])
        .bindPopup('<b>EWMS Headquarters</b><br>Maseno University, Kisumu')
        .addTo(map);
    
    // Form validation
    document.querySelector('form')?.addEventListener('submit', function(e) {
        const phone = document.getElementById('phone').value;
        if (phone && !phone.match(/^[0-9+\-\s]+$/)) {
            e.preventDefault();
            alert('Please enter a valid phone number');
        }
    });
    
    // Newsletter form
    document.querySelectorAll('footer form').forEach(form => {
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