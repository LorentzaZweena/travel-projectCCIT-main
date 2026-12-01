<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

require_once 'koneksi.php';

$user_id = (int)$_SESSION['user_id'];

$query_user = "SELECT * FROM users WHERE user_id = $user_id LIMIT 1";
$res_user = $conn->query($query_user);
$user = ($res_user && $res_user->num_rows > 0) ? $res_user->fetch_assoc() : ['name' => 'Traveler', 'email' => '', 'address' => 'Indonesia'];

$search_location = trim($_GET['where'] ?? '');
$search_date     = trim($_GET['date'] ?? '');

if (!empty($search_location)) {
    $safe_loc = $conn->real_escape_string($search_location);
    $query_places = "SELECT * FROM places WHERE location LIKE '%$safe_loc%' OR name LIKE '%$safe_loc%' ORDER BY place_id ASC";
} else {
    $query_places = "SELECT * FROM places ORDER BY place_id ASC";
}
$res_places = $conn->query($query_places);

$fallback_images = [
    'https://images.unsplash.com/photo-1537996194471-e657df975ab4?auto=format&fit=crop&w=700&q=80',
    'https://images.unsplash.com/photo-1516690561799-46d8f74f9abf?auto=format&fit=crop&w=700&q=80',
    'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=700&q=80',
    'https://images.unsplash.com/photo-1544644181-1484b3fdfc62?auto=format&fit=crop&w=700&q=80',
    'https://images.unsplash.com/photo-1507525428034-b723cf961d3e?auto=format&fit=crop&w=700&q=80',
    'https://images.unsplash.com/photo-1564507592333-c60657eea523?auto=format&fit=crop&w=700&q=80'
];

$places_list = [];
if ($res_places && $res_places->num_rows > 0) {
    $idx = 0;
    while ($row = $res_places->fetch_assoc()) {
        $img = (!empty($row['image_url']) && strpos($row['image_url'], 'example.com') === false)
               ? $row['image_url']
               : $fallback_images[$idx % count($fallback_images)];
        $row['valid_img'] = $img;
        $row['gallery_2'] = $fallback_images[($idx + 1) % count($fallback_images)];
        $row['gallery_3'] = $fallback_images[($idx + 2) % count($fallback_images)];
        $places_list[] = $row;
        $idx++;
    }
}

$query_bookings = "SELECT b.booking_id, b.booking_date, b.trip_type, b.status, 
                          p.name AS place_name, p.location, p.price 
                   FROM bookings b 
                   LEFT JOIN tripdetailspergi t ON b.booking_id = t.booking_id 
                   LEFT JOIN places p ON t.destination_id = p.place_id 
                   WHERE b.user_id = $user_id 
                   ORDER BY b.booking_id DESC LIMIT 6";
$res_bookings = $conn->query($query_bookings);
$bookings_list = [];
if ($res_bookings && $res_bookings->num_rows > 0) {
    while ($b = $res_bookings->fetch_assoc()) {
        $bookings_list[] = $b;
    }
}

$query_reviews = "SELECT r.*, u.name AS user_name, p.name AS place_name, p.location, p.price 
                  FROM reviews r 
                  JOIN users u ON r.user_id = u.user_id 
                  JOIN places p ON r.place_id = p.place_id 
                  ORDER BY r.review_date DESC LIMIT 6";
$res_reviews = $conn->query($query_reviews);
$reviews_list = [];
if ($res_reviews && $res_reviews->num_rows > 0) {
    while ($r = $res_reviews->fetch_assoc()) {
        $reviews_list[] = $r;
    }
}

$query_card = "SELECT c.* FROM cards c 
               JOIN payments p ON c.payment_id = p.payment_id 
               JOIN transactions t ON p.transaction_id = t.transaction_id 
               JOIN bookings b ON t.booking_id = b.booking_id 
               WHERE b.user_id = $user_id LIMIT 1";
$res_card = $conn->query($query_card);
$user_card = ($res_card && $res_card->num_rows > 0) ? $res_card->fetch_assoc() : null;
$raw_card_number = $user_card['card_number'] ?? '4532750012340001';
$formatted_card_number = implode(' ', str_split($raw_card_number, 4));

