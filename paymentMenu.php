<?php
session_start();
require_once 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

function h($value) {
    return htmlspecialchars((string)($value ?? ""), ENT_QUOTES, "UTF-8");
}

function rupiah($angka) {
    return 'Rp ' . number_format((float)($angka ?? 0), 0, ',', '.');
}

function tanggal($date) {
    if (!$date) return '-';
    return date('d M Y, H:i', strtotime($date));
}

function paymentDisplayStatus($paymentStatus, $transactionStatus) {
    $p = strtolower(trim((string)$paymentStatus));
    $t = strtolower(trim((string)$transactionStatus));

    if (
        in_array($t, ["paid", "success", "completed"], true) ||
        in_array($p, ["success", "paid", "completed"], true)
    ) {
        return "Success";
    }

    if (
        in_array($t, ["cancelled", "canceled"], true) ||
        in_array($p, ["cancelled", "canceled"], true)
    ) {
        return "Cancelled";
    }

    if ($p === "failed" || $t === "failed") {
        return "Failed";
    }

    return "Pending";
}

$user_id = (int)($_SESSION['user_id'] ?? 1);

$query_user = "SELECT * FROM users WHERE user_id = $user_id LIMIT 1";
$res_user = $conn->query($query_user);
$user = ($res_user && $res_user->num_rows > 0) ? $res_user->fetch_assoc() : ['name' => 'Traveler', 'email' => 'traveler@example.com'];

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

$stat_sql = "
    SELECT 
        COUNT(*) AS total_tx,
        COALESCE(SUM(CASE WHEN LOWER(t.payment_status) IN ('paid','success','completed') OR LOWER(p.status) IN ('paid','success','completed') THEN CAST(t.total_amount AS DECIMAL(15,2)) ELSE 0 END), 0) AS total_paid_amount,
        COUNT(CASE WHEN LOWER(t.payment_status) = 'pending' AND LOWER(p.status) IN ('pending','failed') THEN 1 END) AS total_pending
    FROM payments p
    JOIN transactions t ON p.transaction_id = t.transaction_id
    JOIN bookings b ON t.booking_id = b.booking_id
    WHERE b.user_id = ?
";
$stmt_stat = $conn->prepare($stat_sql);
$stmt_stat->bind_param("i", $user_id);
$stmt_stat->execute();
$pay_stats = $stmt_stat->get_result()->fetch_assoc() ?? ['total_tx' => 0, 'total_paid_amount' => 0, 'total_pending' => 0];

$limit = 10;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $limit;

$count_sql = "SELECT COUNT(*) AS total 
              FROM payments p 
              JOIN transactions t ON p.transaction_id = t.transaction_id 
              JOIN bookings b ON t.booking_id = b.booking_id 
              WHERE b.user_id = ?";
$stmt_count = $conn->prepare($count_sql);
$stmt_count->bind_param("i", $user_id);
$stmt_count->execute();
$count_res = $stmt_count->get_result();
$total_rows = $count_res ? (int)$count_res->fetch_assoc()['total'] : 0;
$total_pages = ceil($total_rows / $limit);

$sql = "
    SELECT
        p.payment_id,
        p.transaction_id,
        p.payment_type,
        p.payment_date,
        p.status AS payment_status,
        t.booking_id,
        t.total_amount,
        t.payment_status AS transaction_status,
        pl.name AS destination_name,
        pl.location AS destination_loc
    FROM payments p
    JOIN transactions t ON p.transaction_id = t.transaction_id
    JOIN bookings b ON t.booking_id = b.booking_id
    LEFT JOIN tripdetailspergi tp ON b.booking_id = tp.booking_id
    LEFT JOIN places pl ON tp.destination_id = pl.place_id
    WHERE b.user_id = ?
    ORDER BY p.payment_id DESC
    LIMIT ? OFFSET ?
";

$stmt_data = $conn->prepare($sql);
$stmt_data->bind_param("iii", $user_id, $limit, $offset);
$stmt_data->execute();
$result = $stmt_data->get_result();

