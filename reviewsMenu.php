<?php
session_start();
require_once 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$user_id = (int)($_SESSION['user_id'] ?? 1);

$query_user = "SELECT * FROM users WHERE user_id = $user_id LIMIT 1";
$res_user = $conn->query($query_user);
$user = ($res_user && $res_user->num_rows > 0) ? $res_user->fetch_assoc() : ['name' => 'Traveler', 'email' => 'traveler@example.com'];

$places_all = [];
$res_places = $conn->query("SELECT place_id, name, location, category FROM places ORDER BY name ASC");
if ($res_places && $res_places->num_rows > 0) {
    while ($pl = $res_places->fetch_assoc()) {
        $places_all[] = $pl;
    }
}

$review_success = '';
$review_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_review') {
    $place_id = (int)($_POST['place_id'] ?? 0);
    $rating   = max(1, min(5, (int)($_POST['rating'] ?? 5)));
    $comment  = trim($_POST['comment'] ?? '');

    if ($place_id > 0 && !empty($comment)) {
        $next_rev_id = (int)$conn->query("SELECT COALESCE(MAX(review_id), 0) + 1 AS next_id FROM reviews")->fetch_assoc()['next_id'];
        $rating_str  = (string)$rating;
        $now_date    = date('Y-m-d H:i:s');

        $stmt_rev = $conn->prepare("INSERT INTO reviews (review_id, user_id, place_id, rating, comment, review_date) VALUES (?, ?, ?, ?, ?, ?)");
        if ($stmt_rev) {
            $stmt_rev->bind_param("iiisss", $next_rev_id, $user_id, $place_id, $rating_str, $comment, $now_date);
            if ($stmt_rev->execute()) {
                $review_success = "Ulasan Anda berhasil ditambahkan! Terima kasih telah berbagi pengalaman.";
            } else {
                $review_error = "Gagal menyimpan ulasan. Silakan coba lagi.";
            }
            $stmt_rev->close();
        }
    } else {
        $review_error = "Silakan pilih destinasi wisata dan isi komentar ulasan Anda.";
    }
}

$limit = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

$query_total = "SELECT COUNT(*) AS total FROM reviews WHERE user_id = $user_id";
$res_total = $conn->query($query_total);
$total_rows = $res_total ? (int)$res_total->fetch_assoc()['total'] : 0;
$total_pages = ceil($total_rows / $limit);

$query_reviews = "
    SELECT 
        r.review_id, r.rating, r.comment, r.review_date,
        p.place_id, p.name AS place_name, p.location, p.category, p.description AS place_desc, p.price, p.image_url
    FROM reviews r
    JOIN places p ON r.place_id = p.place_id
    WHERE r.user_id = $user_id
    ORDER BY r.review_id DESC
    LIMIT $limit OFFSET $offset
";
$res_reviews = $conn->query($query_reviews);

$query_stats = "SELECT 
                    COUNT(*) AS total_reviews,
                    AVG(CAST(rating AS DECIMAL(3,1))) AS avg_rating,
                    COUNT(CASE WHEN rating = '5' THEN 1 END) AS total_five_star,
                    COUNT(CASE WHEN rating <= '3' THEN 1 END) AS total_low_star
                FROM reviews 
                WHERE user_id = $user_id";
$res_stats = $conn->query($query_stats);
$stats = $res_stats ? $res_stats->fetch_assoc() : [];

$avg_rating = !empty($stats['avg_rating']) ? number_format((float)$stats['avg_rating'], 1) : '0.0';

$query_card = "SELECT c.* FROM cards c 
               JOIN payments pm ON c.payment_id = pm.payment_id
               JOIN transactions t ON pm.transaction_id = t.transaction_id
               JOIN bookings b ON t.booking_id = b.booking_id
               WHERE b.user_id = $user_id 
               ORDER BY c.card_id ASC LIMIT 1";
$res_card = $conn->query($query_card);
$user_card = ($res_card && $res_card->num_rows > 0) ? $res_card->fetch_assoc() : null;

