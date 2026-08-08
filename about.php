<?
header("ngrok-skip-browser-warning: true");
session_start();
require_once 'connection.php';
$page_title = "About Enku Design";
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $page_title ?> - Ethiopian Traditional Fashion</title>

<!-- Fonts & Icons -->
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&family=Playfair+Display:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
:root {
    --gold: #D4AF37;
    --gold-dark: #8B6914;
    --gold-light: #FFD700;
    --ivory: #FFFFF0;
    --dark: #111;
    --transition: all 0.6s cubic-bezier(0.4, 0, 0.2, 1);
}

/* 🔥 PROFESSIONAL RESET & BASE STYLES */
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    -webkit-tap-highlight-color: transparent;
}

html {
    scroll-behavior: smooth;
    scroll-padding-top: 80px;
}

body {
    font-family: 'Inter', sans-serif;
    background: var(--ivory);
    overflow-x: hidden;
    transition: var(--transition);
    cursor: default !important;
}

/* Remove all focus rings and replace with subtle styling */
*:focus {
    outline: none !important;
}

/* Professional focus states for accessibility */
.btn-gold:focus-visible,
.btn-outline-gold:focus-visible,
a:focus-visible,
button:focus-visible,
input:focus-visible {
    outline: 2px solid var(--gold) !important;
    outline-offset: 2px;
    box-shadow: 0 0 0 4px rgba(212, 175, 55, 0.1) !important;
}

/* Smooth Page Loader */
.page-loader {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: var(--ivory);
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 9999;
    transition: opacity 0.8s cubic-bezier(0.4, 0, 0.2, 1), visibility 0.8s;
    visibility: visible;
    opacity: 1;
    pointer-events: none;
}

.page-loader.hidden {
    visibility: hidden;
    opacity: 0;
}

.loader-content {
    text-align: center;
    max-width: 500px;
    padding: 2rem;
}

.loader-spinner {
    width: 80px;
    height: 80px;
    border: 3px solid rgba(212, 175, 55, 0.1);
    border-top: 3px solid var(--gold);
    border-radius: 50%;
    animation: spin 1.2s linear infinite;
    margin: 0 auto 2rem;
}

.loader-text {
    font-size: 1.5rem;
    color: var(--gold-dark);
    font-weight: 600;
    margin-bottom: 1rem;
    font-family: 'Playfair Display', serif;
}

