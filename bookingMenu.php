<?php
session_start();
require_once 'koneksi.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

function rupiah($angka) {
    return 'Rp ' . number_format((float)($angka ?? 0), 0, ',', '.');
}

function tanggal($date) {
    if (!$date) return '-';
    return date('d M Y', strtotime($date));
}

function waktu($datetime) {
    if (!$datetime) return '-';
    return date('H:i', strtotime($datetime));
}

$user_id = (int)$_SESSION['user_id'];

// 1. Data User
$query_user = "SELECT * FROM users WHERE user_id = $user_id LIMIT 1";
$res_user = $conn->query($query_user);
$user = ($res_user && $res_user->num_rows > 0) ? $res_user->fetch_assoc() : ['name' => 'Traveler', 'email' => 'traveler@example.com', 'phone' => ''];

// 2. Data Semua Places untuk Pilihan Origin & Destination
$places_all = [];
$res_all_places = $conn->query("SELECT * FROM places ORDER BY place_id ASC");
if ($res_all_places && $res_all_places->num_rows > 0) {
    while ($p = $res_all_places->fetch_assoc()) {
        $places_all[$p['place_id']] = $p;
    }
}

$fallback_images = [
    'https://images.unsplash.com/photo-1537996194471-e657df975ab4?auto=format&fit=crop&w=700&q=80',
    'https://images.unsplash.com/photo-1516690561799-46d8f74f9abf?auto=format&fit=crop&w=700&q=80',
    'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=700&q=80',
    'https://images.unsplash.com/photo-1544644181-1484b3fdfc62?auto=format&fit=crop&w=700&q=80'
];

// 3. Data Card User (jika ada)
$query_card = "SELECT c.* FROM cards c 
               JOIN payments pm ON c.payment_id = pm.payment_id 
               JOIN transactions t ON pm.transaction_id = t.transaction_id 
               JOIN bookings b ON t.booking_id = b.booking_id 
               WHERE b.user_id = $user_id ORDER BY c.card_id ASC LIMIT 1";
$res_card = $conn->query($query_card);
$user_card = ($res_card && $res_card->num_rows > 0) ? $res_card->fetch_assoc() : null;

$raw_card_number = $user_card['card_number'] ?? '4532750012340001';
$formatted_card_number = implode(' ', str_split($raw_card_number, 4));

// 4. Proses Submit Form Pemesanan Baru
$booking_success = '';
$booking_error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_booking') {
    $origin_id      = (int)($_POST['origin_id'] ?? 1);
    $destination_id = (int)($_POST['destination_id'] ?? 2);
    $trip_type      = ($_POST['trip_type'] ?? 'OneWay') === 'RoundTrip' ? 'RoundTrip' : 'OneWay';
    $transport_type = in_array($_POST['transport_type'] ?? '', ['Bus', 'Kereta Api', 'Pesawat']) ? $_POST['transport_type'] : 'Pesawat';
    $travel_class   = in_array($_POST['travel_class'] ?? '', ['Economy', 'Business', 'First']) ? $_POST['travel_class'] : 'Economy';
    $travel_date    = $_POST['travel_date'] ?? date('Y-m-d', strtotime('+3 days'));
    $return_date    = $_POST['return_date'] ?? date('Y-m-d', strtotime('+5 days'));
    $guest_count    = max(1, min(10, (int)($_POST['guest_count'] ?? 1)));
    $passenger_name = trim($_POST['passenger_name'] ?? $user['name']);
    $passenger_nik  = trim($_POST['passenger_nik'] ?? '3201987654320001');
    $payment_method = ($_POST['payment_method'] ?? 'Card') === 'Cash' ? 'Cash' : 'Card';
    $card_number    = preg_replace('/\s+/', '', $_POST['card_number'] ?? $raw_card_number);
    $card_holder    = trim($_POST['card_holder'] ?? $user['name']);
    $card_exp       = trim($_POST['card_exp'] ?? '12/29');

    $dest_info  = $places_all[$destination_id] ?? reset($places_all);
    $unit_price = (float)($dest_info['price'] ?? 250000);
    $multiplier = ($trip_type === 'RoundTrip') ? 2 : 1;
    $class_mult = ($travel_class === 'First') ? 1.5 : (($travel_class === 'Business') ? 1.25 : 1);
    $subtotal   = $unit_price * $guest_count * $multiplier * $class_mult;

    $booking_date_now = date('Y-m-d');
    $booking_status   = ($payment_method === 'Card') ? 'Confirmed' : 'Pending';
    $trans_status     = ($payment_method === 'Card') ? 'Paid' : 'Pending';
    $pay_status       = ($payment_method === 'Card') ? 'Success' : 'Pending';

    // Generate ID manual karena tabel di dump tidak pakai AUTO_INCREMENT
    $next_bk_id = (int)$conn->query("SELECT COALESCE(MAX(booking_id), 0) + 1 AS next_id FROM bookings")->fetch_assoc()['next_id'];
    $next_tp_id = (int)$conn->query("SELECT COALESCE(MAX(trippergi_id), 0) + 1 AS next_id FROM tripdetailspergi")->fetch_assoc()['next_id'];
    $next_ps_id = (int)$conn->query("SELECT COALESCE(MAX(passenger_id), 0) + 1 AS next_id FROM passengers")->fetch_assoc()['next_id'];
    $next_pp_id = (int)$conn->query("SELECT COALESCE(MAX(passpergi_id), 0) + 1 AS next_id FROM passengerpergi")->fetch_assoc()['next_id'];
    $next_tr_id = (int)$conn->query("SELECT COALESCE(MAX(transaction_id), 0) + 1 AS next_id FROM transactions")->fetch_assoc()['next_id'];
    $next_pm_id = (int)$conn->query("SELECT COALESCE(MAX(payment_id), 0) + 1 AS next_id FROM payments")->fetch_assoc()['next_id'];

    $stmt_bk = $conn->prepare("INSERT INTO bookings (booking_id, user_id, booking_date, trip_type, status) VALUES (?, ?, ?, ?, ?)");
    if ($stmt_bk) {
        $stmt_bk->bind_param("iisss", $next_bk_id, $user_id, $booking_date_now, $trip_type, $booking_status);
        $stmt_bk->execute();
        $stmt_bk->close();

        // Simpan detail trip pergi
        $dep_datetime = $travel_date . ' 08:00:00';
        $stmt_tp = $conn->prepare("INSERT INTO tripdetailspergi (trippergi_id, booking_id, origin_id, destination_id, travel_date, departure_date) VALUES (?, ?, ?, ?, ?, ?)");
        if ($stmt_tp) {
            $stmt_tp->bind_param("iiiiss", $next_tp_id, $next_bk_id, $origin_id, $destination_id, $travel_date, $dep_datetime);
            $stmt_tp->execute();
            $stmt_tp->close();
        }

        // Jika RoundTrip, simpan tripdetailspulang
        if ($trip_type === 'RoundTrip') {
            $next_tpu_id = (int)$conn->query("SELECT COALESCE(MAX(trippulang_id), 0) + 1 AS next_id FROM tripdetailspulang")->fetch_assoc()['next_id'];
            $ret_datetime = $return_date . ' 16:00:00';
            $stmt_tpu = $conn->prepare("INSERT INTO tripdetailspulang (trippulang_id, booking_id, origin_id, destination_id, travel_date, departure_date) VALUES (?, ?, ?, ?, ?, ?)");
            if ($stmt_tpu) {
                $stmt_tpu->bind_param("iiiiss", $next_tpu_id, $next_bk_id, $destination_id, $origin_id, $return_date, $ret_datetime);
                $stmt_tpu->execute();
                $stmt_tpu->close();
            }
        }

        // Simpan Passenger & Seat
        $birth_default = '1995-01-01';
        $cat_default   = 'Adult';
        $stmt_ps = $conn->prepare("INSERT INTO passengers (passenger_id, user_id, name, birth_date, ID, category) VALUES (?, ?, ?, ?, ?, ?)");
        if ($stmt_ps) {
            $stmt_ps->bind_param("iissss", $next_ps_id, $user_id, $passenger_name, $birth_default, $passenger_nik, $cat_default);
            $stmt_ps->execute();
            $stmt_ps->close();
        }

        $seat_no = chr(rand(65, 70)) . rand(1, 24);
        $stmt_pp = $conn->prepare("INSERT INTO passengerpergi (passpergi_id, trippergi_id, passenger_id, seat_number) VALUES (?, ?, ?, ?)");
        if ($stmt_pp) {
            $stmt_pp->bind_param("iiis", $next_pp_id, $next_tp_id, $next_ps_id, $seat_no);
            $stmt_pp->execute();
            $stmt_pp->close();
        }

        // Simpan Transaction
        $total_str = (string)(int)$subtotal;
        $now_ts = date('Y-m-d H:i:s');
        $stmt_tr = $conn->prepare("INSERT INTO transactions (transaction_id, booking_id, total_amount, transaction_date, payment_status) VALUES (?, ?, ?, ?, ?)");
        if ($stmt_tr) {
            $stmt_tr->bind_param("iisss", $next_tr_id, $next_bk_id, $total_str, $now_ts, $trans_status);
            $stmt_tr->execute();
            $stmt_tr->close();
        }

        // Simpan Payment
        $stmt_pm = $conn->prepare("INSERT INTO payments (payment_id, transaction_id, payment_type, payment_date, status) VALUES (?, ?, ?, ?, ?)");
        if ($stmt_pm) {
            $stmt_pm->bind_param("iisss", $next_pm_id, $next_tr_id, $payment_method, $now_ts, $pay_status);
            $stmt_pm->execute();
            $stmt_pm->close();
        }

        // Simpan Card atau Cash
        if ($payment_method === 'Card') {
            $next_cd_id = (int)$conn->query("SELECT COALESCE(MAX(card_id), 0) + 1 AS next_id FROM cards")->fetch_assoc()['next_id'];
            $ctype = str_starts_with($card_number, '4') ? 'Visa' : 'MasterCard';
            $stmt_cd = $conn->prepare("INSERT INTO cards (card_id, payment_id, card_type, card_number, card_holder_name, expired_date) VALUES (?, ?, ?, ?, ?, ?)");
            if ($stmt_cd) {
                $stmt_cd->bind_param("iissss", $next_cd_id, $next_pm_id, $ctype, $card_number, $card_holder, $card_exp);
                $stmt_cd->execute();
                $stmt_cd->close();
            }
        } else {
            $next_cs_id = (int)$conn->query("SELECT COALESCE(MAX(cash_id), 0) + 1 AS next_id FROM cashes")->fetch_assoc()['next_id'];
            $stmt_cs = $conn->prepare("INSERT INTO cashes (cash_id, payment_id, amount_received) VALUES (?, ?, ?)");
            if ($stmt_cs) {
                $stmt_cs->bind_param("iis", $next_cs_id, $next_pm_id, $total_str);
                $stmt_cs->execute();
                $stmt_cs->close();
            }
        }

        $booking_success = "Booking #BK-" . str_pad($next_bk_id, 4, '0', STR_PAD_LEFT) . " berhasil dibuat!";
    } else {
        $booking_error = "Gagal memproses booking. Silakan coba lagi.";
    }
}

