<?php
session_start();
require_once 'koneksi.php';

$error = '';

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($email) || empty($password)) {
        $error = 'Silakan isi email dan password Anda!';
    } else {
        $sql  = "SELECT * FROM users WHERE email = ? LIMIT 1";
        $stmt = $conn->prepare($sql);

        if ($stmt) {
            $stmt->bind_param("s", $email);
            $stmt->execute();
            
            $result = $stmt->get_result();
            $user   = $result->fetch_assoc();

            if ($user) {
                if (password_verify($password, $user['password']) || $password === $user['password']) {
                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['name']    = $user['name'];
                    $_SESSION['email']   = $user['email'];

                    $stmt->close();
                    header('Location: index2.php');
                    exit;
                } else {
                    $error = 'Email atau password yang Anda masukkan salah!';
                }
            } else {
                $error = 'Email atau password yang Anda masukkan salah!';
            }
            $stmt->close();
        } else {
            $error = 'Terjadi kesalahan sistem. Silakan coba lagi nanti.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - Travel Explore & Tours</title>
  
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">

  <style>
    :root {
      --teal-primary: #138896;
      --teal-dark: #0c4a54;
      --dark-btn: #16181d;
      --text-dark: #1e293b;
      --text-muted: #94a3b8;
    }

    body {
      font-family: 'Poppins', sans-serif;
      background-color: #ffffff;
      color: var(--text-dark);
      overflow-x: hidden;
    }

    .left-hero-panel {
      position: relative;
      min-height: 100vh;
      background-image: linear-gradient(180deg, rgba(12, 74, 84, 0.25) 0%, rgba(10, 25, 30, 0.78) 100%),
                        url('https://images.unsplash.com/photo-1537996194471-e657df975ab4?auto=format&fit=crop&w=1400&q=85');
      background-size: cover;
      background-position: center;
      padding: 40px 48px;
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      color: #ffffff;
    }

    .brand-pill {
      display: inline-flex;
      align-items: center;
      gap: 12px;
      text-decoration: none;
      color: #ffffff;
      font-weight: 700;
      font-size: 1.35rem;
    }

    .brand-circle-icon {
      width: 40px;
      height: 40px;
      background-color: #ffffff;
      color: var(--teal-dark);
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.15rem;
      box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }

    .hero-caption h2 {
      font-size: 2.35rem;
      font-weight: 600;
      line-height: 1.25;
      margin-bottom: 12px;
    }

    .hero-caption p {
      font-size: 0.92rem;
      color: rgba(255, 255, 255, 0.85);
      max-width: 360px;
      line-height: 1.6;
      margin-bottom: 22px;
    }

    /* Slider Indicator Dots (seperti di kiri bawah referensi) */
    .slider-dots {
      display: flex;
      align-items: center;
      gap: 6px;
    }
    .slider-dots span {
      height: 5px;
      width: 5px;
      background-color: rgba(255, 255, 255, 0.45);
      border-radius: 50px;
      display: inline-block;
    }
    .slider-dots span.active {
      width: 28px;
      background-color: #ffffff;
    }

    .right-form-panel {
      min-height: 100vh;
      background-color: #ffffff;
      padding: 36px 48px;
      display: flex;
      flex-direction: column;
    }

    .top-signin-pill {
      background-color: var(--dark-btn);
      color: #ffffff;
      font-size: 0.82rem;
      font-weight: 500;
      padding: 9px 26px;
      border-radius: 50px;
      text-decoration: none;
      transition: 0.25s;
    }
    .top-signin-pill:hover {
      background-color: var(--teal-primary);
      color: #ffffff;
    }

    .welcome-title {
      font-size: 1.85rem;
      font-weight: 700;
      color: var(--text-dark);
      margin-bottom: 4px;
    }

    .welcome-sub {
      font-size: 0.85rem;
      color: var(--text-muted);
      margin-bottom: 32px;
    }

    .form-label-modern {
      font-size: 0.8rem;
      font-weight: 500;
      color: #64748b;
      margin-bottom: 6px;
    }

    .input-modern {
      border: 1.5px solid #cbd5e1;
      border-radius: 10px;
      padding: 11px 15px;
      font-size: 0.9rem;
      color: var(--text-dark);
      transition: all 0.2s;
    }
    .input-modern:focus {
      border-color: var(--text-dark);
      box-shadow: 0 0 0 3px rgba(30, 41, 59, 0.08);
    }

    .password-wrapper {
      position: relative;
    }
    .toggle-password-btn {
      position: absolute;
      right: 14px;
      top: 50%;
      transform: translateY(-50%);
      background: none;
      border: none;
      color: #64748b;
      cursor: pointer;
      padding: 0;
    }

    .form-check-input:checked {
      background-color: var(--dark-btn);
      border-color: var(--dark-btn);
    }

    .btn-login-dark {
      background-color: var(--dark-btn);
      color: #ffffff;
      border: none;
      border-radius: 10px;
      padding: 12px;
      font-weight: 600;
      font-size: 0.92rem;
      transition: all 0.25s;
    }
    .btn-login-dark:hover {
      background-color: var(--teal-primary);
      color: #ffffff;
      transform: translateY(-1px);
    }

    /* Divider Instant Login */
    .divider-text {
      display: flex;
      align-items: center;
      text-align: center;
      color: var(--text-muted);
      font-size: 0.78rem;
      margin: 26px 0 20px;
    }
    .divider-text::before,
    .divider-text::after {
      content: '';
      flex: 1;
      border-bottom: 1px solid #e2e8f0;
    }
    .divider-text:not(:empty)::before {
      margin-right: 14px;
    }
    .divider-text:not(:empty)::after {
      margin-left: 14px;
    }

    .btn-social {
      border: 1px solid #e2e8f0;
      background-color: #ffffff;
      color: #334155;
      border-radius: 10px;
      padding: 10px 14px;
      font-size: 0.82rem;
      font-weight: 500;
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      text-decoration: none;
      transition: 0.2s;
    }
    .btn-social:hover {
      background-color: #f8fafc;
      border-color: #cbd5e1;
      color: var(--text-dark);
    }

    @media (max-width: 991.98px) {
      .left-hero-panel {
        min-height: 300px;
        padding: 28px;
      }
      .hero-caption h2 {
        font-size: 1.75rem;
      }
      .right-form-panel {
        min-height: auto;
        padding: 36px 24px;
      }
    }
  </style>
</head>
<body>

  <div class="container-fluid p-0">
    <div class="row g-0 min-vh-100">
      
      <div class="col-lg-6 left-hero-panel">
        <div>
          <a href="index.php" class="brand-pill">
            <div class="brand-circle-icon">
              <i class="fa-solid fa-compass"></i>
            </div>
            <span>Travel</span>
          </a>
        </div>

        <div class="hero-caption">
          <h2>Find your dream trip</h2>
          <p>
            Explore breathtaking Indonesian islands and book your unforgettable tour in just a few clicks.
          </p>
          <div class="slider-dots">
            <span class="active"></span>
            <span></span>
            <span></span>
          </div>
        </div>
      </div>

      <div class="col-lg-6 right-form-panel">
        
        <div class="d-flex justify-content-end mb-4">
          <a href="index.php" class="top-signin-pill">Home</a>
        </div>

        <div class="my-auto mx-auto w-100" style="max-width: 420px;">
          <h1 class="welcome-title">Welcome Back to Travel!</h1>
          <p class="welcome-sub">Sign in your account</p>

          <?php if (!empty($error)): ?>
            <div class="alert alert-danger py-2 px-3 rounded-3 small mb-3" role="alert">
              <i class="fa-solid fa-circle-exclamation me-1"></i> <?= htmlspecialchars($error); ?>
            </div>
          <?php endif; ?>

          <form action="" method="POST">
            <div class="mb-3">
              <label class="form-label-modern">Your Email</label>
              <input type="text" name="username" class="form-control input-modern" placeholder="name@example.com" required autocomplete="off">
            </div>

            <div class="mb-3">
              <label class="form-label-modern">Password</label>
              <div class="password-wrapper">
                <input type="password" name="password" id="passwordInput" class="form-control input-modern pe-5" placeholder="••••••••" required>
                <button type="button" class="toggle-password-btn" onclick="togglePassword()" title="Show/Hide Password">
                  <i class="fa-regular fa-eye" id="eyeIcon"></i>
                </button>
              </div>
            </div>

            <div class="d-flex justify-content-between align-items-center mb-4">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" id="rememberMe" checked>
                <label class="form-check-label small text-dark fw-medium" for="rememberMe" style="font-size: 0.8rem;">
                  Remember Me
                </label>
              </div>
              <a href="#" class="text-decoration-none small" style="color: var(--text-muted); font-size: 0.8rem;">Forgot Password?</a>
            </div>

            <button type="submit" class="btn btn-login-dark w-100">Login</button>

            <div class="divider-text">Instant Login</div>

            <div class="row g-2 mb-4">
              <div class="col-6">
                <a href="#" class="btn-social">
                  <i class="fa-brands fa-google text-danger"></i> Continue with Google
                </a>
              </div>
              <div class="col-6">
                <a href="#" class="btn-social">
                  <i class="fa-brands fa-facebook text-primary"></i> Continue with Facebook
                </a>
              </div>
            </div>

            <div class="text-center small" style="color: var(--text-muted); font-size: 0.82rem;">
              Don't have any account? <a href="register.php" class="text-decoration-none fw-semibold" style="color: var(--teal-primary);">Register</a>
            </div>
          </form>
        </div>

      </div>

    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    function togglePassword() {
      const pwdInput = document.getElementById('passwordInput');
      const eyeIcon = document.getElementById('eyeIcon');
      if (pwdInput.type === 'password') {
        pwdInput.type = 'text';
        eyeIcon.classList.remove('fa-eye');
        eyeIcon.classList.add('fa-eye-slash');
      } else {
        pwdInput.type = 'password';
        eyeIcon.classList.remove('fa-eye-slash');
        eyeIcon.classList.add('fa-eye');
      }
    }
  </script>
</body>
</html>