$first_place = $places_list[0] ?? [
    'place_id' => 1,
    'name' => 'Monas Jakarta',
    'location' => 'Jakarta',
    'category' => 'Wisata Alam',
    'description' => 'Nikmati keindahan tempat wisata dengan pemandangan menakjubkan di jantung ibu kota.',
    'price' => '175000',
    'latitude' => -6.175392,
    'longitude' => 106.827153,
    'valid_img' => $fallback_images[0],
    'gallery_2' => $fallback_images[1],
    'gallery_3' => $fallback_images[2]
];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Travel Explore & Tours</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin=""/>

    <style>
        :root {
            --primary-blue: #2b82f6;
            --primary-blue-hover: #1d6ce0;
            --primary-soft: #eef5ff;
            --bg-outer: #eef2f6;
            --bg-center: #f8fafc;
            --text-dark: #1e293b;
            --text-muted: #94a3b8;
            --border-light: #e2e8f0;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background-color: var(--bg-outer);
            color: var(--text-dark);
            min-height: 100vh;
        }

        /* Main Shell */
        .app-shell {
            background-color: #ffffff;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        @media (min-width: 992px) {
            .app-shell {
                flex-direction: row;
            }
        }

        .left-sidebar {
            width: 100%;
            background-color: #ffffff;
            border-bottom: 1px solid var(--border-light);
            padding: 20px 22px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        @media (min-width: 992px) {
            .left-sidebar {
                width: 245px;
                min-width: 245px;
                border-bottom: none;
                border-right: 1px solid var(--border-light);
                padding: 28px 22px;
                position: sticky;
                top: 0;
                height: 100vh;
            }
        }

        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--text-dark);
            font-weight: 800;
            font-size: 1.35rem;
            margin-bottom: 28px;
        }

        .brand-badge {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: var(--primary-blue);
            color: #ffffff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
        }

        .sidebar-nav {
            display: flex;
            flex-direction: row;
            gap: 6px;
            overflow-x: auto;
        }

        @media (min-width: 992px) {
            .sidebar-nav {
                flex-direction: column;
                gap: 6px;
                overflow-x: visible;
            }
        }

        .nav-item-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 11px 14px;
            border-radius: 12px;
            color: #64748b;
            font-weight: 600;
            font-size: 0.88rem;
            text-decoration: none;
            white-space: nowrap;
            transition: all 0.2s;
        }

        .nav-item-link i {
            font-size: 1.05rem;
        }

        .nav-item-link:hover {
            background-color: #f1f5f9;
            color: var(--text-dark);
        }

        .nav-item-link.active {
            background-color: var(--primary-soft);
            color: var(--primary-blue);
        }

        .promo-widget {
            background-color: #f1f5f9;
            border-radius: 18px;
            padding: 16px;
            margin-top: auto;
            margin-bottom: 18px;
            display: none;
        }

        @media (min-width: 992px) {
            .promo-widget {
                display: block;
            }
        }

        .promo-widget h6 {
            font-weight: 800;
            font-size: 0.92rem;
            color: var(--text-dark);
            margin-bottom: 4px;
        }

        .promo-widget p {
            font-size: 0.72rem;
            color: #64748b;
            line-height: 1.4;
            margin-bottom: 12px;
        }

        .promo-widget img {
            width: 100%;
            height: 85px;
            object-fit: cover;
            border-radius: 12px;
        }

        .logout-link {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #64748b;
            font-weight: 600;
            font-size: 0.88rem;
            text-decoration: none;
            padding: 8px 14px;
            border-radius: 10px;
            transition: 0.2s;
        }

        .logout-link:hover {
            color: #ef4444;
            background-color: #fef2f2;
        }

        /* 2. CENTER WORKSPACE */
        .center-workspace {
            flex: 1;
            background-color: var(--bg-center);
            padding: 28px 28px;
            overflow-y: auto;
        }

        .page-heading {
            font-size: 1.45rem;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 20px;
        }

        .search-filter-card {
            background-color: #ffffff;
            border-radius: 16px;
            padding: 14px 18px;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.03);
            margin-bottom: 26px;
        }

        .filter-label {
            font-size: 0.78rem;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 6px;
            display: block;
        }

        .filter-input-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 8px 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .filter-input-box input {
            border: none;
            background: transparent;
            font-size: 0.84rem;
            color: var(--text-dark);
            width: 100%;
            outline: none;
        }

        .btn-search-blue {
            background-color: var(--primary-blue);
            color: #ffffff;
            border: none;
            border-radius: 10px;
            padding: 10px 24px;
            font-weight: 600;
            font-size: 0.86rem;
            height: 42px;
            transition: 0.2s;
        }

        .btn-search-blue:hover {
            background-color: var(--primary-blue-hover);
            color: #ffffff;
        }

        .section-header-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
        }

        .section-title-sm {
            font-size: 1.02rem;
            font-weight: 700;
            color: var(--text-dark);
            margin: 0;
        }

        .view-all-link {
            font-size: 0.8rem;
            font-weight: 600;
            color: var(--primary-blue);
            text-decoration: none;
        }

        .places-row-scroll {
            display: flex;
            gap: 16px;
            overflow-x: auto;
            padding-bottom: 10px;
            margin-bottom: 24px;
        }

        .places-row-scroll::-webkit-scrollbar {
            height: 5px;
        }
        .places-row-scroll::-webkit-scrollbar-thumb {
            background: #cbd5e1;
            border-radius: 10px;
        }

        .place-item-card {
            flex: 0 0 215px;
            background-color: #ffffff;
            border-radius: 16px;
            padding: 10px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.03);
            cursor: pointer;
            border: 2px solid transparent;
            transition: all 0.2s ease;
        }

        .place-item-card:hover, .place-item-card.selected-card {
            border-color: var(--primary-blue);
            transform: translateY(-3px);
            box-shadow: 0 10px 20px rgba(43, 130, 246, 0.1);
        }

        .place-item-card img {
            width: 100%;
            height: 135px;
            object-fit: cover;
            border-radius: 12px;
            margin-bottom: 10px;
        }

        .place-item-title {
            font-weight: 700;
            font-size: 0.88rem;
            color: var(--text-dark);
            margin-bottom: 2px;
        }

        .place-item-loc {
            font-size: 0.72rem;
            color: var(--text-muted);
            margin-bottom: 6px;
        }

        .place-item-price {
            font-weight: 800;
            font-size: 0.86rem;
            color: var(--text-dark);
        }

        .place-item-price span {
            font-weight: 400;
            font-size: 0.72rem;
            color: var(--text-muted);
        }

        .bottom-tabs .nav-link {
            border: none;
            background: none;
            font-size: 0.92rem;
            font-weight: 600;
            color: var(--text-muted);
            padding: 4px 14px 4px 0;
        }

        .bottom-tabs .nav-link.active {
            color: var(--text-dark);
            font-weight: 700;
        }

        .mini-horizontal-card {
            background-color: #ffffff;
            border-radius: 14px;
            padding: 12px 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            box-shadow: 0 3px 10px rgba(15, 23, 42, 0.03);
            cursor: pointer;
            transition: 0.2s;
            overflow: hidden;
        }

        .mini-horizontal-card > div:first-child {
            min-width: 0;
            flex: 1;
        }

        .mini-horizontal-card img {
            width: 50px;
            height: 50px;
            min-width: 50px;
            border-radius: 10px;
            object-fit: cover;
        }

        .mini-horizontal-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(43, 130, 246, 0.08);
        }

        .right-detail-panel {
            width: 100%;
            background-color: #ffffff;
            border-top: 1px solid var(--border-light);
            padding: 24px;
            display: flex;
            flex-direction: column;
        }

        @media (min-width: 1200px) {
            .right-detail-panel {
                width: 345px;
                min-width: 345px;
                border-top: none;
                border-left: 1px solid var(--border-light);
                padding: 26px 24px;
                position: sticky;
                top: 0;
                height: 100vh;
                overflow-y: auto;
            }
        }

        .user-profile-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-bottom: 18px;
            border-bottom: 1px solid var(--border-light);
            margin-bottom: 20px;
        }

        .detail-gallery-grid {
            display: grid;
            grid-template-columns: 1.55fr 1fr;
            gap: 10px;
            margin-bottom: 16px;
        }

        .detail-main-img {
            width: 100%;
            height: 165px;
            object-fit: cover;
            border-radius: 14px;
        }

        .detail-sub-imgs {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .detail-sub-img-box {
            position: relative;
            height: 77px;
            border-radius: 12px;
            overflow: hidden;
        }

        .detail-sub-img-box img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .more-photos-overlay {
            position: absolute;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            color: #ffffff;
            font-weight: 700;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .detail-nav-tabs {
            border-bottom: 1px solid var(--border-light);
            margin-bottom: 12px;
            gap: 16px;
        }

        .detail-nav-tabs .nav-link {
            border: none;
            background: none;
            padding: 6px 0;
            font-size: 0.82rem;
            font-weight: 600;
            color: var(--text-muted);
            border-bottom: 2px solid transparent;
        }

        .detail-nav-tabs .nav-link.active {
            color: var(--primary-blue);
            border-bottom-color: var(--primary-blue);
        }

        #detailMiniMap {
            height: 130px;
            width: 100%;
            border-radius: 14px;
            z-index: 1;
            margin-bottom: 18px;
            border: 1px solid var(--border-light);
        }

        .db-card-widget {
            background: linear-gradient(135deg, #1e293b 0%, #2b82f6 100%);
            color: #ffffff;
            border-radius: 14px;
            padding: 14px;
            font-size: 0.8rem;
        }

        .btn-book-cta {
            background-color: var(--primary-blue);
            color: #ffffff;
            border: none;
            border-radius: 12px;
            padding: 13px 20px;
            font-weight: 700;
            font-size: 0.95rem;
            width: 100%;
            margin-top: auto;
            transition: 0.25s;
        }

        .btn-book-cta:hover {
            background-color: var(--primary-blue-hover);
            color: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(43, 130, 246, 0.25);
        }
    </style>
</head>
<body>

<div class="app-shell">
    <aside class="left-sidebar">
        <div>
            <a href="index.php" class="brand-wrap">
                <div class="brand-badge"><i class="bi bi-compass-fill"></i></div>
                <span>Travel</span>
            </a>

            <nav class="sidebar-nav">
                <a href="index2.php" class="nav-item-link active">
                    <i class="bi bi-house-door-fill"></i>
                    <span>Dashboard</span>
                </a>
                <a href="bookingMenu.php" class="nav-item-link">
                    <i class="bi bi-grid-fill"></i>
                    <span>Explore & Booking</span>
                </a>
                <a href="paymentMenu.php" class="nav-item-link">
                    <i class="bi bi-credit-card"></i>
                    <span>Payment</span>
                    <?php if (count($bookings_list) > 0): ?>
                        <span class="badge rounded-pill bg-danger ms-auto" style="font-size: 0.65rem;"><?= count($bookings_list); ?></span>
                    <?php endif; ?>
                </a>
                <a href="reviewsMenu.php" class="nav-item-link">
                    <i class="bi bi-heart"></i>
                    <span>Reviews</span>
                </a>
                <a href="index.php" class="nav-item-link">
                    <i class="bi bi-globe2"></i>
                    <span>Back to Home</span>
                </a>
            </nav>
        </div>

        <div class="mt-4">
            <div class="promo-widget">
                <h6>Get 45% Off.</h6>
                <p>Special Price for you, Indonesia tour & stay discount up to 45%</p>
                <img src="https://images.unsplash.com/photo-1537996194471-e657df975ab4?auto=format&fit=crop&w=400&q=80" alt="Promo Wisata">
            </div>

            <a href="logout.php" class="logout-link">
                <i class="bi bi-box-arrow-left fs-5"></i>
                <span>Log Out</span>
            </a>
        </div>
    </aside>

    <main class="center-workspace">
        <h1 class="page-heading">
            Find destination to stay & explore <span style="font-size: 1.35rem;">🏝️</span>
        </h1>

        <form method="GET" action="" class="search-filter-card">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="filter-label">Date</label>
                    <div class="filter-input-box">
                        <i class="bi bi-calendar3 text-muted"></i>
                        <input type="date" name="date" value="<?= htmlspecialchars($search_date ?: date('Y-m-d')); ?>">
                    </div>
                </div>
                <div class="col-md-5">
                    <label class="filter-label">Where to</label>
                    <div class="filter-input-box">
                        <i class="bi bi-geo-alt text-muted"></i>
                        <input type="text" name="where" placeholder="Yogyakarta, Bali, Jakarta..." value="<?= htmlspecialchars($search_location); ?>">
                    </div>
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-search-blue w-100">Search</button>
                </div>
            </div>
        </form>

        <div class="section-header-row">
            <h5 class="section-title-sm">Places available</h5>
            <a href="bookingMenu.php" class="view-all-link">View All</a>
        </div>

        <div class="places-row-scroll">
            <?php if (!empty($places_list)): ?>
                <?php foreach ($places_list as $i => $place): ?>
                    <div class="place-item-card <?= $i === 0 ? 'selected-card' : ''; ?>"
                         onclick="selectPlaceCard(this, <?= htmlspecialchars(json_encode($place), ENT_QUOTES, 'UTF-8'); ?>)">
                        <img src="<?= htmlspecialchars($place['valid_img']); ?>" alt="<?= htmlspecialchars($place['name']); ?>">
                        <div class="place-item-title text-truncate"><?= htmlspecialchars($place['name']); ?></div>
                        <div class="place-item-loc text-truncate">
                            <i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($place['location']); ?> • <?= htmlspecialchars($place['category']); ?>
                        </div>
                        <div class="place-item-price">
                            Rp <?= number_format((float)$place['price'], 0, ',', '.'); ?> <span>/ trip</span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="alert alert-light w-100 text-muted small">
                    Destinasi tidak ditemukan. <a href="index2.php">Reset pencarian</a>
                </div>
            <?php endif; ?>
        </div>

        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
            <ul class="nav bottom-tabs" id="bottomWorkspaceTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="popular-tab" data-bs-toggle="tab" data-bs-target="#popular-pane" type="button" role="tab">Most Popular</button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="bookings-tab" data-bs-toggle="tab" data-bs-target="#bookings-pane" type="button" role="tab">
                        My Bookings <span class="badge bg-primary-subtle text-primary rounded-pill ms-1"><?= count($bookings_list); ?></span>
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="reviews-tab" data-bs-toggle="tab" data-bs-target="#reviews-pane" type="button" role="tab">Reviews</button>
                </li>
            </ul>
            <a href="bookingMenu.php" class="view-all-link">View All</a>
        </div>

        <div class="tab-content">
            <div class="tab-pane fade show active" id="popular-pane" role="tabpanel">
                <div class="row g-3">
                    <?php foreach (array_slice($places_list, 0, 4) as $pop): ?>
                        <div class="col-md-6">
                            <div class="mini-horizontal-card" onclick="selectPlaceCard(null, <?= htmlspecialchars(json_encode($pop), ENT_QUOTES, 'UTF-8'); ?>)">
                                <div class="d-flex align-items-center gap-3 overflow-hidden">
                                    <img src="<?= htmlspecialchars($pop['valid_img']); ?>" alt="<?= htmlspecialchars($pop['name']); ?>">
                                    <div class="overflow-hidden">
                                        <div class="fw-bold text-dark small text-truncate"><?= htmlspecialchars($pop['name']); ?></div>
                                        <div class="text-muted" style="font-size: 0.72rem;">
                                            <i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($pop['location']); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-end flex-shrink-0">
                                    <div class="fw-bold text-dark small">Rp <?= number_format((float)$pop['price'] / 1000, 0); ?>k</div>
                                    <div class="text-muted" style="font-size: 0.68rem;">/ trip</div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="tab-pane fade" id="bookings-pane" role="tabpanel">
                <div class="row g-3">
                    <?php if (!empty($bookings_list)): ?>
                        <?php foreach ($bookings_list as $b): ?>
                            <?php
                                $status = $b['status'] ?? 'Pending';
                                $badge_class = 'bg-warning-subtle text-warning-emphasis';
                                if ($status === 'Completed' || $status === 'Confirmed') $badge_class = 'bg-success-subtle text-success';
                                elseif ($status === 'Cancelled') $badge_class = 'bg-danger-subtle text-danger';
                            ?>
                            <div class="col-md-6">
                                <div class="mini-horizontal-card">
                                    <div class="overflow-hidden">
                                        <div class="fw-bold text-dark small text-truncate"><?= htmlspecialchars($b['place_name'] ?? 'Wisata Indonesia'); ?></div>
                                        <div class="text-muted" style="font-size: 0.72rem;">
                                            <?= htmlspecialchars($b['booking_date']); ?> • <?= htmlspecialchars($b['trip_type']); ?>
                                        </div>
                                        <span class="badge rounded-pill mt-1 <?= $badge_class; ?>" style="font-size: 0.68rem;">
                                            <?= htmlspecialchars($status); ?>
                                        </span>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3 flex-shrink-0"
                                            data-bs-toggle="modal" data-bs-target="#ticketModal<?= (int)$b['booking_id']; ?>">
                                        Ticket
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="col-12">
                            <div class="bg-white p-3 rounded-4 text-center text-muted small">Belum ada riwayat booking.</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="tab-pane fade" id="reviews-pane" role="tabpanel">
                <div class="row g-3">
                    <?php if (!empty($reviews_list)): ?>
                        <?php foreach (array_slice($reviews_list, 0, 4) as $r): ?>
                            <div class="col-md-6">
                                <div class="mini-horizontal-card">
                                    <div class="d-flex align-items-center gap-2 overflow-hidden">
                                        <div class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center fw-bold flex-shrink-0" style="width: 38px; height: 38px; font-size: 0.85rem;">
                                            <?= strtoupper(substr($r['user_name'], 0, 1)); ?>
                                        </div>
                                        <div class="overflow-hidden">
                                            <div class="fw-bold text-dark small text-truncate"><?= htmlspecialchars($r['place_name']); ?></div>
                                            <div class="text-muted text-truncate" style="font-size: 0.72rem;">"<?= htmlspecialchars($r['comment']); ?>"</div>
                                        </div>
                                    </div>
                                    <div class="text-warning fw-bold small flex-shrink-0">
                                        <i class="bi bi-star-fill"></i> <?= htmlspecialchars($r['rating']); ?>.0
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <aside class="right-detail-panel">
        <div class="user-profile-header">
            <div class="d-flex align-items-center gap-3">
                <img src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=100&q=80"
                     class="rounded-circle" width="44" height="44" style="object-fit: cover;" alt="Profile">
                <div>
                    <div class="fw-bold text-dark small"><?= htmlspecialchars($user['name']); ?></div>
                    <div class="text-muted" style="font-size: 0.72rem;">Traveler Enthusiast</div>
                </div>
            </div>
            <a href="paymentMenu.php" class="text-muted" title="Account & Payment"><i class="bi bi-chevron-down"></i></a>
        </div>

        <h5 class="fw-bold text-dark mb-3" id="detailTitle"><?= htmlspecialchars($first_place['name']); ?></h5>

        <div class="detail-gallery-grid">
            <img src="<?= htmlspecialchars($first_place['valid_img']); ?>" id="detailImgMain" class="detail-main-img" alt="Destination">
            <div class="detail-sub-imgs">
                <div class="detail-sub-img-box">
                    <img src="<?= htmlspecialchars($first_place['gallery_2']); ?>" id="detailImgSub1" alt="Preview 1">
                </div>
                <div class="detail-sub-img-box">
                    <img src="<?= htmlspecialchars($first_place['gallery_3']); ?>" id="detailImgSub2" alt="Preview 2">
                    <div class="more-photos-overlay">+8</div>
                </div>
            </div>
        </div>

        <ul class="nav detail-nav-tabs" role="tablist">
            <li class="nav-item">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-overview" type="button">Overview</button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-facilities" type="button">Facilities</button>
            </li>
            <li class="nav-item">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-mycard" type="button">My Card</button>
            </li>
        </ul>

        <div class="tab-content mb-3">
            <div class="tab-pane fade show active" id="tab-overview">
                <p class="text-muted mb-0" id="detailDesc" style="font-size: 0.78rem; line-height: 1.6;">
                    <?= htmlspecialchars($first_place['description']); ?>
                </p>
            </div>

            <div class="tab-pane fade" id="tab-facilities">
                <div class="d-flex flex-wrap gap-2" style="font-size: 0.75rem;">
                    <span class="badge bg-light text-dark border"><i class="bi bi-airplane me-1 text-primary"></i>Flight</span>
                    <span class="badge bg-light text-dark border"><i class="bi bi-train-front me-1 text-primary"></i>Train</span>
                    <span class="badge bg-light text-dark border"><i class="bi bi-bus-front me-1 text-primary"></i>Bus</span>
                    <span class="badge bg-light text-dark border"><i class="bi bi-shield-check me-1 text-success"></i>Guide</span>
                </div>
            </div>

            <div class="tab-pane fade" id="tab-mycard">
                <div class="db-card-widget">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <i class="bi bi-sim fs-5"></i>
                        <span class="fw-bold"><?= htmlspecialchars($user_card['card_type'] ?? 'MasterCard'); ?></span>
                    </div>
                    <div class="fw-bold mb-2" style="letter-spacing: 1px; font-size: 0.85rem;">
                        <?= htmlspecialchars($formatted_card_number); ?>
                    </div>
                    <div class="d-flex justify-content-between" style="font-size: 0.68rem;">
                        <span><?= htmlspecialchars($user_card['card_holder_name'] ?? $user['name']); ?></span>
                        <span>EXP: <?= htmlspecialchars($user_card['expired_date'] ?? '12/29'); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="fw-bold text-dark small mb-2">Location</div>
        <div id="detailMiniMap"></div>

        <a href="bookingMenu.php?place_id=<?= (int)$first_place['place_id']; ?>" id="detailBookBtn" class="btn btn-book-cta text-decoration-none">
            Rp <?= number_format((float)$first_place['price'], 0, ',', '.'); ?> <span class="fw-normal small">/ trip</span>
        </a>
    </aside>

</div>

<?php foreach ($bookings_list as $ticket): ?>
    <?php $ticket_status = $ticket['status'] ?? 'Pending'; ?>
    <div class="modal fade" id="ticketModal<?= (int)$ticket['booking_id']; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content rounded-4 border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-ticket-perforated me-2 text-primary"></i>Booking Ticket
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="text-center mb-4">
                        <i class="bi bi-compass-fill text-primary" style="font-size: 42px;"></i>
                        <h5 class="fw-bold mt-2"><?= htmlspecialchars($ticket['place_name'] ?? 'Wisata Indonesia'); ?></h5>
                        <p class="text-muted mb-0"><?= htmlspecialchars($ticket['location'] ?? 'Indonesia'); ?></p>
                    </div>
                    <hr>
                    <div class="d-flex justify-content-between mb-3">
                        <span class="text-muted">Booking ID</span>
                        <strong>#BK-<?= str_pad((int)$ticket['booking_id'], 4, '0', STR_PAD_LEFT); ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-3">
                        <span class="text-muted">Booking Date</span>
                        <strong><?= htmlspecialchars($ticket['booking_date'] ?? '-'); ?></strong>
                    </div>
                    <div class="d-flex justify-content-between mb-3">
                        <span class="text-muted">Trip Type</span>
                        <strong><?= htmlspecialchars($ticket['trip_type'] ?? '-'); ?></strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted">Booking Status</span>
                        <span class="badge rounded-pill <?= $ticket_status === 'Cancelled' ? 'bg-danger' : (in_array($ticket_status, ['Confirmed', 'Completed'], true) ? 'bg-success' : 'bg-warning text-dark'); ?>">
                            <?= htmlspecialchars($ticket_status); ?>
                        </span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>

<script>
    const initLat = <?= (float)($first_place['latitude'] ?? -6.175392); ?>;
    const initLng = <?= (float)($first_place['longitude'] ?? 106.827153); ?>;

    const miniMap = L.map('detailMiniMap', {
        zoomControl: false,
        attributionControl: false
    }).setView([initLat, initLng], 12);

    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18
    }).addTo(miniMap);

    let miniMarker = L.marker([initLat, initLng]).addTo(miniMap);

    function selectPlaceCard(cardElement, place) {
        if (cardElement) {
            document.querySelectorAll('.place-item-card').forEach(el => el.classList.remove('selected-card'));
            cardElement.classList.add('selected-card');
        }

        document.getElementById('detailTitle').textContent = place.name;
        document.getElementById('detailDesc').textContent = place.description;
        document.getElementById('detailImgMain').src = place.valid_img;
        document.getElementById('detailImgSub1').src = place.gallery_2;
        document.getElementById('detailImgSub2').src = place.gallery_3;

        const formattedPrice = new Intl.NumberFormat('id-ID').format(parseFloat(place.price || 0));
        const bookBtn = document.getElementById('detailBookBtn');
        bookBtn.innerHTML = `Rp ${formattedPrice} <span class="fw-normal small">/ trip</span>`;
        bookBtn.href = `bookingMenu.php?place_id=${place.place_id}`;

        const lat = parseFloat(place.latitude) || -6.175392;
        const lng = parseFloat(place.longitude) || 106.827153;
        miniMap.flyTo([lat, lng], 13, { duration: 0.8 });
        miniMarker.setLatLng([lat, lng]);
    }
</script>

</body>
</html>