if (!$result) {
    die("Unable to load payments. Please check your database columns.");
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment History - Travel</title>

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
            padding: 16px 20px;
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
        }

        .payment-table-card {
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

        .status-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 12px;
            border-radius: 50px;
            font-size: 0.74rem;
            font-weight: 700;
        }
        .status-success { color: #059669; background-color: #ecfdf5; }
        .status-pending { color: #d97706; background-color: #fffbeb; }
        .status-failed, .status-cancelled { color: #dc2626; background-color: #fef2f2; }

        .btn-action-edit {
            background-color: var(--primary-soft);
            color: var(--primary-blue);
            font-weight: 600;
            font-size: 0.76rem;
            padding: 6px 12px;
            border-radius: 8px;
            text-decoration: none;
            transition: 0.2s;
        }
        .btn-action-edit:hover {
            background-color: var(--primary-blue);
            color: #ffffff;
        }

        .btn-action-cancel {
            background-color: #fef2f2;
            color: #dc2626;
            font-weight: 600;
            font-size: 0.76rem;
            padding: 6px 12px;
            border-radius: 8px;
            text-decoration: none;
            transition: 0.2s;
        }
        .btn-action-cancel:hover {
            background-color: #dc2626;
            color: #ffffff;
        }

        .badge-action-done {
            background-color: #f1f5f9;
            color: #94a3b8;
            font-weight: 600;
            font-size: 0.75rem;
            padding: 6px 12px;
            border-radius: 8px;
            display: inline-block;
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

        /* Modern Credit Card Widget */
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
                <a href="paymentMenu.php" class="nav-item-link active">
                    <i class="bi bi-credit-card-fill"></i>
                    <span>Payment</span>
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
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
            <div>
                <div class="eyebrow-tag">Your Account</div>
                <h1 class="page-heading">Payment History</h1>
                <p class="text-muted small mb-0">View and manage all your travel booking transactions.</p>
            </div>
            <a href="bookingMenu.php" class="btn btn-outline-primary rounded-pill px-4 py-2 fw-semibold" style="font-size: 0.84rem;">
                <i class="bi bi-arrow-left me-1"></i> Back to Booking
            </a>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-box-card d-flex align-items-center gap-3">
                    <div class="stat-icon-pill bg-primary-subtle text-primary">
                        <i class="bi bi-receipt"></i>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.75rem; font-weight: 600;">Total Transactions</div>
                        <div class="fw-bold fs-5 text-dark"><?= (int)$pay_stats['total_tx']; ?> Payments</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-box-card d-flex align-items-center gap-3">
                    <div class="stat-icon-pill bg-success-subtle text-success">
                        <i class="bi bi-wallet2"></i>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.75rem; font-weight: 600;">Total Paid</div>
                        <div class="fw-bold fs-5 text-success"><?= rupiah($pay_stats['total_paid_amount']); ?></div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-box-card d-flex align-items-center gap-3">
                    <div class="stat-icon-pill bg-warning-subtle text-warning">
                        <i class="bi bi-hourglass-split"></i>
                    </div>
                    <div>
                        <div class="text-muted" style="font-size: 0.75rem; font-weight: 600;">Action Needed</div>
                        <div class="fw-bold fs-5 text-dark"><?= (int)$pay_stats['total_pending']; ?> Pending</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="payment-table-card">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <h2 class="fs-6 fw-bold mb-0 text-dark">Payment Transactions</h2>
                <span class="count-pill"><?= $total_rows ?> Records</span>
            </div>

            <?php if ($result->num_rows > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover table-modern mb-0">
                        <thead>
                            <tr>
                                <th>ID & Booking</th>
                                <th>Destination</th>
                                <th>Method</th>
                                <th>Total Price</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($row = $result->fetch_assoc()): ?>
                                <?php
                                $paymentStatus = strtolower(trim((string)($row["payment_status"] ?? "")));
                                $transactionStatus = strtolower(trim((string)($row["transaction_status"] ?? "")));

                                $status = paymentDisplayStatus($paymentStatus, $transactionStatus);

                                $canManage = in_array($paymentStatus, ["pending", "failed"], true) 
                                             && $transactionStatus === "pending";

                                $statusClass = strtolower($status);
                                ?>

                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark">#PAY-<?= str_pad(h($row["payment_id"]), 3, '0', STR_PAD_LEFT) ?></div>
                                        <div class="text-muted" style="font-size: 0.72rem;">Booking #<?= h($row["booking_id"] ?? "-") ?> • TRX #<?= h($row["transaction_id"]) ?></div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark text-truncate" style="max-width: 170px;">
                                            <?= h($row["destination_name"] ?? "Indonesia Tour") ?>
                                        </div>
                                        <div class="text-muted" style="font-size: 0.72rem;">
                                            <i class="bi bi-geo-alt me-1"></i><?= h($row["destination_loc"] ?? "Indonesia") ?>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark border fw-semibold">
                                            <i class="bi <?= strtolower($row['payment_type']) === 'card' ? 'bi-credit-card' : 'bi-cash'; ?> me-1 text-primary"></i>
                                            <?= h($row["payment_type"]) ?>
                                        </span>
                                    </td>
                                    <td class="fw-bold text-dark text-nowrap"><?= rupiah($row["total_amount"] ?? 0) ?></td>
                                    <td>
                                        <span class="status-pill status-<?= h($statusClass) ?>">
                                            <i class="bi bi-circle-fill" style="font-size: 0.45rem;"></i>
                                            <?= h($status) ?>
                                        </span>
                                    </td>
                                    <td class="text-muted text-nowrap" style="font-size: 0.78rem;">
                                        <?= !empty($row["payment_date"]) ? h(tanggal($row["payment_date"])) : "-" ?>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <?php if ($canManage): ?>
                                            <div class="d-inline-flex gap-1">
                                                <a class="btn-action-edit" href="edit_payment.php?payment_id=<?= (int)$row["payment_id"] ?>">
                                                    <i class="bi bi-pencil-square me-1"></i>Edit
                                                </a>
                                                <a class="btn-action-cancel" href="cancel_payment.php?payment_id=<?= (int)$row["payment_id"] ?>" onclick="return confirm('Are you sure you want to cancel this payment?');">
                                                    Cancel
                                                </a>
                                            </div>
                                        <?php elseif ($status === "Success"): ?>
                                            <span class="badge-action-done"><i class="bi bi-check2-circle me-1 text-success"></i>Completed</span>
                                        <?php else: ?>
                                            <span class="badge-action-done">Unavailable</span>
                                        <?php endif; ?>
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
                    <i class="bi bi-credit-card-2-front fs-1 text-primary opacity-50 d-block mb-2"></i>
                    <h3 class="fs-6 fw-bold text-dark mb-1">No Payments Yet</h3>
                    <p class="small mb-3">Your payment transactions will appear here after checkout.</p>
                    <a href="bookingMenu.php?new=1" class="btn btn-primary rounded-pill px-4 btn-sm fw-semibold">Explore & Book Now</a>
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
            <div class="fw-bold text-dark mb-1"><i class="bi bi-shield-check text-success me-1"></i> Secure Payment</div>
            All card and cash transactions are encrypted and verified automatically upon booking.
        </div>
    </aside>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>