.loader-subtext {
    color: #666;
    font-size: 1rem;
    opacity: 0.8;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

@keyframes float {
    0%, 100% { transform: translateY(0px); }
    50% { transform: translateY(-20px); }
}

@keyframes shimmer {
    0% { background-position: -200% center; }
    100% { background-position: 200% center; }
}

@keyframes fadeInUp {
    from {
        opacity: 0;
        transform: translateY(30px);
    }
    to {
        opacity: 1;
        transform: translateY(0);
    }
}

@keyframes slideInLeft {
    from {
        opacity: 0;
        transform: translateX(-30px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

@keyframes slideInRight {
    from {
        opacity: 0;
        transform: translateX(30px);
    }
    to {
        opacity: 1;
        transform: translateX(0);
    }
}

@keyframes pulse {
    0%, 100% { opacity: 1; }
    50% { opacity: 0.8; }
}

/* HERO SECTION - ZOOMED VIDEO */
.about-hero {
    position: relative;
    height: 100vh;
    min-height: 700px;
    overflow: hidden;
    background: #000;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* VIDEO WITH ZOOM EFFECT */
.hero-video {
    position: absolute;
    top: 50%;
    left: 50%;
    width: 120%;
    height: 120%;
    object-fit: cover;
    transform: translate(-50%, -50%) scale(1.1);
    transition: transform 8s ease-out;
    z-index: 1;
    filter: brightness(0.8);
}

.about-hero:hover .hero-video {
    transform: translate(-50%, -50%) scale(1.15);
}

/* GRADIENT OVERLAY */
.video-overlay {
    position: absolute;
    inset: 0;
    background: linear-gradient(
        45deg,
        rgba(0, 0, 0, 0.8) 0%,
        rgba(212, 175, 55, 0.4) 50%,
        rgba(0, 0, 0, 0.8) 100%
    );
    z-index: 2;
}

/* GLOW EFFECT */
.glow-effect {
    position: absolute;
    width: 100%;
    height: 100%;
    background: radial-gradient(
        circle at center,
        rgba(212, 175, 55, 0.2) 0%,
        transparent 70%
    );
    z-index: 3;
    pointer-events: none;
    animation: pulse 4s ease-in-out infinite;
}

/* HERO CONTENT */
.hero-content {
    position: relative;
    z-index: 4;
    text-align: center;
    color: #fff;
    padding: 2rem;
    max-width: 1200px;
    margin: 0 auto;
    animation: fadeInUp 1s ease-out 0.3s both;
}

.hero-title {
    font-family: 'Playfair Display', serif;
    font-size: 5rem;
    font-weight: 800;
    margin-bottom: 1.5rem;
    line-height: 1.1;
    position: relative;
}

.hero-title span {
    display: block;
    background: linear-gradient(135deg, #FFD700, #D4AF37, #B8860B);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    position: relative;
}

.hero-title .subtitle {
    font-size: 2.8rem;
    font-weight: 300;
    color: var(--gold-light);
    margin-top: 1.5rem;
    letter-spacing: 3px;
    font-family: 'Inter', sans-serif;
    animation: shimmer 3s infinite linear;
    background: linear-gradient(90deg, 
        var(--gold-light) 0%, 
        #fff 25%, 
        var(--gold-light) 50%,
        #fff 75%,
        var(--gold-light) 100%
    );
    background-size: 200% auto;
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.hero-subtitle {
    max-width: 800px;
    margin: 0 auto 3rem;
    font-size: 1.5rem;
    opacity: 0.95;
    line-height: 1.8;
    font-weight: 300;
    text-shadow: 0 2px 10px rgba(0,0,0,0.5);
    font-family: 'Inter', sans-serif;
}

/* PROFESSIONAL INTERACTIVE BUTTONS */
.hero-actions {
    display: flex;
    gap: 1.5rem;
    justify-content: center;
    flex-wrap: wrap;
    margin-top: 3rem;
}

.btn-gold {
    background: linear-gradient(135deg, var(--gold), var(--gold-dark));
    color: #fff;
    border: none;
    padding: 1.2rem 3rem;
    border-radius: 50px;
    font-weight: 600;
    transition: all 0.4s cubic-bezier(0.4, 0, 0.2, 1);
    text-transform: uppercase;
    letter-spacing: 1.5px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 10px 30px rgba(212, 175, 55, 0.3);
    position: relative;
    overflow: hidden;
    cursor: pointer;
    font-family: 'Inter', sans-serif;
    border: 2px solid transparent;
}

.btn-gold::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(
        90deg,
        transparent,
        rgba(255, 255, 255, 0.3),
        transparent
    );
    transition: left 0.7s ease;
}

.btn-gold:hover::before {
    left: 100%;
}

.btn-gold:hover {
    transform: translateY(-5px) scale(1.05);
    box-shadow: 0 15px 35px rgba(212, 175, 55, 0.5);
    background: linear-gradient(135deg, var(--gold-light), var(--gold));
    border-color: rgba(255, 255, 255, 0.3);
}

.btn-gold:active {
    transform: translateY(-2px) scale(1.02);
    transition: transform 0.1s;
}

.btn-outline-gold {
    border: 2px solid var(--gold-light);
    color: var(--gold-light);
    background: transparent;
    padding: 1.2rem 3rem;
    border-radius: 50px;
    transition: all 0.4s ease;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 1.5px;
    text-decoration: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    backdrop-filter: blur(10px);
    cursor: pointer;
    font-family: 'Inter', sans-serif;
    position: relative;
    overflow: hidden;
}

.btn-outline-gold::before {
    content: '';
    position: absolute;
    top: 0;
    left: -100%;
    width: 100%;
    height: 100%;
    background: linear-gradient(
        90deg,
        transparent,
        rgba(212, 175, 55, 0.1),
        transparent
    );
    transition: left 0.7s ease;
}

.btn-outline-gold:hover::before {
    left: 100%;
}

.btn-outline-gold:hover {
    background: var(--gold-light);
    color: var(--dark);
    transform: translateY(-5px);
    box-shadow: 0 10px 25px rgba(212, 175, 55, 0.3);
    border-color: var(--gold-light);
}

.btn-outline-gold:active {
    transform: translateY(-2px);
    transition: transform 0.1s;
}

/* SECTION STYLES */
section {
    position: relative;
    overflow: hidden;
    padding: 5rem 0;
}

.section-title {
    font-family: 'Playfair Display', serif;
    font-size: 3.5rem;
    font-weight: 800;
    background: linear-gradient(135deg, #D4AF37, #FFD700, #B8860B);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
    transition: var(--transition);
    text-align: center;
    margin-bottom: 2rem;
    position: relative;
    display: inline-block;
}

.section-title::after {
    content: '';
    position: absolute;
    bottom: -10px;
    left: 50%;
    transform: translateX(-50%);
    width: 100px;
    height: 3px;
    background: linear-gradient(90deg, transparent, var(--gold), transparent);
    transition: width 0.3s ease;
}

.section-title:hover::after {
    width: 150px;
}

/* PROFESSIONAL INTERACTIVE CARDS */
.heritage-card {
    background: #fff;
    border-radius: 20px;
    padding: 2.5rem;
    transition: var(--transition);
    border: 1px solid rgba(212, 175, 55, 0.2);
    text-align: center;
    height: 100%;
    box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
    position: relative;
    overflow: hidden;
    cursor: pointer;
}

.heritage-card::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 5px;
    background: linear-gradient(90deg, var(--gold), var(--gold-light), var(--gold));
    transform: scaleX(0);
    transition: transform 0.6s cubic-bezier(0.4, 0, 0.2, 1);
    transform-origin: left;
}

.heritage-card:hover::before {
    transform: scaleX(1);
}

.heritage-card:hover {
    transform: translateY(-15px) scale(1.02);
    box-shadow: 0 25px 50px rgba(212, 175, 55, 0.15);
    border-color: rgba(212, 175, 55, 0.4);
}

.heritage-icon {
    width: 100px;
    height: 100px;
    background: linear-gradient(135deg, rgba(212, 175, 55, 0.1), rgba(184, 134, 11, 0.1));
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 2rem;
    font-size: 2.5rem;
    color: var(--gold);
    transition: var(--transition);
    animation: float 3s ease-in-out infinite;
}

.heritage-card:hover .heritage-icon {
    transform: scale(1.1) rotate(5deg);
    background: linear-gradient(135deg, rgba(212, 175, 55, 0.2), rgba(184, 134, 11, 0.2));
}

/* BADGES */
.custom-badge {
    background: linear-gradient(135deg, rgba(212, 175, 55, 0.15), rgba(184, 134, 11, 0.15));
    color: var(--gold-dark);
    padding: 0.5rem 1.2rem;
    border-radius: 25px;
    font-size: 0.9rem;
    font-weight: 600;
    display: inline-block;
    margin: 0.3rem;
    border: 1px solid rgba(212, 175, 55, 0.3);
    transition: var(--transition);
    cursor: default;
}

.custom-badge:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(212, 175, 55, 0.2);
    background: linear-gradient(135deg, rgba(212, 175, 55, 0.25), rgba(184, 134, 11, 0.25));
}

/* PROFESSIONAL ARTIST CARDS */
.artist-card {
    position: relative;
    overflow: hidden;
    border-radius: 15px;
    height: 100%;
    transition: var(--transition);
    cursor: pointer;
}

.artist-card img {
    width: 100%;
    height: 300px;
    object-fit: cover;
    transition: transform 0.8s cubic-bezier(0.4, 0, 0.2, 1);
}

.artist-card:hover img {
    transform: scale(1.1);
}

.artist-overlay {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    background: linear-gradient(transparent, rgba(0, 0, 0, 0.9));
    padding: 2rem;
    color: white;
    transform: translateY(100%);
    transition: transform 0.6s cubic-bezier(0.4, 0, 0.2, 1);
}

.artist-card:hover .artist-overlay {
    transform: translateY(0);
}

/* ANIMATIONS */
.animate-on-scroll {
    opacity: 0;
    transform: translateY(30px);
    transition: opacity 0.8s cubic-bezier(0.4, 0, 0.2, 1), transform 0.8s cubic-bezier(0.4, 0, 0.2, 1);
}

.animate-on-scroll.visible {
    opacity: 1;
    transform: translateY(0);
}

/* PARALLAX EFFECT */
.parallax-bg {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background-size: cover;
    background-position: center;
    transform: translateZ(-1px) scale(2);
    z-index: -1;
}

/* PROFESSIONAL STATS COUNTER */
.counter {
    font-size: 3.5rem;
    font-weight: 800;
    color: var(--gold-light);
    display: block;
    margin-bottom: 0.5rem;
    font-family: 'Playfair Display', serif;
    text-shadow: 0 2px 10px rgba(0,0,0,0.2);
}

/* SCROLL PROGRESS BAR */
.scroll-progress {
    position: fixed;
    top: 0;
    left: 0;
    width: 0%;
    height: 3px;
    background: linear-gradient(90deg, var(--gold), var(--gold-light));
    z-index: 9998;
    transition: width 0.1s ease;
}

/* FLOATING ELEMENTS */
.floating {
    animation: float 6s ease-in-out infinite;
}

.floating-delay-1 {
    animation-delay: 0.5s;
}

.floating-delay-2 {
    animation-delay: 1s;
}

/* PROFESSIONAL SECTION BACKGROUNDS */
.bg-gradient-gold {
    background: linear-gradient(135deg, 
        rgba(212, 175, 55, 0.05) 0%, 
        rgba(255, 215, 0, 0.02) 50%, 
        rgba(212, 175, 55, 0.05) 100%
    );
}

/* HOVER EFFECTS FOR IMAGES */
.img-hover-zoom {
    overflow: hidden;
    border-radius: 10px;
}

.img-hover-zoom img {
    transition: transform 0.7s cubic-bezier(0.4, 0, 0.2, 1);
}

.img-hover-zoom:hover img {
    transform: scale(1.05);
}

/* RESPONSIVE DESIGN */
@media (max-width: 1200px) {
    .hero-title { font-size: 4rem; }
    .hero-title .subtitle { font-size: 2.5rem; }
    .section-title { font-size: 3rem; }
    section { padding: 4rem 0; }
}

@media (max-width: 992px) {
    .hero-title { font-size: 3.5rem; }
    .hero-subtitle { font-size: 1.3rem; }
    .hero-title .subtitle { font-size: 2.2rem; }
    .section-title { font-size: 2.8rem; }
    .btn-gold, .btn-outline-gold { padding: 1rem 2.5rem; }
    section { padding: 3.5rem 0; }
}

@media (max-width: 768px) {
    .hero-title { font-size: 2.8rem; }
    .hero-subtitle { font-size: 1.2rem; padding: 0 1rem; }
    .hero-actions { flex-direction: column; align-items: center; gap: 1rem; }
    .hero-title .subtitle { font-size: 1.8rem; letter-spacing: 2px; }
    .section-title { font-size: 2.5rem; }
    .heritage-card { padding: 2rem 1.5rem; }
    .counter { font-size: 2.8rem; }
    .about-hero { min-height: 600px; }
    section { padding: 3rem 0; }
}

@media (max-width: 576px) {
    .hero-title { font-size: 2.3rem; }
    .hero-subtitle { font-size: 1.1rem; }
    .about-hero { min-height: 500px; }
    .hero-title .subtitle { font-size: 1.5rem; }
    .section-title { font-size: 2.2rem; }
    .heritage-icon { width: 80px; height: 80px; font-size: 2rem; }
    .btn-gold, .btn-outline-gold { padding: 0.8rem 2rem; font-size: 0.9rem; }
    section { padding: 2.5rem 0; }
}

/* PRINT STYLES */
@media print {
    .page-loader,
    .scroll-progress,
    .hero-video,
    .btn-gold::before,
    .btn-outline-gold::before {
        display: none !important;
    }
    
    .about-hero {
        height: auto;
        min-height: auto;
        background: #fff !important;
        color: #000 !important;
    }
    
    .hero-title, .hero-subtitle {
        color: #000 !important;
        -webkit-text-fill-color: #000 !important;
    }
}
</style>
</head>

<body>

<!-- Scroll Progress Bar -->
<div class="scroll-progress"></div>

<!-- Page Loader -->
<div class="page-loader" id="pageLoader">
    <div class="loader-content">
        <div class="loader-spinner"></div>
        <div class="loader-text">Enku Design</div>
        <div class="loader-subtext">Loading Ethiopian Heritage...</div>
    </div>
</div>

<?php require_once 'nav.php'; ?>

<!-- ================= HERO SECTION ================= -->
<section class="about-hero" id="heroSection">
    <video class="hero-video" id="heroVideo" autoplay muted loop playsinline preload="auto">
        <source src="images/video1.mp4" type="video/mp4">
        <source src="images/video1.webm" type="video/webm">
        Your browser does not support the video tag.
    </video>
    <div class="video-overlay"></div>
    <div class="glow-effect"></div>

    <div class="hero-content">
        <h1 class="hero-title">
            <span>Enku Design</span>
            <span class="subtitle">
                Ethiopian Heritage, Artisanal Excellence
            </span>
        </h1>

        <p class="hero-subtitle">
            For over 15 years, we've been preserving Ethiopian traditional fashion through 
            masterful craftsmanship, cultural authenticity, and contemporary elegance.
            Every stitch tells a story of heritage, every pattern celebrates tradition.
        </p>

        <div class="hero-actions">
            <a href="#timeline" class="btn btn-gold me-3 mb-3">
                <i class="fas fa-history me-2"></i> Explore Our Journey
            </a>
            <a href="#heritage" class="btn btn-outline-gold mb-3">
                <i class="fas fa-gem me-2"></i> Discover Heritage
            </a>
            <a href="#artisans" class="btn btn-outline-gold mb-3">
                <i class="fas fa-users me-2"></i> Meet Artisans
            </a>
        </div>
    </div>
</section>

<!-- ================= HERITAGE SECTION ================= -->
<section id="heritage" class="py-5 bg-gradient-gold">
    <div class="container text-center">
        <h2 class="section-title mb-4 animate-on-scroll">
            Guardians of Ethiopian Craftsmanship
        </h2>

        <p class="mb-5" style="font-size: 1.2rem; color: #666; max-width: 700px; margin: 0 auto;">
            We honor tradition while embracing innovation in every creation.
        </p>

        <div class="row g-4 mt-4">
            <div class="col-md-4">
                <div class="heritage-card animate-on-scroll">
                    <div class="heritage-icon floating">
                        <i class="fas fa-hands"></i>
                    </div>
                    <h4 class="mb-3" style="color: var(--gold-dark); font-weight: 700;">Master Artisans</h4>
                    <p class="mb-4" style="color: #666; line-height: 1.6;">
                        Each piece is meticulously crafted by skilled artisans using techniques passed down through generations, ensuring authentic Ethiopian craftsmanship.
                    </p>
                    <div>
                        <span class="custom-badge me-2">Handwoven</span>
                        <span class="custom-badge">Traditional Techniques</span>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="heritage-card animate-on-scroll" style="animation-delay: 0.2s;">
                    <div class="heritage-icon floating floating-delay-1">
                        <i class="fas fa-history"></i>
                    </div>
                    <h4 class="mb-3" style="color: var(--gold-dark); font-weight: 700;">Cultural Legacy</h4>
                    <p class="mb-4" style="color: #666; line-height: 1.6;">
                        We preserve 12 distinct Ethiopian regional styles, documenting and reviving patterns that tell stories of our rich heritage.
                    </p>
                    <div>
                        <span class="custom-badge me-2">12 Regions</span>
                        <span class="custom-badge">Cultural Preservation</span>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="heritage-card animate-on-scroll" style="animation-delay: 0.4s;">
                    <div class="heritage-icon floating floating-delay-2">
                        <i class="fas fa-leaf"></i>
                    </div>
                    <h4 class="mb-3" style="color: var(--gold-dark); font-weight: 700;">Sustainable Excellence</h4>
                    <p class="mb-4" style="color: #666; line-height: 1.6;">
                        Using natural materials and ethical practices, we create timeless pieces that respect both our artisans and the environment.
                    </p>
                    <div>
                        <span class="custom-badge me-2">Natural Fibers</span>
                        <span class="custom-badge">Ethical Production</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= TIMELINE SECTION ================= -->
<section id="timeline" class="py-5" style="background: #f9f9f9;">
    <div class="container">
        <div class="text-center mb-5">
            <div class="custom-badge" style="display: inline-block; border: 1px solid rgba(212, 175, 55, 0.3);">
                <i class="fas fa-calendar-alt me-2"></i> Our Legacy Since 2008
            </div>
            <h2 class="section-title mb-4 mt-3 animate-on-scroll">Journey Through Time</h2>
            <p class="mb-5" style="max-width: 700px; margin: 0 auto; color: #666;">
                A timeline of tradition, innovation, and cultural preservation
            </p>
        </div>

        <div class="row g-4">
            <div class="col-md-4">
                <div class="heritage-card animate-on-scroll">
                    <div style="display: inline-block; background: linear-gradient(135deg, var(--gold), var(--gold-dark)); color: white; padding: 10px 25px; border-radius: 20px; font-weight: 700; margin-bottom: 20px;">
                        2008
                    </div>
                    <h4 class="mb-3" style="color: var(--gold-dark); font-weight: 700;">The Genesis</h4>
                    <p class="text-muted">Founded with a vision to preserve Ethiopian cultural heritage through authentic fashion design.</p>
                    <div class="mt-3">
                        <span class="custom-badge me-2">Traditional Weaving</span>
                        <span class="custom-badge">Cultural Preservation</span>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="heritage-card animate-on-scroll" style="animation-delay: 0.2s;">
                    <div style="display: inline-block; background: linear-gradient(135deg, var(--gold), var(--gold-dark)); color: white; padding: 10px 25px; border-radius: 20px; font-weight: 700; margin-bottom: 20px;">
                        2012
                    </div>
                    <h4 class="mb-3" style="color: var(--gold-dark); font-weight: 700;">Traditional Revival</h4>
                    <p class="text-muted">Revived ancient weaving techniques from 12 Ethiopian regions, training 50+ artisans.</p>
                    <div class="mt-3">
                        <span class="custom-badge me-2">Regional Styles</span>
                        <span class="custom-badge">Artisan Training</span>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="heritage-card animate-on-scroll" style="animation-delay: 0.4s;">
                    <div style="display: inline-block; background: linear-gradient(135deg, var(--gold), var(--gold-dark)); color: white; padding: 10px 25px; border-radius: 20px; font-weight: 700; margin-bottom: 20px;">
                        2016
                    </div>
                    <h4 class="mb-3" style="color: var(--gold-dark); font-weight: 700;">Cultural Recognition</h4>
                    <p class="text-muted">Received national awards for preserving Ethiopian textile heritage and innovation.</p>
                    <div class="mt-3">
                        <span class="custom-badge me-2">National Awards</span>
                        <span class="custom-badge">Innovation</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= ARTISANS SECTION ================= -->
<section id="artisans" class="py-5" style="background: white;">
    <div class="container text-center">
        <h2 class="section-title mb-4 animate-on-scroll">
            <i class="fas fa-users-crown me-3"></i> Master Artisans
        </h2>
        <p class="mb-5" style="max-width: 700px; margin: 0 auto; color: #666;">
            The skilled hands and creative souls behind every Enku Design masterpiece
        </p>

        <div class="row g-4 justify-content-center">
            <div class="col-md-4">
                <div class="artist-card animate-on-scroll">
                    <img src="images/Fikirte.png" alt="Fikirte Addis" class="img-fluid">
                    <div class="artist-overlay">
                        <h4 class="mb-2" style="color: white; font-weight: 700;">Fikirte Addis</h4>
                        <p class="mb-3" style="color: var(--gold-light);">Traditional Pattern Expert</p>
                        <p class="mb-4" style="font-size: 0.9rem;">With 15+ years experience in intricate Ethiopian patterns and traditional weaving.</p>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="artist-card animate-on-scroll" style="animation-delay: 0.2s;">
                    <img src="images/Liya.png" alt="Liya Kebede" class="img-fluid">
                    <div class="artist-overlay">
                        <h4 class="mb-2" style="color: white; font-weight: 700;">Liya Kebede</h4>
                        <p class="mb-3" style="color: var(--gold-light);">Gold Embroidery Specialist</p>
                        <p class="mb-4" style="font-size: 0.9rem;">Expertise in gold thread embroidery, recognized as a cultural preservation artist.</p>
                    </div>
                </div>
            </div>

            <div class="col-md-4">
                <div class="artist-card animate-on-scroll" style="animation-delay: 0.4s;">
                    <img src="images/Sherry's.png" alt="Sherry's Design" class="img-fluid">
                    <div class="artist-overlay">
                        <h4 class="mb-2" style="color: white; font-weight: 700;">Sherry's Design</h4>
                        <p class="mb-3" style="color: var(--gold-light);">Contemporary Adaptation</p>
                        <p class="mb-4" style="font-size: 0.9rem;">Bridges traditional Ethiopian fashion with modern aesthetics for global audiences.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ================= STATS SECTION ================= -->
<section class="py-5" style="background: linear-gradient(135deg, var(--gold), var(--gold-dark)); color: white; position: relative; overflow: hidden;">
    <div class="container">
        <div class="row text-center">
            <div class="col-md-3 col-6 mb-4">
                <i class="fas fa-user-graduate fa-3x mb-3 floating"></i>
                <h3 class="fw-bold counter" data-count="150">0</h3>
                <p>Trained Artisans</p>
            </div>
            <div class="col-md-3 col-6 mb-4">
                <i class="fas fa-clock fa-3x mb-3 floating floating-delay-1"></i>
                <h3 class="fw-bold counter" data-count="10000">0</h3>
                <p>Hours of Craftsmanship</p>
            </div>
            <div class="col-md-3 col-6 mb-4">
                <i class="fas fa-gem fa-3x mb-3 floating floating-delay-2"></i>
                <h3 class="fw-bold counter" data-count="2000">0</h3>
                <p>Unique Designs</p>
            </div>
            <div class="col-md-3 col-6 mb-4">
                <i class="fas fa-globe fa-3x mb-3 floating"></i>
                <h3 class="fw-bold counter" data-count="20">0</h3>
                <p>Countries Reached</p>
            </div>
        </div>
    </div>
</section>

<!-- ================= CTA SECTION ================= -->
<section class="py-5" style="background: var(--ivory);">
    <div class="container text-center">
        <h2 class="section-title mb-4 animate-on-scroll">
            Wear Your Heritage with Pride
        </h2>
        <p class="mb-5" style="max-width: 700px; margin: 0 auto; font-size: 1.2rem; color: #666;">
            Discover Ethiopian traditional fashion crafted with passion and precision. 
            Each piece tells a story of heritage, craftsmanship, and cultural pride.
        </p>
        <div class="hero-actions">
            <a href="renting.php" class="btn btn-gold me-3 mb-3">
                <i class="fas fa-gem me-2"></i> Browse Collection
            </a>
            <a href="#artisans" class="btn btn-outline-gold mb-3">
                <i class="fas fa-users me-2"></i> Meet Artisans
            </a>
            <a href="contact.php" class="btn btn-outline-gold mb-3">
                <i class="fas fa-comments me-2"></i> Contact Us
            </a>
        </div>
    </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.6.0/jquery.min.js"></script>

<script>
// Professional Page Loader
document.addEventListener('DOMContentLoaded', () => {
    // Hide loader after page is fully loaded
    setTimeout(() => {
        const pageLoader = document.getElementById('pageLoader');
        if (pageLoader) {
            pageLoader.classList.add('hidden');
        }
    }, 800);
});

// Prevent flash on page navigation
document.addEventListener('click', (e) => {
    const link = e.target.closest('a');
    if (link && !link.hash && !link.href.includes('javascript') && !link.href.includes('#')) {
        const href = link.getAttribute('href');
        if (href && !href.startsWith('#') && !href.startsWith('http') && !href.startsWith('mailto:')) {
            const pageLoader = document.getElementById('pageLoader');
            if (pageLoader) {
                pageLoader.classList.remove('hidden');
                pageLoader.style.opacity = '1';
            }
        }
    }
});

// Professional Video handling
const video = document.getElementById('heroVideo');
if (video) {
    video.addEventListener('loadeddata', () => {
        video.style.opacity = '1';
        video.play().catch(e => {
            console.log('Video autoplay prevented:', e);
            // Fallback: mute and try again
            video.muted = true;
            video.play().catch(e => console.log('Second attempt failed:', e));
        });
    });
    
    // Video zoom on scroll
    window.addEventListener('scroll', () => {
        const heroSection = document.getElementById('heroSection');
        if (!heroSection) return;
        
        const scrollPosition = window.scrollY;
        const heroHeight = heroSection.offsetHeight;
        
        if (scrollPosition < heroHeight) {
            const zoomLevel = 1.1 + (scrollPosition / heroHeight * 0.1);
            video.style.transform = `translate(-50%, -50%) scale(${zoomLevel})`;
            video.style.filter = `brightness(${0.8 - (scrollPosition / heroHeight * 0.2)})`;
        }
    });
    
    // Video playback control
    const heroSection = document.getElementById('heroSection');
    if (heroSection) {
        heroSection.addEventListener('mouseenter', () => {
            video.playbackRate = 0.8;
        });
        
        heroSection.addEventListener('mouseleave', () => {
            video.playbackRate = 1.0;
        });
    }
}

// Scroll progress bar
window.addEventListener('scroll', () => {
    const winScroll = document.body.scrollTop || document.documentElement.scrollTop;
    const height = document.documentElement.scrollHeight - document.documentElement.clientHeight;
    const scrolled = (winScroll / height) * 100;
    const progressBar = document.querySelector('.scroll-progress');
    if (progressBar) {
        progressBar.style.width = scrolled + '%';
    }
});

// Professional Scroll Animations
const animateOnScroll = () => {
    const elements = document.querySelectorAll('.animate-on-scroll');
    const windowHeight = window.innerHeight;
    
    elements.forEach(element => {
        const elementTop = element.getBoundingClientRect().top;
        const elementVisible = 150;
        
        if (elementTop < windowHeight - elementVisible) {
            element.classList.add('visible');
        }
    });
};

// Throttle scroll events for performance
let scrollTimeout;
window.addEventListener('scroll', () => {
    if (!scrollTimeout) {
        scrollTimeout = setTimeout(() => {
            animateOnScroll();
            scrollTimeout = null;
        }, 100);
    }
});
animateOnScroll(); // Initial check

// Professional Counter Animation
const animateCounters = () => {
    const counters = document.querySelectorAll('.counter');
    const speed = 100; // Higher = slower, more controlled
    
    counters.forEach(counter => {
        const target = parseInt(counter.getAttribute('data-count'));
        if (isNaN(target)) return;
        
        const updateCount = () => {
            const count = parseInt(counter.innerText);
            const increment = Math.ceil(target / speed);
            
            if (count < target) {
                counter.innerText = count + increment;
                requestAnimationFrame(updateCount);
            } else {
                counter.innerText = target;
            }
        };
        
        updateCount();
    });
};

// Intersection Observer for Counters
const statsObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (entry.isIntersecting) {
            animateCounters();
            statsObserver.unobserve(entry.target);
        }
    });
}, { 
    threshold: 0.5,
    rootMargin: '50px'
});

// Observe stats section
const statsSection = document.querySelector('section:nth-last-of-type(2)');
if (statsSection) {
    statsObserver.observe(statsSection);
}

// Professional Smooth Scrolling
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
    anchor.addEventListener('click', function(e) {
        const targetId = this.getAttribute('href');
        if (targetId === '#') return;
        
        const target = document.querySelector(targetId);
        if (target) {
            e.preventDefault();
            const offset = 80; // Account for fixed header
            
            window.scrollTo({
                top: target.offsetTop - offset,
                behavior: 'smooth'
            });
            
            // Update URL without jumping
            history.pushState(null, null, targetId);
        }
    });
});

