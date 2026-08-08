<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Footer</title>

<style>
/* ================= ROOT VARIABLES ================= */
:root {
    --primary-gold:#D4AF37;
    --secondary-gold:#B8860B;
    --accent-red:#B22222;
    --deep-burgundy:#7A1C1C;
    --charcoal-black:#1A1A1A;
    --light-ivory:#FFFEF9;
    --footer-text:#cccccc;
    --transition:all .3s ease;
}

/* ================= FOOTER BASE ================= */
.footer-section{
            background: linear-gradient(135deg, #2c1810 0%, #1a1a1a 100%);
    color:var(--footer-text);
    padding-top:80px;
    margin-top:100px;
    position:relative;
    overflow:hidden;
    border-top:3px solid var(--primary-gold);
}

/* Pattern Backgrounds */
.footer-pattern {
    position: absolute;
    opacity: 0.03;
    pointer-events: none;
    filter: brightness(0) invert(0.5);
}

.footer-pattern-1 {
    top: 20%;
    left: 5%;
    width: 200px;
    animation: float 15s ease-in-out infinite;
}

.footer-pattern-2 {
    bottom: 10%;
    right: 5%;
    width: 150px;
    animation: float 20s ease-in-out infinite reverse;
}

@keyframes float {
    0%, 100% { transform: translateY(0) rotate(0deg); }
    33% { transform: translateY(-20px) rotate(2deg); }
    66% { transform: translateY(10px) rotate(-2deg); }
}

/* ================= TYPOGRAPHY ================= */
.footer-brand{
    font-size:2.4rem;
    font-weight:800;
    background:linear-gradient(135deg,var(--primary-gold),var(--secondary-gold));
    -webkit-background-clip:text;
    -webkit-text-fill-color:transparent;
    margin-bottom: 15px;
    display: block;
    font-family: 'Playfair Display', serif;
}

.footer-brand::after {
    content: '';
    display: block;
    width: 60px;
    height: 3px;
    background: var(--primary-gold);
    margin-top: 10px;
    border-radius: 2px;
}

.footer-tagline{
    color:#aaa;
    margin:20px 0 30px 0;
    line-height:1.7;
    max-width: 400px;
    font-weight: 300;
}

.footer-section-title {
    color: var(--primary-gold);
    font-size: 1.4rem;
    font-weight: 700;
    margin-bottom: 25px;
    position: relative;
    padding-bottom: 12px;
    font-family: 'Playfair Display', serif;
}

.footer-section-title::after {
    content: '';
    position: absolute;
    bottom: 0;
    left: 0;
    width: 50px;
    height: 3px;
    background: linear-gradient(90deg, var(--primary-gold), var(--accent-red));
    border-radius: 2px;
}

/* ================= LINKS ================= */
.footer-links{list-style:none;padding:0; margin:0;}
.footer-links li{margin-bottom:15px; position: relative;}
.footer-links a{
    color:#bbb;
    text-decoration:none;
    transition:var(--transition);
    display: flex;
    align-items: center;
    gap: 12px;
    font-weight: 400;
}
.footer-links a:hover{
    color:var(--primary-gold);
    transform: translateX(5px);
}

.footer-links i {
    color: var(--primary-gold);
    font-size: 0.9rem;
    width: 20px;
    opacity: 0.7;
    transition: var(--transition);
}

.footer-links a:hover i {
    opacity: 1;
    transform: scale(1.2);
}

/* ================= SOCIAL ICONS ================= */
.social-media{
    display:flex;
    gap:12px;
    margin-top:20px;
    flex-wrap: wrap;
}
.social-icon{
    width:50px;
    height:50px;
    border-radius:50%;
    display:flex;
    align-items:center;
    justify-content:center;
    color:#fff;
    transition:var(--transition);
    position: relative;
    overflow: hidden;
    text-decoration: none;
    border: 2px solid transparent;
}

.social-icon::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(255, 255, 255, 0.1);
    transform: scale(0);
    border-radius: 50%;
    transition: transform 0.4s ease;
}

