<?php
    session_start();
    require_once 'koneksi.php';
    
    $query = "SELECT * FROM places ORDER BY place_id ASC LIMIT 6";
    $result = $conn->query($query);

    $query_reviews = "SELECT r.*, u.name AS user_name, p.name AS place_name FROM reviews r LEFT JOIN users u ON r.user_id = u.user_id LEFT JOIN places p ON r.place_id = p.place_id ORDER BY r.review_date DESC";
    $result_reviews = $conn->query($query_reviews);

    $query_map = "SELECT place_id, name, location, category, description, price, image_url, latitude, longitude FROM places WHERE latitude IS NOT NULL AND longitude IS NOT NULL";
    $res_map = $conn->query($query_map);

    $places_data = [];
    if ($res_map && $res_map->num_rows > 0) {
        while ($row = $res_map->fetch_assoc()) {
            $places_data[] = $row;
        }
    }

    function getValidImageUrl($url, $index = 0) {
        if (empty($url) || str_contains($url, 'example.com') || !str_starts_with($url, 'http')) {
            $fallbackImages = [
                'https://images.unsplash.com/photo-1537996194471-e657df975ab4?auto=format&fit=crop&w=600&q=80',
                'https://images.unsplash.com/photo-1516690561799-46d8f74f9abf?auto=format&fit=crop&w=600&q=80',
                'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=600&q=80',
                'https://images.unsplash.com/photo-1544644181-1484b3fdfc62?auto=format&fit=crop&w=600&q=80',
                'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=600&q=80'
            ];
            return $fallbackImages[$index % count($fallbackImages)];
        }
        return $url;
    }
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Travel & Tours - Explore Indonesia</title>
  
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Caveat:wght@600;700&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin=""/>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

  <style>
    :root {
      --teal-primary: #138896;
      --teal-dark: #0c4a54;
      --teal-darker: #08333a;
      --teal-soft: #eef7f8;
      --text-dark: #1e293b;
      --text-muted: #64748b;
    }

    body {
      font-family: 'Poppins', sans-serif;
      color: var(--text-dark);
      overflow-x: hidden;
    }

    .script-subtitle {
      font-family: 'Caveat', cursive;
      color: var(--teal-primary);
      font-size: 1.65rem;
      font-weight: 700;
      line-height: 1.2;
      margin-bottom: 0.25rem;
    }

    .top-bar {
      background-color: var(--teal-dark);
      color: rgba(255, 255, 255, 0.85);
      font-size: 0.8rem;
      padding: 8px 0;
    }
    .top-bar a {
      color: rgba(255, 255, 255, 0.85);
      text-decoration: none;
      transition: 0.2s;
    }
    .top-bar a:hover {
      color: #ffffff;
    }

    .navbar {
      background-color: #ffffff;
      box-shadow: 0 4px 20px rgba(0, 0, 0, 0.04);
      padding: 14px 0;
    }
    .navbar-brand {
      display: flex;
      align-items: center;
      gap: 10px;
      font-weight: 800;
      font-size: 1.45rem;
      color: var(--teal-dark) !important;
      line-height: 1.1;
    }
    .brand-icon {
      width: 42px;
      height: 42px;
      background: var(--teal-primary);
      color: #fff;
      border-radius: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.25rem;
    }
    .brand-sub {
      display: block;
      font-size: 0.68rem;
      font-weight: 500;
      color: var(--text-muted);
      letter-spacing: 0.5px;
    }
    .nav-link {
      font-weight: 500;
      color: var(--text-dark) !important;
      font-size: 0.92rem;
      padding: 8px 16px !important;
      transition: color 0.2s;
    }
    .nav-link:hover, .nav-link.active {
      color: var(--teal-primary) !important;
    }
    .btn-teal {
      background-color: var(--teal-primary);
      color: #ffffff;
      border: none;
      border-radius: 50px;
      padding: 10px 26px;
      font-weight: 600;
      font-size: 0.88rem;
      transition: all 0.3s ease;
    }
    .btn-teal:hover {
      background-color: var(--teal-dark);
      color: #ffffff;
      transform: translateY(-2px);
      box-shadow: 0 8px 18px rgba(19, 136, 150, 0.25);
    }
    .btn-search-trigger {
      background: var(--teal-soft);
      color: var(--teal-dark);
      border: none;
      width: 40px;
      height: 40px;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: 0.2s;
    }
    .btn-search-trigger:hover {
      background: var(--teal-primary);
      color: #fff;
    }

    .hero-section {
      position: relative;
      min-height: 600px;
      display: flex;
      align-items: center;
      background-image: linear-gradient(90deg, rgba(255,255,255,0.96) 0%, rgba(255,255,255,0.85) 45%, rgba(255,255,255,0.1) 100%),
                        url('https://images.unsplash.com/photo-1516690561799-46d8f74f9abf?auto=format&fit=crop&w=1600&q=85');
      background-size: cover;
      background-position: center right;
      padding: 80px 0;
    }
    .hero-title {
      font-size: 3.35rem;
      font-weight: 700;
      color: var(--text-dark);
      line-height: 1.18;
      margin-bottom: 1.25rem;
    }
    .hero-title span {
      color: var(--teal-primary);
    }
    .hero-desc {
      color: var(--text-muted);
      font-size: 0.98rem;
      line-height: 1.75;
      max-width: 500px;
      margin-bottom: 2rem;
    }
    .btn-watch-outline {
      border: 1.5px solid var(--teal-primary);
      color: var(--teal-primary);
      background: rgba(255,255,255,0.8);
      border-radius: 50px;
      padding: 10px 24px;
      font-weight: 600;
      font-size: 0.88rem;
      transition: 0.3s;
    }
    .btn-watch-outline:hover {
      background: var(--teal-primary);
      color: #fff;
    }

    .experiences-section {
      padding: 80px 0;
      background: linear-gradient(180deg, #ffffff 0%, var(--teal-soft) 100%);
    }
    .exp-card {
      background: #ffffff;
      border-radius: 18px;
      padding: 14px 14px 22px;
      text-align: center;
      box-shadow: 0 10px 25px rgba(12, 74, 84, 0.05);
      transition: transform 0.3s ease, box-shadow 0.3s ease;
      height: 100%;
    }
    .exp-card:hover {
      transform: translateY(-6px);
      box-shadow: 0 15px 30px rgba(19, 136, 150, 0.12);
    }
    .exp-img-wrapper {
      position: relative;
      margin-bottom: 28px;
    }
    .exp-img-wrapper img {
      width: 100%;
      height: 145px;
      object-fit: cover;
      border-radius: 14px;
    }
    .exp-icon-badge {
      width: 48px;
      height: 48px;
      background: #ffffff;
      color: var(--teal-primary);
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.15rem;
      position: absolute;
      bottom: -22px;
      left: 50%;
      transform: translateX(-50%);
      box-shadow: 0 6px 15px rgba(0, 0, 0, 0.1);
    }
    .exp-card h6 {
      font-weight: 700;
      color: var(--text-dark);
      margin-bottom: 4px;
    }
    .exp-card a {
      font-size: 0.78rem;
      color: var(--teal-primary);
      text-decoration: none;
      font-weight: 500;
    }
    .exp-card a:hover {
      text-decoration: underline;
    }

    .about-section {
      padding: 90px 0;
      background-color: #ffffff;
    }
    .story-collage {
      display: grid;
      grid-template-columns: 1.15fr 0.85fr;
      gap: 18px;
      align-items: center;
      max-width: 520px;
      margin: 0 auto;
    }
    .collage-arch {
      width: 100%;
      height: 430px;
      object-fit: cover;
      border-radius: 150px 150px 18px 18px;
      box-shadow: 0 15px 35px rgba(0, 0, 0, 0.08);
    }
    .collage-circles {
      display: flex;
      flex-direction: column;
      gap: 18px;
    }
    .collage-circle {
      width: 100%;
      aspect-ratio: 1 / 1;
      object-fit: cover;
      border-radius: 50%;
      box-shadow: 0 12px 28px rgba(0, 0, 0, 0.08);
    }
    .story-feature-icon {
      width: 48px;
      height: 48px;
      min-width: 48px;
      background-color: var(--teal-primary);
      color: #ffffff;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.1rem;
    }

    .geomap-section {
      padding: 85px 0;
      background: linear-gradient(135deg, var(--teal-darker) 0%, var(--teal-dark) 100%);
      color: #ffffff;
    }
    .map-filter-btn {
      background: rgba(255, 255, 255, 0.08);
      border: 1px solid rgba(255, 255, 255, 0.15);
      color: #ffffff;
      padding: 7px 18px;
      border-radius: 50px;
      font-size: 0.84rem;
      transition: 0.25s;
    }
    .map-filter-btn:hover, .map-filter-btn.active {
      background: var(--teal-primary);
      border-color: var(--teal-primary);
      color: #ffffff;
    }
    .dest-list-item {
      display: flex;
      align-items: center;
      gap: 12px;
      padding: 10px;
      border-radius: 12px;
      background: rgba(255, 255, 255, 0.06);
      margin-bottom: 10px;
      cursor: pointer;
      transition: 0.2s;
    }
    .dest-list-item:hover {
      background: rgba(255, 255, 255, 0.14);
    }
    .dest-list-img {
      width: 52px;
      height: 52px;
      border-radius: 10px;
      object-fit: cover;
    }

    .destinations-section {
      padding: 85px 0;
      background-color: var(--teal-soft);
    }
    .dest-card {
      background: #ffffff;
      border-radius: 18px;
      overflow: hidden;
      box-shadow: 0 10px 25px rgba(0, 0, 0, 0.05);
      transition: 0.3s;
      height: 100%;
      display: flex;
      flex-direction: column;
    }
    .dest-card:hover {
      transform: translateY(-6px);
      box-shadow: 0 15px 35px rgba(19, 136, 150, 0.14);
    }
    .dest-img-wrap img {
      width: 100%;
      height: 220px;
      object-fit: cover;
    }
    .dest-body {
      padding: 20px;
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 14px;
      flex-grow: 1;
    }
    .dest-title {
      font-weight: 700;
      font-size: 1.05rem;
      color: var(--text-dark);
      margin-bottom: 4px;
    }
    .dest-sub {
      font-size: 0.83rem;
      color: var(--text-muted);
      display: -webkit-box;
      -webkit-line-clamp: 2;
      -webkit-box-orient: vertical;
      overflow: hidden;
    }
    .btn-arrow {
      width: 42px;
      height: 42px;
      min-width: 42px;
      border-radius: 50%;
      background: var(--teal-soft);
      color: var(--teal-primary);
      display: flex;
      align-items: center;
      justify-content: center;
      transition: 0.25s;
    }
    .dest-card:hover .btn-arrow {
      background: var(--teal-primary);
      color: #ffffff;
    }

    .footer-section {
      background-color: var(--teal-darker);
      color: rgba(255, 255, 255, 0.75);
      padding: 70px 0 30px;
    }
    .footer-heading {
      color: #ffffff;
      font-weight: 700;
      font-size: 1.05rem;
      margin-bottom: 20px;
    }
    .footer-links {
      list-style: none;
      padding: 0;
    }
    .footer-links li {
      margin-bottom: 10px;
    }
    .footer-links a {
      color: rgba(255, 255, 255, 0.75);
      text-decoration: none;
      font-size: 0.88rem;
      transition: 0.2s;
    }
    .footer-links a:hover {
      color: #ffffff;
      padding-left: 4px;
    }
    .social-icon-btn {
      width: 36px;
      height: 36px;
      border-radius: 50%;
      background: rgba(255, 255, 255, 0.1);
      color: #ffffff;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      text-decoration: none;
      transition: 0.25s;
    }
    .social-icon-btn:hover {
      background: var(--teal-primary);
      color: #ffffff;
    }
    .contact-info-item {
      display: flex;
      gap: 12px;
      margin-bottom: 12px;
      font-size: 0.88rem;
    }
    .contact-info-item i {
      color: var(--teal-primary);
      margin-top: 4px;
    }
    .footer-bottom {
      border-top: 1px solid rgba(255, 255, 255, 0.1);
      margin-top: 40px;
      padding-top: 20px;
      font-size: 0.83rem;
    }
    .footer-bottom-links a {
      color: rgba(255, 255, 255, 0.7);
      text-decoration: none;
      margin-left: 18px;
    }
    .btn-back-to-top {
      position: fixed;
      bottom: 25px;
      right: 25px;
      width: 44px;
      height: 44px;
      border-radius: 50%;
      background: var(--teal-primary);
      color: #fff;
      border: none;
      box-shadow: 0 6px 15px rgba(0, 0, 0, 0.2);
      z-index: 999;
    }

    @media (max-width: 991.98px) {
      .hero-section {
        background-image: linear-gradient(180deg, rgba(255,255,255,0.94) 0%, rgba(255,255,255,0.88) 100%),
                          url('https://images.unsplash.com/photo-1516690561799-46d8f74f9abf?auto=format&fit=crop&w=1200&q=80');
        text-align: center;
        padding: 60px 0;
      }
      .hero-title {
        font-size: 2.4rem;
      }
      .hero-desc {
        margin-left: auto;
        margin-right: auto;
      }
    }
  </style>
</head>
<body>

  <div class="top-bar d-none d-md-block">
    <div class="container d-flex justify-content-between align-items-center">
      <div class="d-flex align-items-center gap-4">
        <span><i class="fa-solid fa-location-dot me-1"></i> 123 Ocean Drive, Seminyak, Bali</span>
        <span class="opacity-50">|</span>
        <span><i class="fa-regular fa-clock me-1"></i> Mon - Sat: 08:00 AM - 08:00 PM</span>
      </div>
      <div class="d-flex align-items-center gap-3">
        <a href="#contact">Support</a>
        <span class="opacity-50">|</span>
        <a href="#reviews">Reviews</a>
      </div>
    </div>
  </div>

  <nav class="navbar navbar-expand-lg sticky-top">
    <div class="container">
      <a class="navbar-brand" href="#">
        <div class="brand-icon">
          <i class="fa-solid fa-compass"></i>
        </div>
        <div>
          <span>Travel</span>
          <span class="brand-sub">Explore & Tours</span>
        </div>
      </a>
      
      <button class="navbar-toggler border-0 shadow-none p-1" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
        <span class="navbar-toggler-icon"></span>
      </button>

      <div class="collapse navbar-collapse" id="navbarNav">
        <ul class="navbar-nav mx-auto">
          <li class="nav-item"><a class="nav-link active" href="#">Home</a></li>
          <li class="nav-item"><a class="nav-link" href="#geomap">Interactive Map</a></li>
          <li class="nav-item"><a class="nav-link" href="#about">About Us</a></li>
          <li class="nav-item"><a class="nav-link" href="#destinations">Destinations</a></li>
          <li class="nav-item"><a class="nav-link" href="#contact">Contact</a></li>
        </ul>

        <div class="d-flex align-items-center gap-2 mt-3 mt-lg-0">
          <button class="btn-search-trigger" data-bs-toggle="modal" data-bs-target="#searchModal" title="Search">
            <i class="fa-solid fa-magnifying-glass"></i>
          </button>

          <?php if (isset($_SESSION['user_id'])): ?>
            <div class="dropdown">
              <button class="btn btn-teal dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fa-solid fa-user me-1"></i> <?= htmlspecialchars($_SESSION['name']); ?>
              </button>
              <ul class="dropdown-menu dropdown-menu-end shadow border-0 rounded-3 mt-2">
                <li><a class="dropdown-item text-primary small" href="index2.php"><i class="fa-solid fa-door-open me-2"></i>Dashboard</a></li>
                <li><a class="dropdown-item text-danger small" href="logout.php"><i class="fa-solid fa-right-from-bracket me-2"></i>Logout</a></li>
              </ul>
            </div>
          <?php else: ?>
            <a href="login.php" class="btn btn-teal text-decoration-none">
              Plan Your Trip
            </a>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </nav>

  <header class="hero-section">
    <div class="container">
      <div class="row align-items-center">
        <div class="col-lg-7 col-xl-6">
          <div class="script-subtitle">Explore, Dream, Discover</div>
          <h1 class="hero-title">
            Discover Indonesia, Create <span>Lasting Memories</span>
          </h1>
          <p class="hero-desc">
            Let us take you to the most beautiful islands in Indonesia. Explore rich cultures, pristine beaches, and experience unforgettable tropical adventures.
          </p>
          <div class="d-flex flex-wrap justify-content-center justify-content-lg-start gap-3">
            <a href="#geomap" class="btn btn-teal text-decoration-none">
              Explore Map
            </a>
            <button class="btn btn-watch-outline" data-bs-toggle="modal" data-bs-target="#videoModal">
              <i class="fa-solid fa-circle-play me-1"></i> Watch Video
            </button>
          </div>
        </div>
      </div>
    </div>
  </header>

  <section class="experiences-section">
    <div class="container">
      <div class="text-center mb-5">
        <div class="script-subtitle">Wonderful Place For You</div>
        <h2 class="fw-bold text-dark">Explore Popular Travel Experiences</h2>
      </div>

      <div class="row g-4 row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-5 justify-content-center">
        <div class="col">
          <div class="exp-card">
            <div class="exp-img-wrapper">
              <img src="https://images.unsplash.com/photo-1544551763-46a013bb70d5?auto=format&fit=crop&w=500&q=80" alt="Cruises">
              <div class="exp-icon-badge"><i class="fa-solid fa-ship"></i></div>
            </div>
            <h6>Cruises</h6>
            <a href="#destinations">Read More</a>
          </div>
        </div>
        <div class="col">
          <div class="exp-card">
            <div class="exp-img-wrapper">
              <img src="https://images.unsplash.com/photo-1551632811-561732d1e306?auto=format&fit=crop&w=500&q=80" alt="Walking">
              <div class="exp-icon-badge"><i class="fa-solid fa-person-hiking"></i></div>
            </div>
            <h6>Walking</h6>
            <a href="#destinations">Read More</a>
          </div>
        </div>
        <div class="col">
          <div class="exp-card">
            <div class="exp-img-wrapper">
              <img src="https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=500&q=80" alt="Wildlife">
              <div class="exp-icon-badge"><i class="fa-solid fa-paw"></i></div>
            </div>
            <h6>Wildlife</h6>
            <a href="#destinations">Read More</a>
          </div>
        </div>
        <div class="col">
          <div class="exp-card">
            <div class="exp-img-wrapper">
              <img src="https://images.unsplash.com/photo-1544644181-1484b3fdfc62?auto=format&fit=crop&w=500&q=80" alt="Marine & Diving">
              <div class="exp-icon-badge"><i class="fa-solid fa-water"></i></div>
            </div>
            <h6>Marine Tour</h6>
            <a href="#destinations">Read More</a>
          </div>
        </div>
        <div class="col">
          <div class="exp-card">
            <div class="exp-img-wrapper">
              <img src="https://images.unsplash.com/photo-1537996194471-e657df975ab4?auto=format&fit=crop&w=500&q=80" alt="Islands">
              <div class="exp-icon-badge"><i class="fa-solid fa-umbrella-beach"></i></div>
            </div>
            <h6>Islands</h6>
            <a href="#destinations">Read More</a>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="about-section" id="about">
    <div class="container">
      <div class="row align-items-center g-5">
        <div class="col-lg-6">
          <div class="story-collage">
            <div>
              <img src="https://images.unsplash.com/photo-1516690561799-46d8f74f9abf?auto=format&fit=crop&w=700&q=80" alt="Raja Ampat View" class="collage-arch">
            </div>
            <div class="collage-circles">
              <img src="https://images.unsplash.com/photo-1537996194471-e657df975ab4?auto=format&fit=crop&w=500&q=80" alt="Bali Traveler" class="collage-circle">
              <img src="https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=500&q=80" alt="Beach Adventure" class="collage-circle">
            </div>
          </div>
        </div>

        <div class="col-lg-6">
          <div class="script-subtitle">About Us</div>
          <h2 class="fw-bold text-dark display-6 mb-3">
            Begin Your Travel Story with Us
          </h2>
          <p class="text-muted mb-4" style="line-height: 1.75; font-size: 0.94rem;">
            Indonesia is a tropical paradise known for its stunning beaches, rich culture, and breathtaking landscapes. From the vibrant beach clubs of Bali to the serene islands of Raja Ampat, we craft the perfect blend of adventure, relaxation, and unforgettable experiences.
          </p>

          <div class="d-flex align-items-start gap-3 mb-3">
            <div class="story-feature-icon">
              <i class="fa-solid fa-compass"></i>
            </div>
            <div>
              <h6 class="fw-bold mb-1 text-dark">Exclusive Trip</h6>
              <p class="text-muted small mb-0">Curated island-hopping routes and hidden gems tailored to your personal travel style.</p>
            </div>
          </div>

          <div class="d-flex align-items-start gap-3 mb-4">
            <div class="story-feature-icon">
              <i class="fa-solid fa-user-tie"></i>
            </div>
            <div>
              <h6 class="fw-bold mb-1 text-dark">Professional Guide</h6>
              <p class="text-muted small mb-0">Experienced local experts ready to ensure a safe, seamless, and authentic journey.</p>
            </div>
          </div>

          <a href="#destinations" class="btn btn-teal text-decoration-none">
            Discover Our Story
          </a>
        </div>
      </div>
    </div>
  </section>

  <section class="geomap-section" id="geomap">
    <div class="container">
      <div class="text-center mb-4">
        <div class="script-subtitle" style="color: #67e8f9;">Geographic Explorer</div>
        <h2 class="display-6 fw-bold text-white mb-2">Interactive Map of Indonesia</h2>
        <p class="text-light opacity-75 mx-auto fs-6" style="max-width: 600px;">
          Explore the beauty of Indonesia's best islands interactively. Click the filter button or location marker to see an overview of the destination.
        </p>
      </div>

      <div class="d-flex flex-wrap justify-content-center gap-2 mb-4" id="mapFilters">
        <button class="map-filter-btn active" onclick="flyToLocation('indonesia', this)">
          <i class="fa-solid fa-globe me-1"></i> Semua Lokasi
        </button>
        <?php foreach (array_slice($places_data, 0, 8) as $p): ?>
          <button class="map-filter-btn" onclick="flyToLocation('<?= htmlspecialchars($p['name']); ?>', this)">
            <?= htmlspecialchars($p['location']); ?>
          </button>
        <?php endforeach; ?>
      </div>

      <div class="row g-4 align-items-stretch">
        <div class="col-lg-8">
          <div class="geomap-container h-100" style="min-height: 680px; border-radius: 20px; overflow: hidden; border: 1px solid rgba(255,255,255,0.15);">
            <div id="map" style="height: 100%; min-height: 680px; width: 100%;"></div>
          </div>
        </div>

        <div class="col-lg-4">
          <div class="h-100 d-flex flex-column justify-content-between p-3 rounded-4" style="background: rgba(255, 255, 255, 0.06); border: 1px solid rgba(255,255,255,0.12);">
            
            <div class="p-3 rounded-3 mb-3" style="background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255,255,255,0.1);">
              <div class="fw-bold text-white small mb-2"><i class="fa-solid fa-route text-info me-2"></i>Cari Rute Perjalanan</div>
              
              <div class="mb-2">
                <input type="text" id="originInput" class="form-control form-control-sm bg-dark text-white border-secondary" placeholder="Mau darimana? (cth: Jakarta)" value="Jakarta">
              </div>
              <div class="mb-2">
                <input type="text" id="destInput" class="form-control form-control-sm bg-dark text-white border-secondary" placeholder="Destinasi (cth: Bandung)" value="<?= !empty($places_data[0]['name']) ? htmlspecialchars($places_data[0]['name']) : 'Surabaya'; ?>">
              </div>

              <div class="d-flex justify-content-between gap-1 mb-2">
                <button type="button" class="btn btn-sm btn-outline-light flex-fill mode-btn active" onclick="selectTransportMode('driving', this)">
                  <i class="fa-solid fa-car"></i><br><span style="font-size:0.65rem;">Mobil</span>
                </button>
                <button type="button" class="btn btn-sm btn-outline-light flex-fill mode-btn" onclick="selectTransportMode('bike', this)">
                  <i class="fa-solid fa-motorcycle"></i><br><span style="font-size:0.65rem;">Motor</span>
                </button>
                <button type="button" class="btn btn-sm btn-outline-light flex-fill mode-btn" onclick="selectTransportMode('plane', this)">
                  <i class="fa-solid fa-plane"></i><br><span style="font-size:0.65rem;">Pesawat</span>
                </button>
                <button type="button" class="btn btn-sm btn-outline-light flex-fill mode-btn" onclick="selectTransportMode('foot', this)">
                  <i class="fa-solid fa-person-walking"></i><br><span style="font-size:0.65rem;">Jalan</span>
                </button>
              </div>

              <button class="btn btn-teal btn-sm w-100 fw-semibold" onclick="searchAndDrawRoute()">
                <i class="fa-solid fa-magnifying-glass-location me-1"></i> Temukan Rute Jalan
              </button>

              <div id="routeInfoBox" class="mt-2 p-2 rounded bg-dark text-light small d-none">
                <div class="d-flex justify-content-between align-items-center border-bottom border-secondary pb-1 mb-2">
                  <span id="routeDist" class="fw-bold text-info fs-6">0 km</span>
                  <span id="routeTime" class="badge bg-warning text-dark fw-bold">0 menit</span>
                </div>
                <div id="routeInstructions" style="max-height: 180px; overflow-y: auto; font-size: 0.75rem;" class="text-light pe-1">
                </div>
              </div>
            </div>

            <div>
              <div class="d-flex align-items-center justify-content-between mb-2 px-1">
                <span class="fw-bold text-white small"><i class="fa-solid fa-fire text-warning me-2"></i>Top Destinations</span>
                <span class="badge rounded-pill" style="background-color: var(--teal-primary);"><?= count(array_slice($places_data, 0, 4)); ?> Spots</span>
              </div>
              
              <div class="dest-list-group">
                <?php 
                  $top_spots = array_slice($places_data, 0, 4);
                  if (!empty($top_spots)):
                    foreach ($top_spots as $idx => $spot): 
                      $img = getValidImageUrl($spot['image_url'], $idx);
                ?>
                  <div class="dest-list-item" onclick="quickRoute('Jakarta', '<?= addslashes(htmlspecialchars($spot['name'])); ?>')">
                    <img src="<?= htmlspecialchars($img); ?>" class="dest-list-img" alt="<?= htmlspecialchars($spot['name']); ?>" onerror="this.src='https://images.unsplash.com/photo-1537996194471-e657df975ab4?auto=format&fit=crop&w=150&q=80'">
                    <div class="flex-grow-1">
                      <div class="fw-bold text-white small mb-1"><?= htmlspecialchars($spot['name']); ?></div>
                      <div class="text-white-50" style="font-size:0.75rem;"><i class="fa-solid fa-star text-warning me-1"></i>4.9 • <?= htmlspecialchars($spot['category'] ?? 'Wisata'); ?></div>
                    </div>
                    <i class="fa-solid fa-location-arrow text-info"></i>
                  </div>
                <?php 
                    endforeach; 
                  endif;
                ?>
              </div>
            </div>

            <a href="index2.php" class="text-decoration-none">
              <button type="button" class="btn btn-teal w-100 mt-3 py-2 fw-semibold" data-bs-toggle="modal" data-bs-target="#planModal">
                <i class="fa-solid fa-paper-plane me-1"></i> Plan Tour to Marker
              </button>
            </a>
          </div>
        </div>
      </div>
    </div>
  </section>

  <section class="destinations-section" id="destinations">
    <div class="container">
      <div class="text-center mb-5">
        <div class="script-subtitle">Explore Indonesia</div>
        <h2 class="fw-bold text-dark display-6">Explore Indonesian Islands</h2>
      </div>

      <div class="row g-4">
        <?php if ($result && $result->num_rows > 0): ?>
          <?php $idx = 0; while ($row = $result->fetch_assoc()): ?>
            <?php 
              $imageSrc = getValidImageUrl($row['image_url'], $idx++);
            ?>
            <div class="col-md-6 col-lg-4">
              <div class="dest-card">
                <div class="dest-img-wrap">
                  <img src="<?= $imageSrc; ?>" alt="<?= htmlspecialchars($row['name']); ?>" onerror="this.src='https://images.unsplash.com/photo-1537996194471-e657df975ab4?auto=format&fit=crop&w=600&q=80'">
                </div>
                <div class="dest-body">
                  <div>
                    <div class="dest-title">
                      <i class="fa-solid fa-location-dot me-1" style="color: var(--teal-primary);"></i> <?= htmlspecialchars($row['name']); ?>
                    </div>
                    <div class="dest-sub"><?= htmlspecialchars($row['description']); ?></div>
                  </div>
                  <a href="booking.php?place_id=<?= $row['place_id']; ?>" class="btn-arrow text-decoration-none">
                    <i class="fa-solid fa-arrow-right"></i>
                  </a>
                </div>
              </div>
            </div>
          <?php endwhile; ?>
        <?php else: ?>
          <div class="col-12 text-center text-muted">
            <p>Belum ada destinasi yang tersedia saat ini.</p>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <section class="py-5 bg-white" id="reviews">
    <div class="container py-4">
      <div class="text-center mb-5">
        <div class="script-subtitle">Testimonials</div>
        <h2 class="fw-bold text-dark display-6">What Our Travelers Say</h2>
      </div>

      <?php if ($result_reviews && $result_reviews->num_rows > 0): ?>
        <?php 
          $all_reviews = [];
          while ($rev = $result_reviews->fetch_assoc()) {
              $all_reviews[] = $rev;
          }
          $review_chunks = array_chunk($all_reviews, 3);
        ?>

        <div id="reviewsCarousel" class="carousel slide" data-bs-ride="carousel" data-bs-interval="4000">
          <div class="carousel-inner">
            <?php foreach ($review_chunks as $slideIndex => $chunk): ?>
              <div class="carousel-item <?= $slideIndex === 0 ? 'active' : ''; ?>">
                <div class="row g-4 justify-content-center">
                  <?php foreach ($chunk as $cardIndex => $review): ?>
                    <div class="col-md-6 col-lg-4 <?= $cardIndex === 2 ? 'd-none d-lg-block' : ''; ?>">
                      <div class="p-4 rounded-4 h-100 border-0 shadow-sm d-flex flex-column justify-content-between" style="background-color: var(--teal-soft);">
                        <div>
                          <div class="d-flex align-items-center justify-content-between mb-3">
                            <div class="text-warning small">
                              <?php 
                                $ratingScore = (int)$review['rating'];
                                for ($star = 1; $star <= 5; $star++): 
                              ?>
                                <i class="fa-<?= $star <= $ratingScore ? 'solid' : 'regular'; ?> fa-star"></i>
                              <?php endfor; ?>
                            </div>
                            <i class="fa-solid fa-quote-right opacity-25 fs-4" style="color: var(--teal-primary);"></i>
                          </div>
                          <p class="text-muted small mb-4" style="line-height: 1.65;">
                            "<?= htmlspecialchars($review['comment']); ?>"
                          </p>
                        </div>
                        <div class="pt-3 border-top border-secondary-subtle">
                          <div class="fw-bold text-dark small"><?= htmlspecialchars($review['user_name'] ?? 'Wisatawan'); ?></div>
                          <div class="small fw-medium" style="font-size: 0.78rem; color: var(--teal-primary);"><?= htmlspecialchars($review['place_name'] ?? 'Destinasi Wisata'); ?></div>
                        </div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="d-flex justify-content-center gap-2 mt-4">
            <button class="btn btn-outline-secondary rounded-circle px-3 py-2" type="button" data-bs-target="#reviewsCarousel" data-bs-slide="prev">
              <i class="fa-solid fa-arrow-left"></i>
            </button>
            <button class="btn btn-outline-secondary rounded-circle px-3 py-2" type="button" data-bs-target="#reviewsCarousel" data-bs-slide="next">
              <i class="fa-solid fa-arrow-right"></i>
            </button>
          </div>
        </div>
      <?php else: ?>
        <div class="col-12 text-center text-muted">
          <p>Belum ada ulasan dari wisatawan saat ini.</p>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <footer class="footer-section" id="contact">
    <div class="container">
      <div class="row g-4">
        <div class="col-lg-4 col-md-6 mb-4 mb-lg-0">
          <div class="d-flex align-items-center gap-2 mb-3">
            <div class="brand-icon">
              <i class="fa-solid fa-compass"></i>
            </div>
            <div>
              <span class="text-white fw-bold fs-4">Travel</span>
              <span class="brand-sub text-white-50">Explore & Tours</span>
            </div>
          </div>
          <p class="small mb-4" style="line-height: 1.7;">
            Travel Explore & Tours is your premier gateway to unforgettable journeys across Indonesia. We craft personalized travel experiences, island hopping, and cultural tours.
          </p>

          <div class="d-flex gap-2">
            <a href="#" class="social-icon-btn" title="Facebook"><i class="fa-brands fa-facebook-f"></i></a>
            <a href="#" class="social-icon-btn" title="Instagram"><i class="fa-brands fa-instagram"></i></a>
            <a href="#" class="social-icon-btn" title="Twitter / X"><i class="fa-brands fa-x-twitter"></i></a>
            <a href="#" class="social-icon-btn" title="YouTube"><i class="fa-brands fa-youtube"></i></a>
            <a href="#" class="social-icon-btn" title="LinkedIn"><i class="fa-brands fa-linkedin-in"></i></a>
          </div>
        </div>

        <div class="col-lg-2 col-md-6 mb-4 mb-lg-0 ps-lg-4">
          <h5 class="footer-heading">Quick Links</h5>
          <ul class="footer-links">
            <li><a href="#"><i class="fa-solid fa-chevron-right me-1 small text-info"></i> Home</a></li>
            <li><a href="#geomap"><i class="fa-solid fa-chevron-right me-1 small text-info"></i> Interactive Map</a></li>
            <li><a href="#about"><i class="fa-solid fa-chevron-right me-1 small text-info"></i> About Us</a></li>
            <li><a href="#destinations"><i class="fa-solid fa-chevron-right me-1 small text-info"></i> Destinations</a></li>
            <li><a href="#contact"><i class="fa-solid fa-chevron-right me-1 small text-info"></i> Contact Us</a></li>
          </ul>
        </div>

        <div class="col-lg-3 col-md-6 mb-4 mb-lg-0 ps-lg-4">
          <h5 class="footer-heading">Top Destinations</h5>
          <ul class="footer-links">
            <?php foreach (array_slice($places_data, 0, 6) as $p): ?>
              <li><a href="#geomap" onclick="flyToLocation('<?= addslashes(htmlspecialchars($p['name'])); ?>')"><i class="fa-solid fa-location-dot me-1 text-info"></i> <?= htmlspecialchars($p['name']); ?></a></li>
            <?php endforeach; ?>
          </ul>
        </div>

        <div class="col-lg-3 col-md-6">
          <h5 class="footer-heading">Contact Info</h5>
          <div class="contact-info-item">
            <i class="fa-solid fa-location-dot"></i>
            <span>123 Ocean Drive, Seminyak, Bali, Indonesia 80361</span>
          </div>
          <div class="contact-info-item">
            <i class="fa-solid fa-phone"></i>
            <span>+62 (123) 333-7483 / +62 812-3456-7890</span>
          </div>
          <div class="contact-info-item">
            <i class="fa-solid fa-envelope"></i>
            <span>travel@explore-tours.com</span>
          </div>
          <div class="contact-info-item">
            <i class="fa-solid fa-clock"></i>
            <span>Mon - Sat: 08:00 AM - 08:00 PM</span>
          </div>
        </div>
      </div>

      <div class="footer-bottom d-flex flex-column flex-md-row justify-content-between align-items-center">
        <p class="mb-2 mb-md-0">
          &copy; 2026 <strong>Travel & Tours</strong>. All Rights Reserved.
        </p>
        <div class="footer-bottom-links">
          <a href="#">Privacy Policy</a>
          <a href="#">Terms of Service</a>
          <a href="#">Cookie Policy</a>
        </div>
      </div>
    </div>
  </footer>

  <button id="backToTopBtn" class="btn-back-to-top" title="Back to Top" onclick="window.scrollTo({top: 0, behavior: 'smooth'})">
    <i class="fa-solid fa-arrow-up"></i>
  </button>

  <div class="modal fade" id="videoModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
      <div class="modal-content bg-dark border-0 rounded-4">
        <div class="modal-header border-0 pb-0">
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body p-4 text-center">
          <div class="ratio ratio-16x9 rounded-3 overflow-hidden">
            <iframe width="560" height="315" src="https://www.youtube.com/embed/aS3WnpuyI-A?si=ZtcExAKTs92TIFbq" title="YouTube video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="planModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 rounded-4 p-3">
        <div class="modal-header border-0">
          <h5 class="modal-title fw-bold text-dark">Plan Your Vacation</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body">
          <form id="tripForm" onsubmit="handleTripSubmit(event)">
            <div class="mb-3">
              <label class="form-label small fw-semibold text-muted">Select Destination</label>
              <select class="form-select rounded-3 py-2" id="modalDestSelect">
                <?php foreach ($places_data as $p): ?>
                  <option value="<?= htmlspecialchars($p['name']); ?>"><?= htmlspecialchars($p['name']); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="row g-2 mb-3">
              <div class="col-6">
                <label class="form-label small fw-semibold text-muted">Travel Date</label>
                <input type="date" class="form-control rounded-3 py-2" required>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold text-muted">Travelers</label>
                <input type="number" class="form-control rounded-3 py-2" value="2" min="1" max="20" required>
              </div>
            </div>
            <div class="mb-3">
              <label class="form-label small fw-semibold text-muted">Your Email</label>
              <input type="email" class="form-control rounded-3 py-2" placeholder="name@example.com" required>
            </div>
            <button type="submit" class="btn btn-teal w-100 py-2 mt-2">Find Best Offers</button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <div class="modal fade" id="searchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content border-0 rounded-4 p-3">
        <div class="modal-body">
          <div class="input-group">
            <span class="input-group-text bg-white border-0 fs-5"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
            <input type="text" class="form-control border-0 shadow-none fs-5" placeholder="Search Indonesian islands, tours, packages...">
            <button class="btn btn-teal px-4" data-bs-dismiss="modal">Search</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  
  <script>
    const dbPlaces = <?= json_encode($places_data); ?>;
  </script>
  <script src="js/leaflet.js?v=<?= time(); ?>"></script>

</body>
</html>