// 5. Cek apakah user datang dari klik destinasi (?place_id=...) atau tombol ?new=1
$selected_place_id = isset($_GET['place_id']) ? (int)$_GET['place_id'] : 0;
$show_booking_form = ($selected_place_id > 0 || isset($_GET['new']));
$active_place = $places_all[$selected_place_id] ?? ($places_all[5] ?? reset($places_all));
$active_place_img = (!empty($active_place['image_url']) && strpos($active_place['image_url'], 'example.com') === false)
    ? $active_place['image_url']
    : $fallback_images[($active_place['place_id'] ?? 0) % count($fallback_images)];

// 6. Query Daftar Bookings User (Pagination)
$limit = 10;
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($page - 1) * $limit;

$res_total = $conn->query("SELECT COUNT(*) AS total FROM bookings WHERE user_id = $user_id");
$total_rows = $res_total ? (int)$res_total->fetch_assoc()['total'] : 0;
$total_pages = ceil($total_rows / $limit);

$query_bookings = "
    SELECT 
        b.booking_id, b.booking_date, b.trip_type,
        b.status AS booking_status,
        u.name AS booker_name, u.email AS booker_email,
        tp.trippergi_id, tp.travel_date AS pergi_travel_date, tp.departure_date AS pergi_dep_date,
        p_orig.name AS pergi_origin_name, p_orig.location AS pergi_origin_loc,
        p_dest.place_id AS dest_place_id, p_dest.name AS pergi_dest_name, p_dest.location AS pergi_dest_loc, p_dest.price AS dest_price,
        tpu.trippulang_id, tpu.travel_date AS pulang_travel_date, tpu.departure_date AS pulang_dep_date, pu_orig.name AS pulang_origin_name, pu_dest.name AS pulang_dest_name,
        t.transaction_id, t.total_amount, t.payment_status,
        pm.payment_id, pm.payment_type, pm.payment_date, pm.status AS pay_status
    FROM bookings b
    JOIN users u ON b.user_id = u.user_id
    LEFT JOIN tripdetailspergi tp ON b.booking_id = tp.booking_id
    LEFT JOIN places p_orig ON tp.origin_id = p_orig.place_id
    LEFT JOIN places p_dest ON tp.destination_id = p_dest.place_id
    LEFT JOIN tripdetailspulang tpu ON b.booking_id = tpu.booking_id
    LEFT JOIN places pu_orig ON tpu.origin_id = pu_orig.place_id
    LEFT JOIN places pu_dest ON tpu.destination_id = pu_dest.place_id
    LEFT JOIN transactions t ON b.booking_id = t.booking_id
    LEFT JOIN payments pm ON t.transaction_id = pm.transaction_id
    WHERE b.user_id = $user_id
    ORDER BY b.booking_id DESC
    LIMIT $limit OFFSET $offset