// Parallax effect with performance optimization
let ticking = false;
window.addEventListener('scroll', () => {
    if (!ticking) {
        window.requestAnimationFrame(() => {
            const scrolled = window.pageYOffset;
            const parallaxElements = document.querySelectorAll('.parallax-bg');
            
            parallaxElements.forEach(element => {
                const rate = element.dataset.rate || -0.5;
                const offset = scrolled * rate;
                element.style.transform = `translate3d(0, ${offset}px, 0)`;
            });
            ticking = false;
        });
        ticking = true;
    }
});

// Professional Ripple Effect
document.querySelectorAll('.btn-gold, .btn-outline-gold').forEach(button => {
    button.addEventListener('click', function(e) {
        const rect = this.getBoundingClientRect();
        const x = e.clientX - rect.left;
        const y = e.clientY - rect.top;
        
        const ripple = document.createElement('span');
        ripple.style.cssText = `
            position: absolute;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.6);
            transform: scale(0);
            animation: ripple 0.6s linear;
            width: 100px;
            height: 100px;
            top: ${y - 50}px;
            left: ${x - 50}px;
            pointer-events: none;
        `;
        
        this.appendChild(ripple);
        
        setTimeout(() => {
            ripple.remove();
        }, 600);
    });
});

// Add CSS for ripple animation
if (!document.querySelector('#ripple-styles')) {
    const style = document.createElement('style');
    style.id = 'ripple-styles';
    style.textContent = `
        @keyframes ripple {
            to {
                transform: scale(4);
                opacity: 0;
            }
        }
    `;
    document.head.appendChild(style);
}