.social-icon:hover::before {
    transform: scale(1);
}

.social-icon:hover{
    transform:translateY(-5px) scale(1.1);
    box-shadow: 0 10px 20px rgba(0,0,0,0.3);
    border-color: #fff;
}

.whatsapp{background:linear-gradient(135deg,#25D366,#128C7E)}
.instagram{background:linear-gradient(135deg,#E4405F,#833AB4,#405DE6)}
.telegram{background:linear-gradient(135deg,#0088cc,#0088cc)}
.facebook{background:linear-gradient(135deg,#1877F2,#0d5cb6)}
.tiktok{background:linear-gradient(135deg,#000000,#69C9D0,#EE1D52)}

/* ================= CONTACT INFO ================= */
.contact-info {
    margin-top: 30px;
}

.contact-item {
    display: flex;
    align-items: flex-start;
    margin-bottom: 25px;
    color: #bbb;
    transition: transform 0.3s ease;
}

.contact-item:hover {
    transform: translateX(5px);
}

.contact-icon {
    color: var(--primary-gold);
    font-size: 1.2rem;
    margin-right: 15px;
    margin-top: 3px;
    min-width: 25px;
    opacity: 0.8;
}

.contact-text {
    line-height: 1.7;
}

.contact-text strong {
    color: var(--light-ivory);
    display: block;
    margin-bottom: 5px;
    font-weight: 600;
}

.contact-text a {
    color: #bbb;
    text-decoration: none;
    transition: var(--transition);
    position: relative;
}

.contact-text a:hover {
    color: var(--primary-gold);
}

.contact-text a::after {
    content: '';
    position: absolute;
    bottom: -2px;
    left: 0;
    width: 0;
    height: 1px;
    background: var(--primary-gold);
    transition: width 0.3s ease;
}

.contact-text a:hover::after {
    width: 100%;
}

/* ================= FAQ ACCORDION ================= */
.faq-accordion {
    margin-top: 15px;
}

.faq-item {
    background: rgba(255, 255, 255, 0.03);
    border-radius: 10px;
    margin-bottom: 10px;
    overflow: hidden;
    border: 1px solid rgba(255, 255, 255, 0.07);
    transition: var(--transition);
}

.faq-item:hover {
    border-color: rgba(212, 175, 55, 0.3);
}

.faq-question {
    padding: 15px 20px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    cursor: pointer;
    color: #ddd;
    font-weight: 500;
    transition: var(--transition);
}

.faq-question:hover {
    color: var(--primary-gold);
}

.faq-question.active {
    color: var(--primary-gold);
    background: rgba(212, 175, 55, 0.05);
}

.faq-icon {
    color: var(--primary-gold);
    transition: transform 0.3s ease;
}

.faq-question.active .faq-icon {
    transform: rotate(45deg);
}

.faq-answer {
    padding: 0 20px;
    max-height: 0;
    overflow: hidden;
    transition: all 0.3s ease;
    color: #aaa;
    line-height: 1.6;
    font-size: 0.95rem;
}

.faq-answer.active {
    padding: 0 20px 20px;
    max-height: 500px;
}

/* ================= NEWSLETTER ================= */
.newsletter-box{
    background:rgba(255,255,255,.04);
    border-radius:18px;
    padding:30px;
    border:1px solid rgba(255,255,255,.1);
    position: relative;
    overflow: hidden;
}

.newsletter-box::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 3px;
    background: linear-gradient(90deg, var(--primary-gold), var(--accent-red));
}

.newsletter-title{
    color:var(--primary-gold);
    font-size:1.3rem;
    margin-bottom:15px;
    font-weight: 600;
    font-family: 'Playfair Display', serif;
}

/* 🔥 FIXED FLEX ISSUE */
.newsletter-input-group{
    display:flex;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom: 15px;
}

.newsletter-input{
    flex:1;
    padding:15px 20px;
    border-radius:50px;
    border:1px solid rgba(255,255,255,.2);
    background:rgba(255,255,255,.06);
    color:#fff;
    font-size: 1rem;
    transition: var(--transition);
    min-width: 200px;
}

.newsletter-input:focus {
    outline: none;
    border-color: var(--primary-gold);
    background: rgba(255, 255, 255, 0.08);
    box-shadow: 0 0 0 3px rgba(212, 175, 55, 0.1);
}

.newsletter-input::placeholder {
    color: rgba(255, 255, 255, 0.5);
}

/* 🔥 FIXED BUTTON VISIBILITY */
#newsletterSubscribe{
    flex-shrink:0;
    min-width:150px;
    padding:15px 30px;
    border:none;
    border-radius:50px;
    font-weight:600;
    cursor:pointer;
    background:linear-gradient(135deg,var(--primary-gold),var(--secondary-gold));
    color:#111;
    transition:var(--transition);
    font-size: 1rem;
    letter-spacing: 0.5px;
    position: relative;
    overflow: hidden;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
}

#newsletterSubscribe::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(135deg, var(--accent-red), var(--deep-burgundy));
    transition: left 0.4s ease;
    z-index: -1;
}

#newsletterSubscribe:hover{
    transform: translateY(-3px);
    box-shadow: 0 10px 20px rgba(212, 175, 55, 0.2);
    color: #fff;
}

#newsletterSubscribe:hover::before {
    left: 0;
}

/* 🔥 REPLACEMENT BUTTON (instead of privacy text) */
.newsletter-secondary{
    margin-top:15px;
    text-align:center;
}
.newsletter-secondary-btn{
    background:transparent;
    border:2px dashed var(--primary-gold);
    color:var(--primary-gold);
    padding:12px 30px;
    border-radius:50px;
    font-weight:600;
    cursor:pointer;
    transition:var(--transition);
    width: 100%;
    font-size: 1rem;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
}

.newsletter-secondary-btn:hover{
    background:var(--primary-gold);
    color:#111;
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(212, 175, 55, 0.2);
}

/* ================= PAYMENT METHODS ================= */
.payment-methods {
    display: flex;
    gap: 10px;
    margin-top: 25px;
    flex-wrap: wrap;
}

.payment-method {
    width: 50px;
    height: 32px;
    background: rgba(255, 255, 255, 0.1);
    border-radius: 8px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: var(--light-ivory);
    font-weight: 600;
    font-size: 0.8rem;
    transition: var(--transition);
    border: 1px solid rgba(255, 255, 255, 0.1);
}

.payment-method:hover {
    background: rgba(212, 175, 55, 0.2);
    transform: translateY(-3px);
    border-color: var(--primary-gold);
}

/* ================= BUSINESS HOURS ================= */
.business-hours {
    margin-top: 25px;
    padding: 20px;
    background: rgba(255, 255, 255, 0.03);
    border-radius: 12px;
    border-left: 4px solid var(--primary-gold);
}

.business-hours h4 {
    color: var(--primary-gold);
    margin-bottom: 10px;
    font-size: 1.1rem;
}

.business-hours p {
    color: #aaa;
    margin: 0;
    line-height: 1.8;
}

.business-hours strong {
    color: #ddd;
}

/* ================= FOOTER BOTTOM ================= */
.footer-bottom{
    margin-top:60px;
    padding:25px 0;
    border-top:1px solid rgba(255,255,255,.1);
    text-align:center;
    color:#aaa;
    position: relative;
}

.footer-bottom::before {
    content: '';
    position: absolute;
    top: 0;
    left: 50%;
    transform: translateX(-50%);
    width: 200px;
    height: 1px;
    background: linear-gradient(90deg, 
        transparent, 
        var(--primary-gold), 
        var(--accent-red), 
        var(--primary-gold), 
        transparent);
}

.heart-icon {
    color: #ff6b6b;
    animation: pulse 1.5s ease-in-out infinite;
    margin: 0 5px;
}

@keyframes pulse {
    0%, 100% { transform: scale(1); }
    50% { transform: scale(1.2); }
}

/* ================= BACK TO TOP ================= */
.back-to-top{
    position:fixed;
    bottom:40px;
    right:40px;
    width:50px;
    height:50px;
    background:var(--primary-gold);
    color:#111;
    border-radius:50%;
    display:flex;
    align-items:center;
    justify-content:center;
    opacity:0;
    transition:var(--transition);
    z-index:999;
    text-decoration: none;
    box-shadow: 0 5px 15px rgba(0,0,0,0.3);
    transform: translateY(20px);
}

.back-to-top.visible{
    opacity:1;
    transform: translateY(0);
}

.back-to-top:hover {
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(212, 175, 55, 0.4);
}

/* ================= RESPONSIVE ================= */
@media(max-width: 992px) {
    .footer-section {
        padding-top: 60px;
        margin-top: 80px;
    }
    
    .footer-brand {
        font-size: 2.2rem;
    }
    
    .newsletter-input-group {
        flex-direction: column;
    }
    
    #newsletterSubscribe {
        width: 100%;
        margin-top: 10px;
    }
    
    .back-to-top {
        bottom: 30px;
        right: 30px;
        width: 45px;
        height: 45px;
    }
}

@media(max-width: 768px) {
    .footer-section {
        padding-top: 50px;
        margin-top: 60px;
    }
    
    .footer-brand {
        font-size: 2rem;
    }
    
    .social-icon {
        width: 45px;
        height: 45px;
    }
    
    .newsletter-box {
        padding: 25px;
    }
    
    .back-to-top {
        bottom: 80px;
        right: 20px;
    }
}

@media(max-width: 576px) {
    .footer-section {
        padding-top: 40px;
    }
    
    .footer-brand {
        font-size: 1.8rem;
    }
    
    .footer-section-title {
        font-size: 1.3rem;
    }
    
    .payment-method {
        width: 45px;
        height: 30px;
        font-size: 0.75rem;
    }
    
    .business-hours {
        padding: 15px;
    }
}
</style>
</head>

<body>

<footer class="footer-section">
    <!-- Background Patterns -->
    <img src="images/ethiopian-pattern-footer-1.png" class="footer-pattern footer-pattern-1" alt="Pattern">
    <img src="images/ethiopian-pattern-footer-2.png" class="footer-pattern footer-pattern-2" alt="Pattern">
    
<div class="container">
<div class="row g-4">

<!-- BRAND COLUMN -->
<div class="col-lg-4 col-md-6">
    <div class="footer-brand">Enku Design</div>
    <p class="footer-tagline">
        Preserving Ethiopian heritage through authentic traditional fashion. 
        We bring you premium quality Habesha wear for your special occasions.
    </p>

    <div class="social-media">
        <a class="social-icon whatsapp" href="https://wa.me/251912345678" target="_blank">
            <i class="fab fa-whatsapp"></i>
        </a>
        <a class="social-icon instagram" href="https://instagram.com/enkudesign" target="_blank">
            <i class="fab fa-instagram"></i>
        </a>
        <a class="social-icon telegram" href="https://t.me/enkudesign" target="_blank">
            <i class="fab fa-telegram"></i>
        </a>
        <a class="social-icon facebook" href="https://facebook.com/enkudesign" target="_blank">
            <i class="fab fa-facebook-f"></i>
        </a>
        <a class="social-icon tiktok" href="https://tiktok.com/@enkudesign" target="_blank">
            <i class="fab fa-tiktok"></i>
        </a>
    </div>

    <div class="contact-info">
        <div class="contact-item">
            <i class="fas fa-phone-alt contact-icon"></i>
            <div class="contact-text">
                <strong>Call Us</strong>
                <a href="tel:+251912345678">+251 912 345 678</a>
            </div>
        </div>
        
        <div class="contact-item">
            <i class="fas fa-envelope contact-icon"></i>
            <div class="contact-text">
                <strong>Email Us</strong>
                <a href="mailto:info@enkudesign.com">info@enkudesign.com</a>
            </div>
        </div>
        
        <div class="contact-item">
            <i class="fas fa-map-marker-alt contact-icon"></i>
            <div class="contact-text">
                <strong>Visit Us</strong>
                Bole, Addis Ababa, Ethiopia
            </div>
        </div>
    </div>
</div>

<!-- QUICK LINKS COLUMN -->
<div class="col-lg-2 col-md-6">
    <h4 class="footer-section-title">Quick Links</h4>
    <ul class="footer-links">
        <li><a href="index.php"><i class="fas fa-home"></i> Home</a></li>
        <li><a href="renting.php"><i class="fas fa-tshirt"></i> Rent Dresses</a></li>
        <li><a href="about.php"><i class="fas fa-info-circle"></i> About Us</a></li>
        <li><a href="contact.php"><i class="fas fa-envelope"></i> Contact</a></li>
        <li><a href="faq.php"><i class="fas fa-question-circle"></i> FAQ</a></li>
        <li><a href="terms.php"><i class="fas fa-file-contract"></i> Terms</a></li>
        <li><a href="privacy.php"><i class="fas fa-shield-alt"></i> Privacy Policy</a></li>
    </ul>
</div>

<!-- FAQ COLUMN -->
<div class="col-lg-3 col-md-6">
    <h4 class="footer-section-title">Popular Questions</h4>
    <div class="faq-accordion">
        <div class="faq-item">
            <div class="faq-question">
                How does rental work?
                <i class="fas fa-plus faq-icon"></i>
            </div>
            <div class="faq-answer">
                Choose dress, select dates, pay online, and we deliver. Return after your event.
            </div>
        </div>
        
        <div class="faq-item">
            <div class="faq-question">
                Minimum rental period?
                <i class="fas fa-plus faq-icon"></i>
            </div>
            <div class="faq-answer">
                Minimum 1 day rental. Extended rentals available for weddings and events.
            </div>
        </div>
        
        <div class="faq-item">
            <div class="faq-question">
                Do you offer delivery?
                <i class="fas fa-plus faq-icon"></i>
            </div>
            <div class="faq-answer">
                Free delivery in Addis Ababa. Outside city delivery with additional charge.
            </div>
        </div>
        
        <div class="faq-item">
            <div class="faq-question">
                What if it doesn't fit?
                <i class="fas fa-plus faq-icon"></i>
            </div>
            <div class="faq-answer">
                Contact us within 2 hours of delivery for free alterations or size exchange.
            </div>
        </div>
    </div>
    
    <div class="business-hours">
        <h4>Business Hours</h4>
        <p>
            <strong>Mon - Sat:</strong> 8:30 AM - 7:00 PM<br>
            <strong>Sunday:</strong> 10:00 AM - 5:00 PM
        </p>
    </div>
</div>

<!-- NEWSLETTER COLUMN -->
<div class="col-lg-3 col-md-6">
    <h4 class="footer-section-title">Stay Updated</h4>
    <p style="color: #aaa; margin-bottom: 25px; line-height: 1.7;">
        Subscribe for new collections, special offers, and traditional fashion tips.
    </p>

    <div class="newsletter-box">
        <div class="newsletter-title">Join Our Community</div>

        <div class="newsletter-input-group">
            <input type="email" id="newsletterEmail" class="newsletter-input" placeholder="Your email address">
            <button id="newsletterSubscribe">
                <i class="fas fa-paper-plane"></i> Subscribe
            </button>
        </div>

        <!-- 🔥 REPLACED TEXT WITH BUTTON -->
        <div class="newsletter-secondary">
            <button class="newsletter-secondary-btn" onclick="document.getElementById('newsletterSubscribe').click()">
                <i class="fas fa-bell"></i> Get Updates
            </button>
        </div>
    </div>
    
    <div class="payment-methods">
        <div class="payment-method">CBE</div>
        <div class="payment-method">Awash</div>
        <div class="payment-method">Dashen</div>
        <div class="payment-method">Telebirr</div>
        <div class="payment-method">Chapa</div>
        <div class="payment-method">Cash</div>
    </div>
</div>

</div>

<div class="footer-bottom">
    <div class="row align-items-center">
        <div class="col-md-6">
            <p style="margin: 0; color: #aaa;">
                &copy; <?php echo date('Y'); ?> Enku Design. All rights reserved.
            </p>
        </div>
        <div class="col-md-6">
            <p style="margin: 0; color: #aaa;">
                Crafted with <i class="fas fa-heart heart-icon"></i> in Ethiopia
            </p>
        </div>
    </div>
</div>

</div>
</footer>

<a href="#" class="back-to-top" id="backToTop">
<i class="fas fa-chevron-up"></i>
</a>

<script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Back to Top
    const backToTop = document.getElementById('backToTop');
    window.addEventListener('scroll', () => {
        backToTop.classList.toggle('visible', window.scrollY > 300);
    });
    
    // FAQ Accordion
    const faqQuestions = document.querySelectorAll('.faq-question');
    faqQuestions.forEach(question => {
        question.addEventListener('click', function() {
            const answer = this.nextElementSibling;
            const icon = this.querySelector('.faq-icon');
            
            // Toggle current FAQ
            this.classList.toggle('active');
            answer.classList.toggle('active');
            
            // Toggle icon
            if (this.classList.contains('active')) {
                icon.classList.remove('fa-plus');
                icon.classList.add('fa-minus');
            } else {
                icon.classList.remove('fa-minus');
                icon.classList.add('fa-plus');
            }
        });
    });
    
    // Newsletter Subscription
    document.getElementById('newsletterSubscribe').onclick = () => {
        const email = document.getElementById('newsletterEmail').value;
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        
        if (!email) {
            showNotification("Please enter your email address", "error");
            return;
        }
        
        if (!emailRegex.test(email)) {
            showNotification("Please enter a valid email address", "error");
            return;
        }
        
        // Show loading state
        const btn = document.getElementById('newsletterSubscribe');
        const originalHTML = btn.innerHTML;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Subscribing...';
        btn.disabled = true;
        
        // Simulate API call
        setTimeout(() => {
            showNotification("🎉 Successfully subscribed! You'll receive updates soon.", "success");
            document.getElementById('newsletterEmail').value = "";
            
            // Reset button
            setTimeout(() => {
                btn.innerHTML = originalHTML;
                btn.disabled = false;
            }, 1500);
        }, 1500);
    };
    
    // Enter key support for newsletter
    document.getElementById('newsletterEmail').addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
            document.getElementById('newsletterSubscribe').click();
        }
    });
    
    // Notification function
    function showNotification(message, type) {
        // Remove existing notifications
        const existing = document.querySelector('.notification-alert');
        if (existing) existing.remove();
        
        // Create notification
        const notification = document.createElement('div');
        notification.className = `notification-alert notification-${type}`;
        notification.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
            <span>${message}</span>
        `;
        
        // Style notification
        notification.style.cssText = `
            position: fixed;
            top: 100px;
            right: 30px;
            background: ${type === 'success' ? 'linear-gradient(135deg, #0C7C59, #0A5C40)' : 'linear-gradient(135deg, #B22222, #8B0000)'};
            color: white;
            padding: 15px 25px;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            z-index: 9999;
            animation: slideIn 0.3s ease;
            max-width: 400px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 12px;
            border-left: 4px solid ${type === 'success' ? '#25D366' : '#FF6B6B'};
        `;
        
        document.body.appendChild(notification);
        
        // Add animation styles
        const style = document.createElement('style');
        style.textContent = `
            @keyframes slideIn {
                from { transform: translateX(100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
            @keyframes slideOut {
                from { transform: translateX(0); opacity: 1; }
                to { transform: translateX(100%); opacity: 0; }
            }
        `;
        document.head.appendChild(style);
        
        // Remove after 5 seconds
        setTimeout(() => {
            notification.style.animation = 'slideOut 0.3s ease';
            setTimeout(() => notification.remove(), 300);
        }, 5000);
    }
    
    // Smooth scroll for back to top
    backToTop.addEventListener('click', function(e) {
        e.preventDefault();
        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    });
});
</script>
</body>
</html>