";
$res_bookings = $conn->query($query_bookings);

$res_stats = $conn->query("SELECT 
    COUNT(*) AS total_booking,
    COUNT(CASE WHEN status = 'Confirmed' THEN 1 END) AS total_confirmed,
    COUNT(CASE WHEN status = 'Completed' THEN 1 END) AS total_completed,
    COUNT(CASE WHEN status = 'Pending' THEN 1 END) AS total_pending
FROM bookings WHERE user_id = $user_id");
$stats = $res_stats ? $res_stats->fetch_assoc() : [];
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking & Checkout - Travel</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>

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

        /* App Shell (Sama persis dengan index2.php) */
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

        /* Left Sidebar (Sama persis dengan index2.php) */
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

        /* Main Area */
        .main-content-area {
            flex: 1;
            background-color: var(--bg-center);
            padding: 28px 32px;
            overflow-y: auto;
        }

        /* Breadcrumb & Go Back Bar (Sesuai referensi) */
        .top-nav-crumb {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 12px;
        }

        .btn-go-back {
            background: #ffffff;
            border: 1px solid var(--border-light);
            color: var(--text-dark);
            border-radius: 50px;
            padding: 7px 18px;
            font-size: 0.82rem;
            font-weight: 600;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: 0.2s;
        }
        .btn-go-back:hover {
            background: #f1f5f9;
            color: var(--primary-blue);
        }

        /* Checkout Form Design (Sesuai gambar referensi "Confirm and pay") */
        .checkout-title {
            font-size: 2rem;
            font-weight: 800;
            color: var(--text-dark);
            margin-bottom: 24px;
            letter-spacing: -0.5px;
        }

        .checkout-section-heading {
            font-size: 1.15rem;
            font-weight: 700;
            color: var(--text-dark);
            margin-bottom: 14px;
        }

        /* Trip Pill Boxes (Dates & Guests seperti referensi) */
        .trip-pill-box {
            background-color: #f1f5f9;
            border: 1.5px solid transparent;
            border-radius: 14px;
            padding: 12px 16px;
            transition: 0.2s;
        }
        .trip-pill-box:focus-within {
            background-color: #ffffff;
            border-color: var(--primary-blue);
            box-shadow: 0 4px 12px rgba(43, 130, 246, 0.08);
        }
        .trip-pill-label {
            font-size: 0.72rem;
            color: var(--text-muted);
            font-weight: 600;
            display: block;
            margin-bottom: 2px;
        }
        .trip-pill-input {
            border: none;
            background: transparent;
            font-weight: 700;
            font-size: 0.9rem;
            color: var(--text-dark);
            width: 100%;
            outline: none;
            padding: 0;
        }

        /* Payment Method Pills ("Cash" | "Credit Card" seperti di gambar) */
        .pay-method-pills .btn-pay-tab {
            border: none;
            background: transparent;
            color: var(--text-muted);
            font-weight: 600;
            font-size: 0.84rem;
            padding: 7px 18px;
            border-radius: 50px;
            transition: 0.2s;
        }
        .pay-method-pills .btn-pay-tab.active {
            background-color: #1e293b;
            color: #ffffff;
        }

        .field-caption {
            font-size: 0.68rem;
            font-weight: 700;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: var(--text-muted);
            margin-bottom: 6px;
            display: block;
        }

        .clean-form-control {
            border: 1.5px solid #cbd5e1;
            border-radius: 12px;
            padding: 11px 14px;
            font-size: 0.9rem;
            font-weight: 600;
            color: var(--text-dark);
            background-color: #ffffff;
            transition: 0.2s;
        }
        .clean-form-control:focus {
            border-color: var(--primary-blue);
            box-shadow: 0 0 0 3px rgba(43, 130, 246, 0.12);
        }

        /* Right Summary Card (Sesuai kartu kanan pada gambar referensi) */
        .checkout-summary-card {
            background-color: #ffffff;
            border: 1px solid var(--border-light);
            border-radius: 24px;
            padding: 24px;
            box-shadow: 0 12px 32px rgba(15, 23, 42, 0.04);
            position: sticky;
            top: 24px;
        }

        .summary-place-header {
            display: flex;
            gap: 16px;
            align-items: center;
            margin-bottom: 20px;
        }
        .summary-place-thumb {
            width: 96px;
            height: 96px;
            border-radius: 16px;
            object-fit: cover;
            flex-shrink: 0;
        }

        .summary-meta-box {
            background-color: #f8fafc;
            border-radius: 16px;
            padding: 14px 16px;
            margin-bottom: 22px;
        }

        .price-detail-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.86rem;
            margin-bottom: 10px;
            color: #64748b;
        }
        .price-detail-row strong {
            color: var(--text-dark);
        }

        .price-total-box {
            background-color: #f1f5f9;
            border-radius: 12px;
            padding: 12px 14px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 800;
            font-size: 0.95rem;
            color: var(--text-dark);
            margin-top: 12px;
        }

        .btn-confirm-pay {
            background-color: var(--primary-blue);
            color: #ffffff;
            border: none;
            border-radius: 50px;
            padding: 13px 32px;
            font-weight: 700;
            font-size: 0.92rem;
            transition: 0.25s;
        }
        .btn-confirm-pay:hover {
            background-color: var(--primary-blue-hover);
            color: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(43, 130, 246, 0.25);
        }

        /* Modal Ticket Styles (Dipertahankan dari kode asli) */
        .ticket-modal-body { background: #f4f7fb; color: #17243a; padding: 20px; }
        .modal-stepper { max-width: 600px; margin: 10px auto 25px; display: flex; align-items: center; justify-content: center; gap: 10px; }
        .modal-step { display: flex; align-items: center; gap: 6px; color: #20a978; font-size: 12px; font-weight: bold; }
        .modal-circle { width: 26px; height: 26px; border-radius: 50%; background: #20a978; color: white; display: flex; align-items: center; justify-content: center; font-size: 12px; }
        .modal-line { width: 45px; height: 2px; background: #20a978; }
        .modal-container-grid { display: grid; grid-template-columns: 1fr 300px; gap: 20px; align-items: start; }
        .modal-card, .modal-summary { background: white; border-radius: 16px; padding: 20px; box-shadow: 0 4px 20px rgba(30, 60, 90, .05); }
        .modal-success { background: #e8f8f0; border-radius: 12px; padding: 15px; display: flex; align-items: center; gap: 12px; margin-bottom: 20px; }
        .modal-success-icon { width: 36px; height: 36px; background: #20a978; border-radius: 50%; color: white; display: flex; justify-content: center; align-items: center; font-size: 18px; flex-shrink: 0; }
        .modal-pending { background: #fff6df; border: 1px solid #f4d58a; border-radius: 12px; padding: 15px; display: flex; align-items: center; gap: 12px; margin-bottom: 20px; }
        .modal-pending-icon { width: 36px; height: 36px; background: #f59e0b; border-radius: 50%; color: white; display: flex; justify-content: center; align-items: center; font-size: 18px; flex-shrink: 0; }
        .modal-label { color: #1688f7; font-size: 10px; font-weight: bold; letter-spacing: 1.5px; margin-bottom: 5px; }
        .modal-details-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px; padding-bottom: 15px; border-bottom: 1px solid #e2e7ed; }
        .modal-detail span { display: block; color: #8994a7; font-size: 10px; margin-bottom: 4px; }
        .modal-detail strong { font-size: 12px; }
        .modal-paid { color: #20a978; }
        .modal-pending-status { color: #f59e0b; font-weight: 700; }
        .modal-transaction { margin-top: 20px; border: 1px solid #dce5ef; border-radius: 12px; overflow: hidden; }
        .modal-transaction-title { padding: 12px 15px; display: flex; justify-content: space-between; align-items: center; }
        .modal-badge { padding: 4px 10px; border-radius: 20px; font-size: 10px; font-weight: bold; }
        .modal-badge-paid { background: #e5f8ef; color: #20a978; }
        .modal-badge-pending { background: #fff1cf; color: #d88900; }
        .modal-table { display: grid; grid-template-columns: 1.1fr 1.4fr .6fr 1fr .4fr 1fr; padding: 10px 12px; font-size: 11px; gap: 6px; }
        .modal-table.header { background: #f5f8fc; color: #738096; font-weight: bold; }
        .modal-table.total { display: flex; justify-content: flex-end; gap: 20px; border-top: 1px solid #e2e7ed; padding: 12px; }
        .modal-ticket { margin-top: 20px; background: #f4f9ff; border: 1px solid #d8e9fa; border-radius: 12px; padding: 16px; display: flex; justify-content: space-between; align-items: center; gap: 15px; }
        .modal-ticket-info { display: flex; gap: 20px; flex-wrap: wrap; }
        .modal-ticket-info span { display: block; color: #8290a3; font-size: 9px; margin-bottom: 3px; }
        .modal-ticket-info strong { font-size: 11px; }
        .modal-qr-wrapper { width: 110px; height: 110px; background: white; border: 1px solid #d6deea; display: flex; align-items: center; justify-content: center; padding: 6px; border-radius: 8px; flex-shrink: 0; }
        .modal-download { width: 100%; margin-top: 15px; height: 42px; border: none; border-radius: 8px; background: #1688f7; color: white; font-weight: bold; cursor: pointer; font-size: 13px; }
        .modal-next-steps { margin-top: 15px; background: #fff6df; border-radius: 10px; padding: 12px 15px; }
        .modal-ticket-pending { margin-top: 15px; background: #f3f6fa; border-radius: 10px; padding: 15px; display: flex; align-items: center; justify-content: center; gap: 10px; text-align: center; color: #718096; }
        .modal-route { border: 1px solid #dce5ef; padding: 12px; border-radius: 10px; display: grid; grid-template-columns: 1fr 20px 1fr; text-align: center; }
        .modal-summary-row { display: flex; justify-content: space-between; padding: 8px 0; font-size: 11px; }
        .modal-total-price { background: #eef9f4; border-radius: 8px; padding: 12px; display: flex; justify-content: space-between; align-items: center; }
        .modal-total-price strong { color: #20a978; font-size: 16px; }

        @media (max-width: 900px) {
            .modal-container-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>

<div class="app-shell">

    <!-- 1. LEFT SIDEBAR (Konsisten dengan index2.php) -->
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
                <a href="bookingMenu.php" class="nav-item-link active">
                    <i class="bi bi-grid-fill"></i>
                    <span>Explore & Booking</span>
                </a>
                <a href="paymentMenu.php" class="nav-item-link">
                    <i class="bi bi-credit-card"></i>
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

    <!-- 2. MAIN WORKSPACE -->
    <main class="main-content-area">

        <!-- Top Bar: Go Back & Breadcrumb + Toggle Tombol Form Booking Baru -->
        <div class="top-nav-crumb">
            <div class="d-flex align-items-center gap-2">
                <a href="index2.php" class="btn-go-back">
                    <i class="bi bi-chevron-left"></i> Go dashboard
                </a>
                <?php if (!$show_booking_form): ?>
                    <a href="bookingMenu.php?new=1" class="btn btn-primary rounded-pill px-3 py-1.5 fw-semibold" style="font-size: 0.82rem;">
                        <i class="bi bi-plus-lg me-1"></i> New Booking
                    </a>
                <?php else: ?>
                    <a href="bookingMenu.php" class="btn btn-outline-secondary rounded-pill px-3 py-1.5 fw-semibold" style="font-size: 0.82rem;">
                        <i class="bi bi-list-ul me-1"></i> Lihat Riwayat Booking (<?= $total_rows; ?>)
                    </a>
                <?php endif; ?>
            </div>

            <div class="d-flex align-items-center gap-3">
                <div class="small text-muted d-none d-md-block">
                    <span><?= htmlspecialchars($active_place['name']); ?></span>
                    <i class="bi bi-chevron-right mx-1" style="font-size: 0.7rem;"></i>
                    <strong class="text-dark">Confirm and pay</strong>
                </div>
                <div class="d-flex align-items-center gap-2 bg-white px-3 py-1.5 rounded-pill border">
                    <img src="https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=100&q=80" class="rounded-circle" width="28" height="28" style="object-fit: cover;" alt="Profile">
                    <span class="small fw-bold text-dark"><?= htmlspecialchars($user['name']); ?></span>
                </div>
            </div>
        </div>

        <!-- Notifikasi Sukses / Error -->
        <?php if (!empty($booking_success)): ?>
            <div class="alert alert-success border-0 rounded-4 shadow-sm d-flex align-items-center justify-content-between mb-4">
                <div>
                    <i class="bi bi-check-circle-fill me-2"></i>
                    <strong><?= htmlspecialchars($booking_success); ?></strong> Tiket Anda sudah tercatat di daftar bawah.
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($booking_error)): ?>
            <div class="alert alert-danger border-0 rounded-4 shadow-sm mb-4">
                <i class="bi bi-exclamation-triangle-fill me-2"></i> <?= htmlspecialchars($booking_error); ?>
            </div>
        <?php endif; ?>

        <!-- =================================================================== -->
        <!-- BAGIAN A: FORM BOOKING & CHECKOUT ("Confirm and pay" sesuai gambar) -->
        <!-- =================================================================== -->
        <div class="bg-white rounded-4 p-4 p-lg-5 shadow-sm border mb-5">
            <form method="POST" action="bookingMenu.php" id="checkoutBookingForm">
                <input type="hidden" name="action" value="create_booking">
                <input type="hidden" name="payment_method" id="paymentMethodInput" value="Card">

                <div class="row g-5">
                    <!-- KOLOM KIRI: Form Input (Confirm and pay) -->
                    <div class="col-lg-7">
                        <h1 class="checkout-title">Confirm and pay</h1>

                        <!-- Your trip -->
                        <h5 class="checkout-section-heading">Your trip</h5>
                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <div class="trip-pill-box">
                                    <span class="trip-pill-label">Origin (Dari)</span>
                                    <select name="origin_id" id="originSelect" class="trip-pill-input" onchange="updateSummary()">
                                        <?php foreach ($places_all as $pl): ?>
                                            <option value="<?= $pl['place_id']; ?>" <?= $pl['place_id'] == 1 ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($pl['location'] . ' - ' . $pl['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="trip-pill-box">
                                    <span class="trip-pill-label">Destination (Tujuan)</span>
                                    <select name="destination_id" id="destSelect" class="trip-pill-input" onchange="updateSummary()">
                                        <?php foreach ($places_all as $idx => $pl): ?>
                                            <?php
                                                $pImg = (!empty($pl['image_url']) && strpos($pl['image_url'], 'example.com') === false)
                                                    ? $pl['image_url']
                                                    : $fallback_images[$idx % count($fallback_images)];
                                            ?>
                                            <option value="<?= $pl['place_id']; ?>"
                                                    data-name="<?= htmlspecialchars($pl['name']); ?>"
                                                    data-location="<?= htmlspecialchars($pl['location']); ?>"
                                                    data-category="<?= htmlspecialchars($pl['category']); ?>"
                                                    data-price="<?= (float)$pl['price']; ?>"
                                                    data-img="<?= htmlspecialchars($pImg); ?>"
                                                    <?= $pl['place_id'] == $active_place['place_id'] ? 'selected' : ''; ?>>
                                                <?= htmlspecialchars($pl['name'] . ' (' . $pl['location'] . ')'); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-sm-6">
                                <div class="trip-pill-box">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="trip-pill-label">Departure Date</span>
                                        <i class="bi bi-pencil text-muted small"></i>
                                    </div>
                                    <input type="date" name="travel_date" id="travelDateInput" class="trip-pill-input"
                                           value="<?= date('Y-m-d', strtotime('+3 days')); ?>" onchange="updateSummary()" required>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="trip-pill-box">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <span class="trip-pill-label">Guests & Trip Type</span>
                                        <i class="bi bi-pencil text-muted small"></i>
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <input type="number" name="guest_count" id="guestCountInput" class="trip-pill-input" style="width: 55px;"
                                               value="2" min="1" max="10" oninput="updateSummary()" required>
                                        <span class="small fw-bold text-muted">guests •</span>
                                        <select name="trip_type" id="tripTypeSelect" class="trip-pill-input" onchange="updateSummary()">
                                            <option value="OneWay">One Way</option>
                                            <option value="RoundTrip">Round Trip</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Return Date (Muncul otomatis jika Round Trip dipilih) -->
                        <div class="row g-3 mb-4 d-none" id="returnDateRow">
                            <div class="col-sm-6">
                                <div class="trip-pill-box">
                                    <span class="trip-pill-label">Return Date</span>
                                    <input type="date" name="return_date" id="returnDateInput" class="trip-pill-input"
                                           value="<?= date('Y-m-d', strtotime('+5 days')); ?>" onchange="updateSummary()">
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="trip-pill-box">
                                    <span class="trip-pill-label">Transport & Class</span>
                                    <div class="d-flex gap-2">
                                        <select name="transport_type" id="transportSelect" class="trip-pill-input" onchange="updateSummary()">
                                            <option value="Pesawat">Flight</option>
                                            <option value="Kereta Api">Train</option>
                                            <option value="Bus">Bus</option>
                                        </select>
                                        <select name="travel_class" id="classSelect" class="trip-pill-input" onchange="updateSummary()">
                                            <option value="Economy">Economy</option>
                                            <option value="Business">Business (+25%)</option>
                                            <option value="First">First (+50%)</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <hr class="my-4 opacity-25">

                        <!-- Pay with Header + Pills (Persis seperti referensi: "Pay with" -> "Cash" | "Credit Card") -->
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h5 class="checkout-section-heading mb-0">Pay with</h5>
                            <div class="pay-method-pills d-flex gap-1">
                                <button type="button" class="btn-pay-tab" id="btnTabCash" onclick="switchPaymentTab('Cash')">Cash</button>
                                <button type="button" class="btn-pay-tab active" id="btnTabCard" onclick="switchPaymentTab('Card')">Credit Card</button>
                            </div>
                        </div>

                        <!-- Saved Contact & Passenger Info -->
                        <div class="row g-3 mb-4">
                            <div class="col-sm-6">
                                <label class="field-caption">Passenger Name</label>
                                <input type="text" name="passenger_name" class="form-control clean-form-control"
                                       value="<?= htmlspecialchars($user['name']); ?>" required>
                            </div>
                            <div class="col-sm-6">
                                <label class="field-caption">Saved Contact Info</label>
                                <input type="email" class="form-control clean-form-control"
                                       value="<?= htmlspecialchars($user['email']); ?>" readonly>
                            </div>
                        </div>

                        <!-- Credit Card Box (Sesuai gambar referensi) -->
                        <div id="creditCardFields">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span class="fw-bold text-dark">Credit Card</span>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-primary-subtle text-primary fw-bold">VISA</span>
                                    <span class="d-inline-flex align-items-center">
                                        <span style="width: 14px; height: 14px; border-radius: 50%; background: #eb001b; display: inline-block;"></span>
                                        <span style="width: 14px; height: 14px; border-radius: 50%; background: #f79e1b; display: inline-block; margin-left: -6px;"></span>
                                    </span>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="field-caption">Card Number</label>
                                <div class="position-relative">
                                    <input type="text" name="card_number" class="form-control clean-form-control pe-5"
                                           value="<?= htmlspecialchars($formatted_card_number); ?>" maxlength="19">
                                    <i class="bi bi-check-lg text-success position-absolute top-50 end-0 translate-middle-y me-3"></i>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="field-caption">Card Holder</label>
                                <input type="text" name="card_holder" class="form-control clean-form-control text-uppercase"
                                       value="<?= htmlspecialchars($user_card['card_holder_name'] ?? $user['name']); ?>">
                            </div>

                            <div class="row g-3 mb-4">
                                <div class="col-6">
                                    <label class="field-caption">Expiration Date</label>
                                    <input type="text" name="card_exp" class="form-control clean-form-control"
                                           value="<?= htmlspecialchars($user_card['expired_date'] ?? '12/29'); ?>" placeholder="MM / YY">
                                </div>
                                <div class="col-6">
                                    <label class="field-caption">CVC</label>
                                    <input type="password" class="form-control clean-form-control" value="884" maxlength="4" placeholder="•••">
                                </div>
                            </div>

                            <div class="form-check mb-4">
                                <input class="form-check-input" type="checkbox" id="saveCardCheck" checked>
                                <label class="form-check-label small fw-semibold text-dark" for="saveCardCheck">Save Card</label>
                            </div>
                        </div>

                        <!-- Cash Info Box (Muncul jika user klik tab "Cash") -->
                        <div id="cashInfoFields" class="d-none mb-4">
                            <div class="p-3 rounded-4 bg-warning-subtle border border-warning-subtle small text-dark">
                                <div class="fw-bold mb-1"><i class="bi bi-cash-coin me-1 text-warning"></i> Bayar di Loket / Agen Resmi</div>
                                Tiket akan dipesan dengan status <strong>Pending</strong>. Silakan tunjukkan ID Booking Anda saat melakukan pembayaran tunai.
                            </div>
                        </div>

                        <button type="submit" class="btn btn-confirm-pay">
                            Confirm and pay
                        </button>
                    </div>

                    <!-- KOLOM KANAN: Card Ringkasan Pesanan (Persis seperti kartu kanan referensi) -->
                    <div class="col-lg-5">
                        <div class="checkout-summary-card">
                            <div class="summary-place-header">
                                <img src="<?= htmlspecialchars($active_place_img); ?>" id="summaryPlaceImg" class="summary-place-thumb" alt="Destination">
                                <div>
                                    <h6 class="fw-bold text-dark mb-1" id="summaryPlaceName"><?= htmlspecialchars($active_place['name']); ?></h6>
                                    <div class="small text-muted mb-2">
                                        Location: <strong class="text-dark" id="summaryPlaceLoc"><?= htmlspecialchars($active_place['location']); ?></strong>
                                    </div>
                                    <div class="text-muted" style="font-size: 0.75rem;" id="summaryCategory">
                                        <?= htmlspecialchars($active_place['category'] ?? 'Wisata Alam'); ?> • Instant Confirmation
                                    </div>
                                    <div class="mt-2 small">
                                        <i class="bi bi-star-fill text-warning me-1"></i>
                                        <strong>4.8</strong> <span class="text-muted">(256 reviews)</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Kotak Check-in / Departure & Guests -->
                            <div class="summary-meta-box">
                                <div class="row g-2 pb-2 mb-2 border-bottom">
                                    <div class="col-6">
                                        <div class="d-flex align-items-center gap-2">
                                            <i class="bi bi-calendar3 text-muted"></i>
                                            <div>
                                                <div class="text-muted" style="font-size: 0.68rem;">Departure</div>
                                                <div class="fw-bold small text-dark" id="summaryDepDate"><?= date('M d, Y', strtotime('+3 days')); ?></div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-6 border-start ps-3">
                                        <div class="d-flex align-items-center gap-2">
                                            <i class="bi bi-compass text-muted"></i>
                                            <div>
                                                <div class="text-muted" style="font-size: 0.68rem;">Trip Type</div>
                                                <div class="fw-bold small text-dark" id="summaryTripType">One Way</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center gap-2 pt-1">
                                    <i class="bi bi-person text-muted"></i>
                                    <div>
                                        <div class="text-muted" style="font-size: 0.68rem;">Guest</div>
                                        <div class="fw-bold small text-dark" id="summaryGuests">2 guests</div>
                                    </div>
                                </div>
                            </div>

                            <!-- Price details -->
                            <h6 class="fw-bold text-dark mb-3">Price details</h6>

                            <div class="price-detail-row">
                                <span id="priceFormulaLabel"><?= rupiah($active_place['price']); ?> x 2 guests</span>
                                <strong id="priceBaseTotal"><?= rupiah((float)$active_place['price'] * 2); ?></strong>
                            </div>
                            <div class="price-detail-row">
                                <span>Service fee</span>
                                <strong>Rp 0</strong>
                            </div>

                            <div class="price-total-box">
                                <span>Total (IDR)</span>
                                <span id="priceGrandTotal"><?= rupiah((float)$active_place['price'] * 2); ?></span>
                            </div>

                            <div class="text-center text-muted mt-3" style="font-size: 0.72rem;">
                                <i class="bi bi-info-circle me-1"></i> Free cancellation up to 24 hours before departure
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>

        <!-- =================================================================== -->
        <!-- BAGIAN B: STATISTIK & DAFTAR RIWAYAT BOOKING DARI DATABASE          -->
        <!-- =================================================================== -->
        <div class="row g-3 mb-4">
            <div class="col-6 col-sm-3">
                <div class="p-3 bg-white rounded-4 shadow-sm border">
                    <div class="text-muted small fw-semibold mb-1">Total Booking</div>
                    <div class="fw-bold fs-5 text-primary"><?= $stats['total_booking'] ?? 0; ?> Data</div>
                </div>
            </div>
            <div class="col-6 col-sm-3">
                <div class="p-3 bg-white rounded-4 shadow-sm border">
                    <div class="text-muted small fw-semibold mb-1">Confirmed</div>
                    <div class="fw-bold fs-5 text-success"><?= $stats['total_confirmed'] ?? 0; ?> Booking</div>
                </div>
            </div>
            <div class="col-6 col-sm-3">
                <div class="p-3 bg-white rounded-4 shadow-sm border">
                    <div class="text-muted small fw-semibold mb-1">Completed</div>
                    <div class="fw-bold fs-5 text-info"><?= $stats['total_completed'] ?? 0; ?> Booking</div>
                </div>
            </div>
            <div class="col-6 col-sm-3">
                <div class="p-3 bg-white rounded-4 shadow-sm border">
                    <div class="text-muted small fw-semibold mb-1">Pending</div>
                    <div class="fw-bold fs-5 text-warning"><?= $stats['total_pending'] ?? 0; ?> Booking</div>
                </div>
            </div>
        </div>

        <section>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0">Daftar Tiket & Perjalanan Saya</h6>
                <span class="badge bg-primary-subtle text-primary fw-semibold"><?= $total_rows; ?> Total Booking</span>
            </div>

            <div class="table-responsive rounded-4 shadow-sm bg-white border">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>ID Book</th>
                            <th>Rute / Destinasi</th>
                            <th>Tipe Trip</th>
                            <th>Tgl Perjalanan</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($res_bookings && $res_bookings->num_rows > 0): ?>
                            <?php while ($b = $res_bookings->fetch_assoc()): ?>
                                <tr>
                                    <td class="fw-bold text-secondary">#BK-<?= str_pad($b['booking_id'], 4, '0', STR_PAD_LEFT); ?></td>
                                    <td class="fw-semibold text-dark">
                                        <div class="text-truncate" style="max-width: 240px;"><?= htmlspecialchars($b['pergi_origin_name'] ?? 'Origin'); ?> &rarr; <?= htmlspecialchars($b['pergi_dest_name'] ?? 'Destination'); ?></div>
                                        <small class="text-muted fw-normal"><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($b['pergi_dest_loc'] ?? 'Indonesia'); ?></small>
                                    </td>
                                    <td>
                                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle">
                                            <?= htmlspecialchars($b['trip_type']); ?>
                                        </span>
                                    </td>
                                    <td class="text-muted">
                                        <?= htmlspecialchars($b['pergi_travel_date'] ?? $b['booking_date']); ?>
                                    </td>
                                    <td>
                                        <?php 
                                        $status = $b['booking_status'];
                                        $badge_class = 'bg-warning text-dark';
                                        if ($status === 'Completed' || $status === 'Confirmed') $badge_class = 'bg-success text-white';
                                        if ($status === 'Cancelled') $badge_class = 'bg-danger text-white';
                                        ?>
                                        <span class="badge rounded-pill <?= $badge_class; ?>"><?= htmlspecialchars($status); ?></span>
                                    </td>
                                    <td>
                                        <button class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#ticketModal<?= $b['booking_id']; ?>">
                                            <i class="bi bi-ticket-perforated me-1"></i> View Ticket
                                        </button>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center py-4 text-muted">Belum ada riwayat booking untuk akun Anda.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($total_pages > 1): ?>
                <div class="d-flex justify-content-between align-items-center mt-3 flex-wrap gap-2">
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
        </section>

    </main>
</div>

<!-- =================================================================== -->
<!-- MODALS VIEW TICKET (Lengkap dengan QR Code & Download PNG)          -->
<!-- =================================================================== -->
<?php 
if ($res_bookings && $res_bookings->num_rows > 0):
    $res_bookings->data_seek(0);
    while ($b = $res_bookings->fetch_assoc()):
        $bk_id = $b['booking_id'];
        $trippergi_id = $b['trippergi_id'] ?? 0;
        $trans_id = (int)($b['transaction_id'] ?? 0);

        $q_pass_pergi = "
            SELECT pg.passenger_id, pg.name, pg.category, pg.ID, pg.birth_date, pp.seat_number
            FROM passengerpergi pp
            JOIN passengers pg ON pp.passenger_id = pg.passenger_id
            WHERE pp.trippergi_id = $trippergi_id
            LIMIT 1
        ";
        $res_pass_pergi = $conn->query($q_pass_pergi);
        $passenger = $res_pass_pergi ? $res_pass_pergi->fetch_assoc() : null;

        $payment_status = $b['payment_status'] ?? 'Pending';
        $is_paid = in_array(strtolower(trim($payment_status)), ['paid', 'success', 'completed'], true);

        $payment_type = $b['payment_type'] ?? '';
        $display_payment_type = ($payment_type === 'Card') 
            ? 'Credit / Debit Card' 
            : (($payment_type === 'Cash') ? 'Cash' : 'Credit / Debit Card');

        $total_amount = (float)($b['total_amount'] ?? $b['dest_price'] ?? 0);
?>

<div class="modal fade" id="ticketModal<?= $bk_id; ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-xl">
        <div class="modal-content rounded-4 border-0 shadow-lg overflow-hidden">
            <div class="modal-header border-0 bg-white pb-0">
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body ticket-modal-body">
                <div class="modal-stepper">
                    <div class="modal-step"><div class="modal-circle">✓</div> Passenger</div>
                    <div class="modal-line"></div>
                    <div class="modal-step"><div class="modal-circle">✓</div> Payment</div>
                    <div class="modal-line"></div>
                    <div class="modal-step"><div class="modal-circle">✓</div> Confirmation</div>
                </div>

                <div class="modal-container-grid">
                    <main class="modal-card">
                        <?php if ($is_paid): ?>
                            <div class="modal-success">
                                <div class="modal-success-icon">✓</div>
                                <div>
                                    <h2 class="fs-6 fw-bold mb-0">Your booking is confirmed!</h2>
                                    <p class="small text-muted mb-0">Your payment has been successfully processed.</p>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="modal-pending">
                                <div class="modal-pending-icon">!</div>
                                <div>
                                    <h2 class="fs-6 fw-bold mb-0">Payment Pending</h2>
                                    <p class="small text-muted mb-0">Your booking has been reserved, waiting for payment completion.</p>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="modal-label">BOOKING INFORMATION</div>
                        <h1 class="fs-4 fw-bold mb-3">Booking Details</h1>

                        <div class="modal-details-grid">
                            <div class="modal-detail"><span>Passenger</span><strong><?= htmlspecialchars($passenger['name'] ?? $user['name']) ?></strong></div>
                            <div class="modal-detail"><span>Seat Number</span><strong><?= htmlspecialchars($passenger['seat_number'] ?? 'A12') ?></strong></div>
                            <div class="modal-detail"><span>Booking Number</span><strong>#<?= $bk_id ?></strong></div>
                            <div class="modal-detail"><span>Transaction ID</span><strong>TRX-<?= str_pad($trans_id, 5, "0", STR_PAD_LEFT) ?></strong></div>
                            <div class="modal-detail"><span>Payment Method</span><strong><?= htmlspecialchars($display_payment_type) ?></strong></div>
                            <div class="modal-detail">
                                <span>Payment Status</span>
                                <strong class="<?= $is_paid ? 'modal-paid' : 'modal-pending-status' ?>"><?= htmlspecialchars($payment_status) ?></strong>
                            </div>
                        </div>

                        <div class="modal-transaction">
                            <div class="modal-transaction-title">
                                <div>
                                    <div class="modal-label">TRANSACTION</div>
                                    <h2 class="fs-6 fw-bold mb-0">Transaction Details</h2>
                                </div>
                                <span class="modal-badge <?= $is_paid ? 'modal-badge-paid' : 'modal-badge-pending' ?>">
                                    <?= $is_paid ? 'Paid' : 'Pending' ?>
                                </span>
                            </div>

                            <div class="modal-table header">
                                <span>Passenger</span><span>Route</span><span>Seat</span><span>Price</span><span>Qty</span><span>Subtotal</span>
                            </div>

                            <div class="modal-table">
                                <span><?= htmlspecialchars($passenger['name'] ?? $user['name']) ?></span>
                                <span><?= htmlspecialchars($b['pergi_origin_name'] ?? '-') ?> → <?= htmlspecialchars($b['pergi_dest_name'] ?? '-') ?></span>
                                <span><?= htmlspecialchars($passenger['seat_number'] ?? 'A12') ?></span>
                                <span><?= rupiah($total_amount) ?></span>
                                <span>1</span>
                                <span><?= rupiah($total_amount) ?></span>
                            </div>

                            <div class="modal-table total">
                                <span>Total</span>
                                <strong><?= rupiah($total_amount) ?></strong>
                            </div>
                        </div>

                        <?php if ($is_paid): ?>
                            <div class="modal-ticket" id="travelTicket_<?= $bk_id; ?>">
                                <div class="w-100">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <div class="modal-label text-primary fw-bold" style="font-size: 11px;">
                                            <i class="bi bi-airplane-fill me-1 fs-6"></i> TRAVEL E-TICKET
                                        </div>
                                        <span class="badge bg-primary text-white px-2 py-1" style="font-size: 10px; border-radius: 6px;">Economy Class</span>
                                    </div>
                                    <h2 class="fs-5 fw-bold mb-3">
                                        <?= htmlspecialchars($b['pergi_origin_name'] ?? '-') ?> &rarr; <?= htmlspecialchars($b['pergi_dest_name'] ?? '-') ?>
                                    </h2>
                                    <div class="modal-ticket-info">
                                        <div><span>Passenger</span><strong><?= htmlspecialchars($passenger['name'] ?? $user['name']) ?></strong></div>
                                        <div><span>Departure Date</span><strong><?= tanggal($b['pergi_travel_date'] ?? null) ?></strong></div>
                                        <div><span>Time</span><strong><?= waktu($b['pergi_dep_date'] ?? null) ?> WIB</strong></div>
                                        <div><span>Seat No.</span><strong class="text-primary fs-6"><?= htmlspecialchars($passenger['seat_number'] ?? 'A12') ?></strong></div>
                                    </div>
                                </div>
                                <div class="modal-qr-wrapper ms-3">
                                    <div id="qrcode_<?= $bk_id; ?>"></div>
                                </div>
                            </div>

                            <button class="modal-download" type="button" onclick="downloadTicket_<?= $bk_id; ?>()">
                                <i class="bi bi-download me-1"></i> Download E-Ticket (PNG)
                            </button>
                        <?php else: ?>
                            <div class="modal-next-steps">
                                <div class="fw-bold text-warning-emphasis small mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Next Steps</div>
                                <ol class="small mb-0 ps-3">
                                    <li>Please pay the exact amount at the counter / agent.</li>
                                    <li>Show your booking number: <strong>#<?= $bk_id ?></strong>.</li>
                                    <li>After payment, your ticket will be issued automatically.</li>
                                </ol>
                            </div>
                        <?php endif; ?>
                    </main>

                    <aside class="modal-summary">
                        <h2 class="fs-6 fw-bold mb-3">Booking Summary</h2>
                        <div class="modal-route">
                            <div><small>FROM</small><strong><?= htmlspecialchars($b['pergi_origin_name'] ?? '-') ?></strong></div>
                            <b>→</b>
                            <div><small>TO</small><strong><?= htmlspecialchars($b['pergi_dest_name'] ?? '-') ?></strong></div>
                        </div>

                        <div class="modal-summary-row mt-3">
                            <span>Departure</span>
                            <strong><?= tanggal($b['pergi_travel_date'] ?? null) ?> · <?= waktu($b['pergi_dep_date'] ?? null) ?></strong>
                        </div>
                        <div class="modal-summary-row">
                            <span>Payment</span>
                            <strong><?= htmlspecialchars($display_payment_type) ?></strong>
                        </div>
                        <hr class="my-2">
                        <div class="modal-total-price mt-2">
                            <span>Total Price</span>
                            <strong><?= rupiah($total_amount) ?></strong>
                        </div>
                    </aside>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
<?php if ($is_paid): ?>
document.addEventListener("DOMContentLoaded", function() {
    const qrElement = document.getElementById("qrcode_<?= $bk_id; ?>");
    if (qrElement) {
        new QRCode(qrElement, {
            text: "TRAVEL-BOOKING-<?= $bk_id; ?>",
            width: 90,
            height: 90,
            colorDark: "#17243a",
            colorLight: "#ffffff",
            correctLevel: QRCode.CorrectLevel.M
        });
    }
});

function downloadTicket_<?= $bk_id; ?>() {
    const ticket = document.getElementById("travelTicket_<?= $bk_id; ?>");
    if (!ticket) return;
    html2canvas(ticket, { scale: 3, backgroundColor: "#ffffff", useCORS: true }).then(function(canvas) {
        const link = document.createElement("a");
        link.download = "Travel_Ticket_Booking_<?= $bk_id; ?>.png";
        link.href = canvas.toDataURL("image/png");
        link.click();
    });
}
<?php endif; ?>
</script>

<?php 
    endwhile; 
endif; 
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    function switchPaymentTab(method) {
        document.getElementById('paymentMethodInput').value = method;
        const btnCard = document.getElementById('btnTabCard');
        const btnCash = document.getElementById('btnTabCash');
        const cardFields = document.getElementById('creditCardFields');
        const cashFields = document.getElementById('cashInfoFields');

        if (method === 'Card') {
            btnCard.classList.add('active');
            btnCash.classList.remove('active');
            cardFields.classList.remove('d-none');
            cashFields.classList.add('d-none');
        } else {
            btnCash.classList.add('active');
            btnCard.classList.remove('active');
            cashFields.classList.remove('d-none');
            cardFields.classList.add('d-none');
        }
    }

    function updateSummary() {
        const destSelect = document.getElementById('destSelect');
        const selectedOption = destSelect.options[destSelect.selectedIndex];
        const placeName = selectedOption.getAttribute('data-name');
        const placeLoc  = selectedOption.getAttribute('data-location');
        const placeCat  = selectedOption.getAttribute('data-category');
        const placeImg  = selectedOption.getAttribute('data-img');
        const unitPrice = parseFloat(selectedOption.getAttribute('data-price') || 0);

        const guests    = Math.max(1, parseInt(document.getElementById('guestCountInput').value || 1));
        const tripType  = document.getElementById('tripTypeSelect').value;
        const classType = document.getElementById('classSelect') ? document.getElementById('classSelect').value : 'Economy';
        const travelDate = document.getElementById('travelDateInput').value;

        // Tampilkan Return Date jika RoundTrip
        const returnRow = document.getElementById('returnDateRow');
        if (tripType === 'RoundTrip') {
            returnRow.classList.remove('d-none');
        } else {
            returnRow.classList.add('d-none');
        }

        // Update Card Kanan
        document.getElementById('summaryPlaceName').textContent = placeName;
        document.getElementById('summaryPlaceLoc').textContent  = placeLoc;
        document.getElementById('summaryCategory').textContent  = `${placeCat} • Instant Confirmation`;
        document.getElementById('summaryPlaceImg').src          = placeImg;
        document.getElementById('summaryGuests').textContent    = `${guests} guest${guests > 1 ? 's' : ''}`;
        document.getElementById('summaryTripType').textContent  = tripType === 'RoundTrip' ? 'Round Trip' : 'One Way';

        if (travelDate) {
            const dt = new Date(travelDate);
            document.getElementById('summaryDepDate').textContent = dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        }

        // Hitung Harga
        const tripMult  = (tripType === 'RoundTrip') ? 2 : 1;
        const classMult = (classType === 'First') ? 1.5 : ((classType === 'Business') ? 1.25 : 1);
        const total = unitPrice * guests * tripMult * classMult;

        const fmtUnit  = new Intl.NumberFormat('id-ID').format(unitPrice * classMult);
        const fmtTotal = new Intl.NumberFormat('id-ID').format(total);

        document.getElementById('priceFormulaLabel').textContent = `Rp ${fmtUnit} x ${guests} guests${tripType === 'RoundTrip' ? ' (PP)' : ''}`;
        document.getElementById('priceBaseTotal').textContent    = `Rp ${fmtTotal}`;
        document.getElementById('priceGrandTotal').textContent   = `Rp ${fmtTotal}`;
    }

    document.addEventListener('DOMContentLoaded', updateSummary);
</script>
</body>
</html>