// Professional Image Loading
document.addEventListener('DOMContentLoaded', () => {
    const images = document.querySelectorAll('img[data-src]');
    const imageObserver = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
            if (entry.isIntersecting) {
                const img = entry.target;
                img.src = img.dataset.src;
                img.removeAttribute('data-src');
                imageObserver.unobserve(img);
            }
        });
    }, { threshold: 0.1 });
    
    images.forEach(img => imageObserver.observe(img));
});

// Professional Error Handling
window.addEventListener('error', (e) => {
    console.error('Page error:', e.error);
    // You could send this to an error tracking service
});

// Performance Optimization
let resizeTimeout;
window.addEventListener('resize', () => {
    clearTimeout(resizeTimeout);
    resizeTimeout = setTimeout(() => {
        // Recalculate animations on resize
        animateOnScroll();
    }, 250);
});

// Professional Tooltips (if using Bootstrap)
const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
const tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
    return new bootstrap.Tooltip(tooltipTriggerEl);
});

// Add loading state to buttons
document.querySelectorAll('.btn-gold, .btn-outline-gold').forEach(button => {
    button.addEventListener('click', function() {
        if (this.href && !this.href.includes('#')) {
            const originalText = this.innerHTML;
            this.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Loading...';
            this.style.pointerEvents = 'none';
            
            // Reset after 3 seconds (fallback)
            setTimeout(() => {
                this.innerHTML = originalText;
                this.style.pointerEvents = 'auto';
            }, 3000);
        }
    });
});

// Keyboard Navigation Support
document.addEventListener('keydown', (e) => {
    // Tab key navigation focus styling
    if (e.key === 'Tab') {
        document.body.classList.add('keyboard-navigation');
    }
});

document.addEventListener('mousedown', () => {
    document.body.classList.remove('keyboard-navigation');
});

// Professional Print Styles
window.addEventListener('beforeprint', () => {
    document.body.classList.add('printing');
});

window.addEventListener('afterprint', () => {
    document.body.classList.remove('printing');
});

// Initialize all components when page is ready
document.addEventListener('DOMContentLoaded', () => {
    // Add loaded class to body for CSS transitions
    setTimeout(() => {
        document.body.classList.add('loaded');
    }, 100);
});
</script>
<?php include 'footer.php'; ?>
</body>
</html>