$raw_card_number = $user_card['card_number'] ?? '4532750012340001';
$formatted_card_number = implode(' ', str_split($raw_card_number, 4));
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Reviews - Travel</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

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
            .promo-widget { display: block; }
        }

        .promo-widget h6 { font-weight: 800; font-size: 0.92rem; margin-bottom: 4px; }
        .promo-widget p { font-size: 0.72rem; color: #64748b; line-height: 1.4; margin-bottom: 12px; }
        .promo-widget img { width: 100%; height: 85px; object-fit: cover; border-radius: 12px; }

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
        .logout-link:hover { color: #ef4444; background-color: #fef2f2; }

        .center-workspace {
            flex: 1;
            min-width: 0;
            background-color: var(--bg-center);
            padding: 28px 30px;
            overflow-y: auto;
        }

        .eyebrow-tag {
            color: var(--primary-blue);
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 1.5px;
            text-transform: uppercase;
            margin-bottom: 4px;
        }

        .page-heading {
            font-size: 1.65rem;
            font-weight: 800;
            color: var(--text-dark);
            margin-bottom: 4px;
            letter-spacing: -0.3px;
        }

        .stat-box-card {
            background-color: #ffffff;
            border: 1px solid var(--border-light);
            border-radius: 16px;
            padding: 16px 18px;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.02);
            height: 100%;
        }

        .stat-icon-pill {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
        }

        .reviews-table-card {
            background-color: #ffffff;
            border: 1px solid var(--border-light);
            border-radius: 20px;
            padding: 24px;
            box-shadow: 0 6px 24px rgba(15, 23, 42, 0.03);
        }

        .count-pill {
            background-color: var(--primary-soft);
            color: var(--primary-blue);
            padding: 6px 14px;
            border-radius: 50px;
            font-weight: 700;
            font-size: 0.78rem;
        }

        .table-modern thead th {
            background-color: #f8fafc;
            color: #64748b;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 1px solid var(--border-light);
            padding: 12px 14px;
            white-space: nowrap;
        }

        .table-modern tbody td {
            padding: 14px;
            font-size: 0.85rem;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
        }

        .btn-detail-pill {
            background-color: var(--primary-soft);
            color: var(--primary-blue);
            border: none;
            font-weight: 600;
            font-size: 0.76rem;
            padding: 6px 14px;
            border-radius: 50px;
            transition: 0.2s;
        }
        .btn-detail-pill:hover {
            background-color: var(--primary-blue);
            color: #ffffff;
        }

        .star-picker {
            display: flex;
            flex-direction: row-reverse;
            justify-content: flex-end;
            gap: 6px;
        }
        .star-picker input {
            display: none;
        }
        .star-picker label {
            font-size: 1.65rem;
            color: #cbd5e1;
            cursor: pointer;
            transition: color 0.15s;
        }
        .star-picker input:checked ~ label,
        .star-picker label:hover,
        .star-picker label:hover ~ label {
            color: #f59e0b;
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
                width: 320px;
                min-width: 320px;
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
            margin-bottom: 22px;
        }

        .transport-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-bottom: 24px;
        }

        .transport-box {
            background-color: #f8fafc;
            border: 1px solid var(--border-light);
            border-radius: 14px;
            padding: 14px 8px;
            text-align: center;
            transition: 0.2s;
            cursor: pointer;
        }
        .transport-box:hover {
            background-color: var(--primary-soft);
            border-color: var(--primary-blue);
            color: var(--primary-blue);
        }
        .transport-box i {
            font-size: 1.25rem;
            color: var(--primary-blue);
            display: block;
            margin-bottom: 4px;
        }
        .transport-box span {
            font-size: 0.74rem;
            font-weight: 600;
            color: var(--text-dark);
        }

        .credit-card-modern {
            background: linear-gradient(135deg, #1e293b 0%, #2b82f6 100%);
            color: #ffffff;
            border-radius: 18px;
            padding: 20px;
            box-shadow: 0 12px 24px rgba(43, 130, 246, 0.2);
            margin-bottom: 20px;
        }

        .card-num-display {
            font-size: 0.98rem;
            font-weight: 700;
            letter-spacing: 1.5px;
            margin: 18px 0;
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
                <a href="index2.php" class="nav-item-link">
                    <i class="bi bi-house-door"></i>
                    <span>Dashboard</span>
                </a>
                <a href="bookingMenu.php" class="nav-item-link">
                    <i class="bi bi-grid"></i>
                    <span>Explore & Booking</span>
                </a>
                <a href="paymentMenu.php" class="nav-item-link">
                    <i class="bi bi-credit-card"></i>
                    <span>Payment</span>
                </a>
                <a href="reviewsMenu.php" class="nav-item-link active">
                    <i class="bi bi-heart-fill"></i>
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
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <div>
                <div class="eyebrow-tag">Traveler Feedback</div>
                <h1 class="page-heading">My Reviews</h1>
                <p class="text-muted small mb-0">Kelola ulasan dan pengalaman wisata yang telah Anda bagikan.</p>
            </div>
            <button type="button" class="btn btn-primary rounded-pill px-4 py-2 fw-semibold shadow-sm" style="font-size: 0.84rem;" data-bs-toggle="modal" data-bs-target="#addReviewModal">
                <i class="bi bi-plus-lg me-1"></i> Tulis Ulasan
            </button>
        </div>

        <?php if (!empty($review_success)): ?>
            <div class="alert alert-success border-0 rounded-4 shadow-sm d-flex align-items-center justify-content-between mb-4">
                <div><i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($review_success); ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($review_error)): ?>
            <div class="alert alert-danger border-0 rounded-4 shadow-sm d-flex align-items-center justify-content-between mb-4">
                <div><i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($review_error); ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3">
                <div class="stat-box-card d-flex align-items-center gap-3">
                    <div class="stat-icon-pill bg-primary-subtle text-primary">
                        <i class="bi bi-chat-square-text-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.72rem; font-weight: 600;">Total Ulasan</div>
                        <div class="fw-bold fs-5 text-dark"><?= (int)($stats['total_reviews'] ?? 0); ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="stat-box-card d-flex align-items-center gap-3">
                    <div class="stat-icon-pill bg-warning-subtle text-warning">
                        <i class="bi bi-star-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.72rem; font-weight: 600;">Rata-rata</div>
                        <div class="fw-bold fs-5 text-dark"><?= $avg_rating; ?> <span class="fs-6 text-muted fw-normal">/ 5</span></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="stat-box-card d-flex align-items-center gap-3">
                    <div class="stat-icon-pill bg-success-subtle text-success">
                        <i class="bi bi-award-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.72rem; font-weight: 600;">Bintang 5</div>
                        <div class="fw-bold fs-5 text-success"><?= (int)($stats['total_five_star'] ?? 0); ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="stat-box-card d-flex align-items-center gap-3">
                    <div class="stat-icon-pill bg-secondary-subtle text-secondary">
                        <i class="bi bi-flag-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.72rem; font-weight: 600;">Rating &le; 3</div>
                        <div class="fw-bold fs-5 text-dark"><?= (int)($stats['total_low_star'] ?? 0); ?></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="reviews-table-card">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h2 class="fs-6 fw-bold mb-0 text-dark">Daftar Ulasan Saya</h2>
                <span class="count-pill"><?= $total_rows; ?> Total Ulasan</span>
            </div>

            <?php if ($res_reviews && $res_reviews->num_rows > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover table-modern mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Destinasi Wisata</th>
                                <th>Rating</th>
                                <th>Komentar</th>
                                <th>Tanggal</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($r = $res_reviews->fetch_assoc()): ?>
                                <tr>
                                    <td class="fw-bold text-secondary">#REV-<?= str_pad($r['review_id'], 3, '0', STR_PAD_LEFT); ?></td>
                                    <td>
                                        <div class="fw-bold text-dark text-truncate" style="max-width: 185px;"><?= htmlspecialchars($r['place_name']); ?></div>
                                        <div class="text-muted" style="font-size: 0.72rem;">
                                            <i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($r['location']); ?> •
                                            <span class="text-primary fw-semibold"><?= htmlspecialchars($r['category']); ?></span>
                                        </div>
                                    </td>
                                    <td class="text-nowrap">
                                        <div class="text-warning small">
                                            <?php 
                                            $rating_num = (int)$r['rating'];
                                            for ($i = 1; $i <= 5; $i++) {
                                                echo ($i <= $rating_num)
                                                    ? '<i class="bi bi-star-fill"></i>'
                                                    : '<i class="bi bi-star text-muted opacity-25"></i>';
                                            }
                                            ?>
                                            <span class="text-dark fw-bold ms-1"><?= $rating_num; ?>.0</span>
                                        </div>
                                    </td>
                                    <td style="max-width: 230px;">
                                        <div class="text-muted text-truncate fst-italic" title="<?= htmlspecialchars($r['comment']); ?>">
                                            "<?= htmlspecialchars($r['comment']); ?>"
                                        </div>
                                    </td>
                                    <td class="text-muted text-nowrap" style="font-size: 0.78rem;">
                                        <?= date('d M Y, H:i', strtotime($r['review_date'] ?? 'now')); ?>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button type="button" class="btn-detail-pill" data-bs-toggle="modal" data-bs-target="#reviewModal<?= $r['review_id']; ?>">
                                            <i class="bi bi-eye me-1"></i> Detail
                                        </button>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($total_pages > 1): ?>
                    <div class="d-flex justify-content-between align-items-center mt-4 flex-wrap gap-2">
                        <div class="small text-muted">
                            Menampilkan <?= $offset + 1; ?>–<?= min($offset + $limit, $total_rows); ?> dari <?= $total_rows; ?> data
                        </div>
                        <nav>
                            <ul class="pagination pagination-sm mb-0">
                                <li class="page-item <?= ($page <= 1) ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?page=<?= $page - 1; ?>"><i class="bi bi-chevron-left"></i></a>
                                </li>
                                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                                    <li class="page-item <?= ($page == $i) ? 'active' : ''; ?>">
                                        <a class="page-link" href="?page=<?= $i; ?>"><?= $i; ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item <?= ($page >= $total_pages) ? 'disabled' : ''; ?>">
                                    <a class="page-link" href="?page=<?= $page + 1; ?>"><i class="bi bi-chevron-right"></i></a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                <?php endif; ?>

            <?php else: ?>
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-chat-heart fs-1 text-primary opacity-50 d-block mb-2"></i>
                    <h3 class="fs-6 fw-bold text-dark mb-1">Belum Ada Ulasan</h3>
                    <p class="small mb-3">Bagikan pengalaman seru perjalanan Anda untuk membantu traveler lainnya.</p>
                    <button type="button" class="btn btn-primary rounded-pill px-4 btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addReviewModal">
                        Tulis Ulasan Pertama
                    </button>
                </div>
            <?php endif; ?>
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
            <i class="bi bi-chevron-down text-muted"></i>
        </div>

        <h6 class="fw-bold mb-3 small text-dark">Transportation</h6>
        <div class="transport-grid">
            <div class="transport-box" onclick="window.location.href='bookingMenu.php?new=1'">
                <i class="bi bi-airplane-fill"></i>
                <span>Flight</span>
            </div>
            <div class="transport-box" onclick="window.location.href='bookingMenu.php?new=1'">
                <i class="bi bi-train-front-fill"></i>
                <span>Train</span>
            </div>
            <div class="transport-box" onclick="window.location.href='bookingMenu.php?new=1'">
                <i class="bi bi-bus-front-fill"></i>
                <span>Bus</span>
            </div>
        </div>

        <h6 class="fw-bold mb-3 small text-dark">My Saved Card</h6>
        <div class="credit-card-modern">
            <div class="d-flex justify-content-between align-items-center">
                <i class="bi bi-sim fs-4"></i>
                <span class="fw-bold small"><?= htmlspecialchars($user_card['card_type'] ?? 'MasterCard'); ?></span>
            </div>
            
            <div class="card-num-display">
                <?= htmlspecialchars($formatted_card_number); ?>
            </div>

            <div class="d-flex justify-content-between align-items-end">
                <div>
                    <div class="opacity-75" style="font-size: 0.6rem; letter-spacing: 0.5px;">CARD HOLDER</div>
                    <div class="fw-semibold text-truncate" style="max-width: 140px; font-size: 0.76rem;">
                        <?= htmlspecialchars($user_card['card_holder_name'] ?? $user['name']); ?>
                    </div>
                </div>
                <div class="text-end">
                    <div class="opacity-75" style="font-size: 0.6rem; letter-spacing: 0.5px;">EXPIRES</div>
                    <div class="fw-semibold" style="font-size: 0.76rem;">
                        <?= htmlspecialchars($user_card['expired_date'] ?? '12/29'); ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="p-3 rounded-4 bg-light border small text-muted mt-auto">
            <div class="fw-bold text-dark mb-1"><i class="bi bi-patch-check-fill text-primary me-1"></i> Verified Traveler</div>
            Setiap ulasan Anda membantu wisatawan lain memilih destinasi terbaik di Indonesia.
        </div>
    </aside>

</div>

<div class="modal fade" id="addReviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <form method="POST" action="reviewsMenu.php">
                <input type="hidden" name="action" value="add_review">
                <div class="modal-header border-bottom px-4 py-3">
                    <h6 class="modal-title fw-bold text-dark mb-0">
                        <i class="bi bi-star-fill text-warning me-2"></i>Tulis Ulasan Destinasi
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark">Pilih Destinasi Wisata</label>
                        <select name="place_id" class="form-select rounded-3" required>
                            <option value="">-- Pilih Tempat Wisata --</option>
                            <?php foreach ($places_all as $pl): ?>
                                <option value="<?= (int)$pl['place_id']; ?>">
                                    <?= htmlspecialchars($pl['name'] . ' — ' . $pl['location'] . ' (' . $pl['category'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark d-block mb-1">Rating Pengalaman</label>
                        <div class="star-picker">
                            <input type="radio" name="rating" id="star5" value="5" checked><label for="star5" title="5 Bintang"><i class="bi bi-star-fill"></i></label>
                            <input type="radio" name="rating" id="star4" value="4"><label for="star4" title="4 Bintang"><i class="bi bi-star-fill"></i></label>
                            <input type="radio" name="rating" id="star3" value="3"><label for="star3" title="3 Bintang"><i class="bi bi-star-fill"></i></label>
                            <input type="radio" name="rating" id="star2" value="2"><label for="star2" title="2 Bintang"><i class="bi bi-star-fill"></i></label>
                            <input type="radio" name="rating" id="star1" value="1"><label for="star1" title="1 Bintang"><i class="bi bi-star-fill"></i></label>
                        </div>
                    </div>

                    <div class="mb-0">
                        <label class="form-label small fw-bold text-dark">Komentar & Cerita Perjalanan</label>
                        <textarea name="comment" class="form-control rounded-3" rows="3" placeholder="Ceritakan pengalaman seru Anda saat berkunjung ke destinasi ini..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3">
                    <button type="button" class="btn btn-light rounded-pill px-4 btn-sm fw-semibold" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4 btn-sm fw-semibold">Kirim Ulasan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php 
if ($res_reviews && $res_reviews->num_rows > 0):
    $res_reviews->data_seek(0);
    while ($r = $res_reviews->fetch_assoc()):
?>
<div class="modal fade" id="reviewModal<?= $r['review_id']; ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow-lg">
            <div class="modal-header border-bottom px-4 py-3">
                <h6 class="modal-title fw-bold text-dark mb-0">Detail Ulasan Destinasi</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="mb-3">
                    <span class="badge bg-primary-subtle text-primary mb-1"><?= htmlspecialchars($r['category']); ?></span>
                    <h5 class="fw-bold text-dark mb-0"><?= htmlspecialchars($r['place_name']); ?></h5>
                    <small class="text-muted"><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($r['location']); ?></small>
                </div>

                <div class="p-3 bg-light rounded-4 border mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <span class="small fw-semibold text-muted">Rating Anda:</span>
                        <div class="text-warning fw-bold">
                            <?php 
                            $rating_num = (int)$r['rating'];
                            for ($i = 1; $i <= 5; $i++) {
                                echo ($i <= $rating_num) ? '<i class="bi bi-star-fill"></i>' : '<i class="bi bi-star text-muted opacity-25"></i>';
                            }
                            ?>
                            <span class="text-dark ms-1">(<?= $rating_num; ?> / 5)</span>
                        </div>
                    </div>
                    <p class="mb-0 text-dark small fst-italic">"<?= htmlspecialchars($r['comment']); ?>"</p>
                </div>

                <div class="small text-muted mb-2">
                    <strong class="text-dark">Deskripsi Tempat:</strong> <?= htmlspecialchars($r['place_desc'] ?? 'Tidak ada deskripsi.'); ?>
                </div>

                <div class="small text-muted">
                    <i class="bi bi-calendar-event me-1"></i> Dibuat pada: <?= date('d F Y, H:i', strtotime($r['review_date'] ?? 'now')); ?>
                </div>
            </div>
            <div class="modal-footer border-top px-4 py-2">
                <button type="button" class="btn btn-secondary btn-sm rounded-pill px-4" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>
<?php 
    endwhile; 
endif; 
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>