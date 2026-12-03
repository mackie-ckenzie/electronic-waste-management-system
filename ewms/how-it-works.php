<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>How It Works - EWMS</title>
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
        
        /* Step Cards */
        .step-card {
            background: white;
            border-radius: 30px;
            padding: 40px 30px;
            text-align: center;
            box-shadow: 0 15px 35px rgba(0,0,0,0.05);
            transition: 0.3s;
            height: 100%;
            position: relative;
            border: 1px solid rgba(27,131,104,0.1);
        }
        .step-card:hover {
            transform: translateY(-10px);
            box-shadow: 0 25px 45px rgba(27,131,104,0.15);
        }
        .step-number {
            width: 60px;
            height: 60px;
            background: linear-gradient(145deg, #1b8368, #2e8b6c);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            font-weight: 700;
            margin: 0 auto 25px;
        }
        .step-icon {
            width: 120px;
            height: 120px;
            background: #e8f5e9;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3.5rem;
            color: #1b8368;
            margin: 0 auto 25px;
        }
        
        /* Info Cards */
        .info-card {
            background: white;
            border-radius: 20px;
            padding: 30px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.05);
            height: 100%;
        }
        
        /* Timeline */
        .timeline {
            position: relative;
            padding: 20px 0;
        }
        .timeline::before {
            content: '';
            position: absolute;
            top: 0;
            bottom: 0;
            left: 50%;
            width: 3px;
            background: linear-gradient(180deg, #1b8368, #84c4a8);
            transform: translateX(-50%);
        }
        .timeline-item {
            position: relative;
            margin-bottom: 50px;
        }
        .timeline-badge {
            position: absolute;
            left: 50%;
            transform: translateX(-50%);
            width: 50px;
            height: 50px;
            background: #1b8368;
            border: 4px solid white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 700;
            z-index: 2;
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        .timeline-content {
            width: 45%;
            padding: 20px;
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.05);
        }
        .timeline-item:nth-child(odd) .timeline-content {
            margin-left: auto;
        }
        
        /* FAQ Accordion */
        .faq-item {
            background: white;
            border-radius: 15px;
            margin-bottom: 15px;
            overflow: hidden;
            border: 1px solid rgba(0,0,0,0.05);
        }
        .faq-question {
            padding: 20px;
            cursor: pointer;
            font-weight: 600;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: 0.3s;
        }
        .faq-question:hover {
            background: #f8f9fa;
        }
        .faq-answer {
            padding: 0 20px;
            max-height: 0;
            overflow: hidden;
            transition: 0.3s;
        }
        .faq-item.active .faq-answer {
            padding: 0 20px 20px;
            max-height: 500px;
        }
        
        /* CTA Section */
        .cta-modern {
            background: linear-gradient(135deg, #185c47, #217555);
            border-radius: 30px;
            padding: 60px 40px;
            color: white;
            text-align: center;
        }
        .cta-btn-light {
            background: white;
            color: #185c47;
            border-radius: 40px;
            padding: 14px 45px;
            font-weight: 700;
            text-decoration: none;
            display: inline-block;
            transition: 0.3s;
        }
        .cta-btn-light:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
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
        <h1 class="display-4 fw-bold mb-3" data-aos="fade-up">How It Works</h1>
        <p class="lead mx-auto" style="max-width: 700px;" data-aos="fade-up" data-aos-delay="100">
            Your journey to responsible e-waste management in three simple steps
        </p>
    </div>
</section>

<!-- Main Steps -->
<section class="py-5">
    <div class="container">
        <div class="row g-4">
            <!-- Step 1 -->
            <div class="col-md-4" data-aos="fade-right">
                <div class="step-card">
                    <div class="step-number">1</div>
                    <div class="step-icon">
                        <i class="fas fa-clipboard-list"></i>
                    </div>
                    <h3 class="fw-bold mb-3">Report Your E-Waste</h3>
                    <p class="text-muted mb-4">
                        Tell us what electronics you need to dispose of. Choose from categories like computers, phones, batteries, and more.
                    </p>
                    <ul class="list-unstyled text-start">
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Select item category</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Specify quantity</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Add description</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Choose pickup address</li>
                    </ul>
                </div>
            </div>
            
            <!-- Step 2 -->
            <div class="col-md-4" data-aos="fade-up">
                <div class="step-card">
                    <div class="step-number">2</div>
                    <div class="step-icon">
                        <i class="fas fa-truck"></i>
                    </div>
                    <h3 class="fw-bold mb-3">Schedule Collection</h3>
                    <p class="text-muted mb-4">
                        Our certified agents will contact you to arrange a convenient pickup time. Or drop off at any partner station.
                    </p>
                    <ul class="list-unstyled text-start">
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Choose pickup date</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Select time slot</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Agent assignment</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Real-time tracking</li>
                    </ul>
                </div>
            </div>
            
            <!-- Step 3 -->
            <div class="col-md-4" data-aos="fade-left">
                <div class="step-card">
                    <div class="step-number">3</div>
                    <div class="step-icon">
                        <i class="fas fa-gift"></i>
                    </div>
                    <h3 class="fw-bold mb-3">Earn & Track</h3>
                    <p class="text-muted mb-4">
                        Get rewarded with green points for every kilogram recycled. Track your impact and redeem rewards.
                    </p>
                    <ul class="list-unstyled text-start">
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Earn points per kg</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Track recycling history</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Redeem for rewards</li>
                        <li class="mb-2"><i class="fas fa-check-circle text-success me-2"></i> Get certificates</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Detailed Process Timeline -->
<section class="py-5 bg-light">
    <div class="container">
        <div class="text-center mb-5" data-aos="fade-up">
            <h2 class="section-title">What Happens Next?</h2>
            <p class="section-subtitle">Behind the scenes of your e-waste journey</p>
        </div>
        
        <div class="timeline">
            <!-- Timeline Item 1 -->
            <div class="timeline-item" data-aos="fade-right">
                <div class="timeline-badge">1</div>
                <div class="timeline-content">
                    <h5 class="fw-bold">Report Submitted</h5>
                    <p class="text-muted">Your request is logged in our system and assigned a unique tracking ID.</p>
                    <small class="text-success">Status: Pending</small>
                </div>
            </div>
            
            <!-- Timeline Item 2 -->
            <div class="timeline-item" data-aos="fade-left">
                <div class="timeline-badge">2</div>
                <div class="timeline-content">
                    <h5 class="fw-bold">Agent Assignment</h5>
                    <p class="text-muted">A certified collection agent near you is assigned to your request.</p>
                    <small class="text-success">Status: Assigned</small>
                </div>
            </div>
            
            <!-- Timeline Item 3 -->
            <div class="timeline-item" data-aos="fade-right">
                <div class="timeline-badge">3</div>
                <div class="timeline-content">
                    <h5 class="fw-bold">Collection Scheduled</h5>
                    <p class="text-muted">You'll receive a call to confirm pickup date and time.</p>
                    <small class="text-success">Status: Scheduled</small>
                </div>
            </div>
            
            <!-- Timeline Item 4 -->
            <div class="timeline-item" data-aos="fade-left">
                <div class="timeline-badge">4</div>
                <div class="timeline-content">
                    <h5 class="fw-bold">Collection Completed</h5>
                    <p class="text-muted">Agent picks up your e-waste and updates the system.</p>
                    <small class="text-success">Status: Collected</small>
                </div>
            </div>
            
            <!-- Timeline Item 5 -->
            <div class="timeline-item" data-aos="fade-right">
                <div class="timeline-badge">5</div>
                <div class="timeline-content">
                    <h5 class="fw-bold">Processing</h5>
                    <p class="text-muted">Your e-waste is taken to a certified recycling station.</p>
                    <small class="text-success">Status: Processing</small>
                </div>
            </div>
            
            <!-- Timeline Item 6 -->
            <div class="timeline-item" data-aos="fade-left">
                <div class="timeline-badge">6</div>
                <div class="timeline-content">
                    <h5 class="fw-bold">Recycling Complete</h5>
                    <p class="text-muted">Materials are recycled responsibly. You earn points!</p>
                    <small class="text-success">Status: Completed</small>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Points & Rewards System -->
<section class="py-5">
    <div class="container">
        <div class="row align-items-center">
            <div class="col-lg-6" data-aos="fade-right">
                <h2 class="fw-bold mb-4">Earn Points, Save the Planet</h2>
                <p class="lead mb-4">Every kilogram of e-waste you recycle earns you points that can be redeemed for amazing rewards.</p>
                
                <div class="row g-4">
                    <div class="col-6">
                        <div class="info-card text-center">
                            <h3 class="fw-bold text-success">50 pts</h3>
                            <p class="text-muted">Per successful referral</p>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="info-card text-center">
                            <h3 class="fw-bold text-success">10 pts</h3>
                            <p class="text-muted">Per kg recycled</p>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="info-card text-center">
                            <h3 class="fw-bold text-success">20 pts</h3>
                            <p class="text-muted">For rating agents</p>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="info-card text-center">
                            <h3 class="fw-bold text-success">5 pts</h3>
                            <p class="text-muted">Welcome bonus</p>
                        </div>
                    </div>
                </div>
                
                <div class="mt-4">
                    <a href="register.php" class="btn-primary-ewms btn-lg py-3 px-5">Start Earning →</a>
                </div>
            </div>
            <div class="col-lg-6 text-center" data-aos="fade-left">
                <img src="https://cdn-icons-png.flaticon.com/512/3132/3132693.png" alt="Rewards" class="img-fluid" style="max-height: 400px;">
            </div>
        </div>
    </div>
</section>

<!-- FAQ Section -->
<section class="py-5 bg-light">
    <div class="container">
        <div class="text-center mb-5" data-aos="fade-up">
            <h2 class="section-title">Frequently Asked Questions</h2>
            <p class="section-subtitle">Everything you need to know about e-waste recycling</p>
        </div>
        
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="faq-item" data-aos="fade-up">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span>What items can I recycle?</span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="faq-answer">
                        <p class="text-muted">We accept all electronic items including: computers & laptops, mobile phones, tablets, printers, scanners, monitors, televisions, batteries, cables, keyboards, mice, servers, networking equipment, and small household electronics.</p>
                    </div>
                </div>
                
                <div class="faq-item" data-aos="fade-up">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span>Is there a minimum quantity for collection?</span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="faq-answer">
                        <p class="text-muted">No minimum quantity! We accept any amount, from a single phone to bulk corporate e-waste.</p>
                    </div>
                </div>
                
                <div class="faq-item" data-aos="fade-up">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span>How are points calculated?</span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="faq-answer">
                        <p class="text-muted">Points are calculated based on weight and type of e-waste. Hazardous items may earn bonus points. You can track your points in your dashboard.</p>
                    </div>
                </div>
                
                <div class="faq-item" data-aos="fade-up">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span>What happens to my e-waste?</span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="faq-answer">
                        <p class="text-muted">Your e-waste is taken to certified recycling stations where materials are separated, processed, and recycled responsibly. Hazardous materials are handled according to environmental regulations.</p>
                    </div>
                </div>
                
                <div class="faq-item" data-aos="fade-up">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span>How do I track my collection?</span>
                        <i class="fas fa-chevron-down"></i>
                    </div>
                    <div class="faq-answer">
                        <p class="text-muted">Login to your dashboard to see real-time status of your reports. You'll also receive SMS/email notifications at each stage.</p>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="text-center mt-5">
            <a href="faq.php" class="btn-outline-ewms btn-lg py-3 px-5">View All FAQs</a>
        </div>
    </div>
</section>

<!-- Call to Action -->
<section class="py-5">
    <div class="container">
        <div class="cta-modern" data-aos="zoom-in">
            <h2 class="fw-bold mb-4">Ready to Make a Difference?</h2>
            <p class="lead mb-5">Join thousands of Kenyans turning e-waste into opportunity</p>
            <a href="register.php" class="cta-btn-light">Get Started Today →</a>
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
    
    // FAQ Toggle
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
    
    // Newsletter form
    document.querySelector('footer form')?.addEventListener('submit', (e)=>{
        e.preventDefault();
        alert('📧 Thank you for subscribing! You’ll receive green updates.');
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
</style>
</body>
</html>