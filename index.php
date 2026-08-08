<?php
header("ngrok-skip-browser-warning: true");
session_start();

// Database connection for featured products
include 'connection.php';

// Check user authentication and role
$is_user_logged_in = isset($_SESSION['user_id']) && isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'user';

// Initialize cart count
$cart_count = 0;
if(isset($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach($_SESSION['cart'] as $item) {
        $cart_count += $item['quantity'] ?? 1;
    }
}

// Fetch featured products (most requested/available)
$featured_query = "
    SELECT 
        p.*,
        (SELECT filename FROM product_images WHERE product_id = p.id AND is_main = 1 LIMIT 1) as main_image,
        (SELECT COUNT(pi.id) FROM product_items pi 
         JOIN product_variants pv ON pi.variant_id = pv.id 
         WHERE pv.product_id = p.id AND pi.status = 'available') as available_count,
        (SELECT COUNT(*) FROM booking_items WHERE product_id = p.id) as booking_count
    FROM products p
    WHERE p.is_available = 1 
    AND EXISTS (
        SELECT 1 FROM product_variants pv 
        JOIN product_items pi ON pv.id = pi.variant_id
        WHERE pv.product_id = p.id 
        AND pv.is_available = 1
        AND pi.status = 'available'
    )
    ORDER BY booking_count DESC, p.created_at DESC
    LIMIT 6
";

$featured_result = $conn->query($featured_query);
$featured_products = [];
if ($featured_result) {
    while($row = $featured_result->fetch_assoc()) {
        $featured_products[] = $row;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Enku Design | Premium Ethiopian Traditional Wear Rental</title>
  <meta name="description" content="Rent authentic Ethiopian traditional dresses for weddings, ceremonies, and special occasions. Premium quality, same-day delivery, and guaranteed satisfaction.">
  <meta name="keywords" content="Ethiopian traditional wear, Habesha Kemis rental, Ethiopian dress rental, traditional clothing, cultural attire">
  
  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  
  <!-- Google Fonts -->
  <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@600;700;800;900&family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  
  <!-- Font Awesome -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  
  <!-- Swiper -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/swiper@9/swiper-bundle.min.css">
  
  <!-- AOS Animation -->
  <link rel="stylesheet" href="https://unpkg.com/aos@next/dist/aos.css" />
  
  <!-- SweetAlert2 -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
  
  <!-- Custom CSS -->
  <link rel="stylesheet" href="css/index.css">
</head>
<body>

<!-- Scroll Progress Indicator -->
<div class="scroll-progress"></div>

<!-- Back to Top Button -->
<div class="back-to-top">
  <i class="fas fa-chevron-up"></i>
</div>

<!-- Alert Container -->
<div class="alert-container"></div>

<?php include("nav.php"); ?>

<!-- HERO SECTION WITH SLIDESHOW -->
<section class="hero-section" id="hero">
  <!-- Slideshow Container -->
  <div class="hero-slideshow">
    <div class="hero-slide hero-slide-1 active"></div>
    <div class="hero-slide hero-slide-2"></div>
    <div class="hero-slide hero-slide-3"></div>
  </div>
  
  <!-- Dark overlay for better text visibility -->
  <div class="hero-overlay"></div>
  
  <!-- Slideshow indicators -->
  <div class="slideshow-indicators">
    <div class="slide-indicator active" data-slide="0"></div>
    <div class="slide-indicator" data-slide="1"></div>
    <div class="slide-indicator" data-slide="2"></div>
  </div>
  
  <div class="floating-elements">
    <div class="floating-element"><i class="fas fa-ankh"></i></div>
    <div class="floating-element"><i class="fas fa-star"></i></div>
    <div class="floating-element"><i class="fas fa-crown"></i></div>
    <div class="floating-element"><i class="fas fa-gem"></i></div>
  </div>
  
  <div class="container">
    <div class="row align-items-center">
      <div class="col-lg-10 mx-auto hero-content text-center">
        <div class="hero-title-container">
          <h1 class="hero-title">
            <span class="hero-title-main">Enku Design</span>
            <span class="hero-title-ethio">የኢትዮጵያ ባህላዊ ልብስ ኪራይ</span>
          </h1>
        </div>
        
        <p class="hero-subtitle">
          Experience the timeless elegance of authentic Ethiopian traditional wear. 
          Our curated collection of premium Habesha Kemis, Gabi, Netela, and complete 
          traditional sets brings cultural heritage to life for your special occasions. 
          Rent with confidence and make every moment unforgettable.
        </p>
        
        <div class="hero-buttons d-flex flex-wrap gap-4 justify-content-center">
          <a href="renting.php" class="btn-ethio">
            <i class="fas fa-gem me-2"></i> Explore Collection
          </a>
          <a href="#how-it-works" class="btn-ethio-outline" style="color: var(--light-ivory) !important; border-color: var(--light-ivory);">
            <i class="fas fa-play-circle me-2"></i> How It Works
          </a>
        </div>
        
        <!-- Enhanced Stats Counter -->
        <div class="hero-stats mt-5" data-aos="fade-up" data-aos-delay="400">
          <div class="row">
            <div class="col-md-4">
              <div class="stat-item">
                <span class="stat-number" data-count="350">150+</span>
                <span class="stat-label">Traditional Dresses</span>
              </div>
            </div>
            <div class="col-md-4">
              <div class="stat-item">
                <span class="stat-number" data-count="1200">100+</span>
                <span class="stat-label">Happy Clients</span>
              </div>
            </div>
            <div class="col-md-4">
              <div class="stat-item">
                <span class="stat-number" data-count="98">98%</span>
                <span class="stat-label">Satisfaction Rate</span>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- CATEGORIES SECTION -->
<section class="categories-section section-padding bg-ethio-soft">
  <div class="container">
    <div class="section-title" data-aos="fade-up">
      <h2>Shop By Category</h2>
      <p>Discover our carefully curated collections designed for every special occasion in your life</p>
    </div>
    
    <div class="row g-5">
      <div class="col-lg-3 col-md-6">
        <div class="category-card" data-aos="fade-up" data-aos-delay="100" onclick="window.location.href='renting.php?category=Wedding'">
          <div class="category-icon">
            <i class="fas fa-heart"></i>
          </div>
          <h3 class="category-title">Wedding Dresses</h3>
          <p class="category-description">
            Exquisite bridal wear with intricate embroidery and premium fabrics for your once-in-a-lifetime celebration.
          </p>
          <div class="mt-4">
            <span class="text-ethio-gold fw-bold d-inline-flex align-items-center">
              Explore Collection <i class="fas fa-arrow-right ms-2 animate-pulse-slow"></i>
            </span>
          </div>
        </div>
      </div>
      
      <div class="col-lg-3 col-md-6">
        <div class="category-card" data-aos="fade-up" data-aos-delay="200" onclick="window.location.href='renting.php?category=Traditional'">
          <div class="category-icon">
            <i class="fas fa-ankh"></i>
          </div>
          <h3 class="category-title">Traditional Wear</h3>
          <p class="category-description">
            Authentic Habesha Kemis, Netela & Gabi crafted with traditional techniques for all ages and sizes.
          </p>
          <div class="mt-4">
            <span class="text-ethio-gold fw-bold d-inline-flex align-items-center">
              Explore Collection <i class="fas fa-arrow-right ms-2 animate-pulse-slow"></i>
            </span>
          </div>
        </div>
      </div>
      
      <div class="col-lg-3 col-md-6">
        <div class="category-card" data-aos="fade-up" data-aos-delay="300" onclick="window.location.href='renting.php?category=Cultural'">
          <div class="category-icon">
            <i class="fas fa-landmark"></i>
          </div>
          <h3 class="category-title">Cultural Events</h3>
          <p class="category-description">
            Perfect ensembles for holidays, celebrations, cultural ceremonies, and important family gatherings.
          </p>
          <div class="mt-4">
            <span class="text-ethio-gold fw-bold d-inline-flex align-items-center">
              Explore Collection <i class="fas fa-arrow-right ms-2 animate-pulse-slow"></i>
            </span>
          </div>
        </div>
      </div>
      
      <div class="col-lg-3 col-md-6">
        <div class="category-card" data-aos="fade-up" data-aos-delay="400" onclick="window.location.href='renting.php'">
          <div class="category-icon">
            <i class="fas fa-child"></i>
          </div>
          <h3 class="category-title">Kids Collection</h3>
          <p class="category-description">
            Adorable traditional sets for children, designed with comfort and authenticity for every age group.
          </p>
          <div class="mt-4">
            <span class="text-ethio-gold fw-bold d-inline-flex align-items-center">
              Explore Collection <i class="fas fa-arrow-right ms-2 animate-pulse-slow"></i>
            </span>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- FEATURED PRODUCTS SLIDER -->
<section class="featured-slider-section section-padding">
  <div class="container">
    <div class="section-title" data-aos="fade-up">
      <h2>Featured Collection</h2>
      <p>Our most requested traditional dresses, handpicked for quality and elegance. Real-time availability tracking ensures you get what you see.</p>
    </div>
    
    <?php if (empty($featured_products)): ?>
      <!-- Fallback static products if database is empty -->
      <div class="swiper featured-slider" data-aos="fade-up" data-aos-delay="200">
        <div class="swiper-wrapper">
          <!-- Product 1 -->
          <div class="swiper-slide">
            <div class="product-card">
              <span class="product-badge">Most Popular</span>
              <div class="product-image-container">
                <img src="images/kemis-1.png" class="product-image" alt="White Habesha Kemis" loading="lazy">
              </div>
              <div class="product-content">
                <h3 class="product-title">White Habesha Kemis</h3>
                <p class="product-description">
                  Elegant white dress with intricate gold embroidery, featuring traditional patterns and premium cotton fabric.
                </p>
                <div class="product-price">
                  450 <span class="price-unit">ETB / day</span>
                </div>
                <div class="availability-indicator available">
                  <i class="fas fa-check-circle text-success"></i>
                  <span class="ms-2">In Stock</span>
                </div>
                <a href="renting.php" class="btn-ethio w-100 mt-3">
                  <i class="fas fa-calendar-plus me-2"></i> Rent Now
                </a>
              </div>
            </div>
          </div>
          
          <!-- Product 2 -->
          <div class="swiper-slide">
            <div class="product-card">
              <span class="product-badge badge-new">New Arrival</span>
              <div class="product-image-container">
                <img src="images/gabi-1.png" class="product-image" alt="Traditional Gabi" loading="lazy">
              </div>
              <div class="product-content">
                <h3 class="product-title">Handwoven Gabi</h3>
                <p class="product-description">
                  Premium handwoven Gabi with traditional Ethiopian patterns. Made from 100% natural cotton.
                </p>
                <div class="product-price">
                  680 <span class="price-unit">ETB / day</span>
                </div>
                <div class="availability-indicator available">
                  <i class="fas fa-check-circle text-success"></i>
                  <span class="ms-2">3 Available</span>
                </div>
                <a href="renting.php" class="btn-ethio w-100 mt-3">
                  <i class="fas fa-calendar-plus me-2"></i> Rent Now
                </a>
              </div>
            </div>
          </div>
          
          <!-- Product 3 -->
          <div class="swiper-slide">
            <div class="product-card">
              <div class="product-image-container">
                <img src="images/kids-set.png" class="product-image" alt="Kids Matching Set" loading="lazy">
              </div>
              <div class="product-content">
                <h3 class="product-title">Kids Matching Set</h3>
                <p class="product-description">
                  Adorable traditional set for children, available in multiple sizes. Comfortable and durable.
                </p>
                <div class="product-price">
                  320 <span class="price-unit">ETB / day</span>
                </div>
                <div class="availability-indicator available">
                  <i class="fas fa-check-circle text-success"></i>
                  <span class="ms-2">5 Available</span>
                </div>
                <a href="renting.php" class="btn-ethio w-100 mt-3">
                  <i class="fas fa-calendar-plus me-2"></i> Rent Now
                </a>
              </div>
            </div>
          </div>
        </div>
        
        <!-- Navigation buttons -->
        <div class="swiper-button-next"></div>
        <div class="swiper-button-prev"></div>
        <div class="swiper-pagination"></div>
      </div>
    <?php else: ?>
      <!-- Dynamic Products Slider -->
      <div class="swiper featured-slider" data-aos="fade-up" data-aos-delay="200">
        <div class="swiper-wrapper">
          <?php foreach ($featured_products as $index => $product): 
            $available_count = $product['available_count'] ?? 0;
            $is_available = $available_count > 0;
            $main_image = $product['main_image'] ?? 'default-dress.jpg';
            
            // Determine badge type
            $badge_class = '';
            $badge_text = '';
            if ($index == 0 && $product['booking_count'] > 10) {
                $badge_class = 'badge-popular';
                $badge_text = 'Most Popular';
            } elseif ($index == 1 && strtotime($product['created_at']) > strtotime('-7 days')) {
                $badge_class = 'badge-new';
                $badge_text = 'New Arrival';
            } elseif ($index == 2 && $available_count <= 2) {
                $badge_class = 'badge-limited';
                $badge_text = 'Low Stock';
            }
          ?>
          
          <div class="swiper-slide">
            <div class="product-card" data-id="<?= $product['id'] ?>">
              <?php if ($badge_text): ?>
              <span class="product-badge <?= $badge_class ?>"><?= $badge_text ?></span>
              <?php endif; ?>
              
              <div class="product-image-container">
                <img src="uploads/<?= htmlspecialchars($main_image) ?>" 
                     class="product-image" 
                     alt="<?= htmlspecialchars($product['name']) ?>"
                     onerror="this.src='https://images.unsplash.com/photo-1595777457583-95e059d581b8?ixlib=rb-4.0.3&auto=format&fit=crop&w=800&q=80'">
                
                <?php if (!$is_available): ?>
                <div class="unavailable-overlay">
                  <div class="unavailable-text">
                    <i class="fas fa-clock"></i>
                    <span>Currently Unavailable</span>
                  </div>
                </div>
                <?php endif; ?>
              </div>
              
              <div class="product-content">
                <h3 class="product-title" onclick="window.location.href='detail_product.php?id=<?= $product['id'] ?>'" style="cursor: pointer;">
                  <?= htmlspecialchars($product['name']) ?>
                </h3>
                
                <p class="product-description">
                  <?= htmlspecialchars(substr($product['description'] ?? 'Beautiful traditional Ethiopian dress perfect for special occasions.', 0, 120)) ?>...
                </p>
                
                <div class="product-price">
                  <?= number_format($product['price'], 0) ?> <span class="price-unit">ETB / day</span>
                </div>
                
                <!-- Availability Indicator -->
                <div class="availability-indicator <?= $is_available ? 'available' : 'unavailable' ?>">
                  <?php if ($is_available): ?>
                    <i class="fas fa-check-circle text-success"></i>
                    <span class="ms-2">
                      <?php if ($available_count <= 2): ?>
                        Only <?= $available_count ?> left
                      <?php else: ?>
                        In Stock
                      <?php endif; ?>
                    </span>
                    <span class="badge bg-light text-dark ms-2">
                      <?= $product['booking_count'] ?? 0 ?> rentals
                    </span>
                  <?php else: ?>
                    <i class="fas fa-times-circle text-danger"></i>
                    <span class="ms-2">Out of Stock</span>
                  <?php endif; ?>
                </div>
                
                <!-- Action Button -->
                <?php if ($is_available): ?>
                <a href="renting_process.php?id=<?= $product['id'] ?>" class="btn-ethio w-100 mt-3">
                  <i class="fas fa-calendar-plus me-2"></i> Rent Now
                </a>
                <?php else: ?>
                <button class="notify-btn" data-product-id="<?= $product['id'] ?>" data-product-name="<?= htmlspecialchars($product['name']) ?>">
                  <i class="fas fa-bell me-2"></i> Notify When Available
                </button>
                <?php endif; ?>
                
                <!-- Quick Actions -->
                <div class="quick-actions mt-3">
                  <button class="btn-quick-view" data-product-id="<?= $product['id'] ?>">
                    <i class="fas fa-eye"></i> Quick View
                  </button>
                  <button class="btn-add-wishlist" data-product-id="<?= $product['id'] ?>" data-product-name="<?= htmlspecialchars($product['name']) ?>">
                    <i class="far fa-heart"></i> Wishlist
                  </button>
                </div>
              </div>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
        
        <!-- Navigation buttons -->
        <div class="swiper-button-next"></div>
        <div class="swiper-button-prev"></div>
        
        <!-- Pagination -->
        <div class="swiper-pagination"></div>
      </div>
    <?php endif; ?>
    
    <div class="text-center mt-5" data-aos="fade-up" data-aos-delay="400">
      <a href="renting.php" class="btn-ethio-outline px-5 py-3">
        View All <?= count($featured_products) ?>+ Dresses <i class="fas fa-arrow-right ms-2"></i>
      </a>
    </div>
  </div>
</section>

<!-- HOW IT WORKS SECTION -->
<section class="how-it-works-section section-padding" id="how-it-works">
  <div class="container">
    <div class="section-title" data-aos="fade-up">
      <h2>How It Works</h2>
      <p>Rent traditional Ethiopian wear in three simple, seamless steps</p>
    </div>
    
    <div class="row">
      <div class="col-lg-4" data-aos="fade-up" data-aos-delay="100">
        <div class="step-card">
          <div class="step-number">1</div>
          <h3 class="step-title">Browse & Select</h3>
          <p class="step-description">
            Explore our extensive collection of authentic traditional dresses. 
            Use our smart filters to find the perfect outfit by occasion, size, style, or price range.
          </p>
        </div>
      </div>
      
      <div class="col-lg-4" data-aos="fade-up" data-aos-delay="200">
        <div class="step-card">
          <div class="step-number">2</div>
          <h3 class="step-title">Book & Confirm</h3>
          <p class="step-description">
            Select your preferred rental dates and complete the booking process. 
            We'll confirm availability instantly and provide flexible delivery options to suit your schedule.
          </p>
        </div>
      </div>
      
      <div class="col-lg-4" data-aos="fade-up" data-aos-delay="300">
        <div class="step-card">
          <div class="step-number">3</div>
          <h3 class="step-title">Wear & Return</h3>
          <p class="step-description">
            Receive your professionally cleaned outfit, wear it with confidence and pride, 
            and simply return it after your event. Professional cleaning is included in every rental.
          </p>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- TESTIMONIALS SECTION -->
<section class="testimonials-section section-padding">
  <div class="container">
    <div class="section-title" data-aos="fade-up">
      <h2>Client Experiences</h2>
      <p>Hear from our satisfied customers who've made their special moments unforgettable</p>
    </div>
    
    <div class="row">
      <div class="col-lg-4" data-aos="fade-up" data-aos-delay="100">
        <div class="testimonial-card">
          <p class="testimonial-text">
            "The wedding dress was absolutely breathtaking! The intricate embroidery and perfect fit made me feel like royalty on my special day. Enku Design exceeded all expectations!"
          </p>
          <div class="client-info">
            <div class="client-avatar">
              <img src="images/client-1.jpg" alt="Sarah M." class="w-100 h-100 object-fit-cover">
            </div>
            <div>
              <h5 class="mb-1 fw-bold">Sarah M.</h5>
              <p class="text-muted small mb-0">Wedding Client</p>
              <div class="mt-2">
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star text-warning"></i>
              </div>
            </div>
          </div>
        </div>
      </div>
      
      <div class="col-lg-4" data-aos="fade-up" data-aos-delay="200">
        <div class="testimonial-card">
          <p class="testimonial-text">
            "I rented a Gabi for my university graduation ceremony. The quality was exceptional, delivery was punctual, and I received countless compliments on the traditional design."
          </p>
          <div class="client-info">
            <div class="client-avatar">
              <img src="images/client-2.jpg" alt="Daniel T." class="w-100 h-100 object-fit-cover">
            </div>
            <div>
              <h5 class="mb-1 fw-bold">Daniel T.</h5>
              <p class="text-muted small mb-0">Graduation Client</p>
              <div class="mt-2">
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star-half-alt text-warning"></i>
              </div>
            </div>
          </div>
        </div>
      </div>
      
      <div class="col-lg-4" data-aos="fade-up" data-aos-delay="300">
        <div class="testimonial-card">
          <p class="testimonial-text">
            "As an Ethiopian living abroad, finding authentic traditional wear for my daughter's baptism was challenging. Enku Design made it effortless and the quality was outstanding!"
          </p>
          <div class="client-info">
            <div class="client-avatar">
              <img src="images/client-3.jpg" alt="Meron A." class="w-100 h-100 object-fit-cover">
            </div>
            <div>
              <h5 class="mb-1 fw-bold">Meron A.</h5>
              <p class="text-muted small mb-0">Cultural Event</p>
              <div class="mt-2">
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star text-warning"></i>
                <i class="fas fa-star text-warning"></i>
              </div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>



<?php include("footer.php"); ?>

<!-- Scripts -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/swiper@9/swiper-bundle.min.js"></script>
<script src="https://unpkg.com/aos@next/dist/aos.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="js/index.js"></script>

</body>
</html>