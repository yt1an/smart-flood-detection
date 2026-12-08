<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

if (current_user()) {
    header('Location: index.php');
    exit;
}

$error = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Please enter both username and password.';
    } else {
        try {
            $pdo = get_pdo();
            $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $user = $stmt->fetch();

            if (!$user || !password_verify($password, $user['password_hash'])) {
                $error = 'Invalid username or password.';
            } elseif ($user['status'] !== 'active') {
                $error = 'Your account is inactive. Contact an administrator.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user'] = [
                    'id'        => (int)$user['id'],
                    'full_name' => $user['full_name'],
                    'username'  => $user['username'],
                    'email'     => $user['email'],
                    'role'      => $user['role'],
                ];
                header('Location: index.php');
                exit;
            }
        } catch (Throwable $e) {
            $error = 'Database connection error. Please ensure MySQL (port 3307) is running.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sign In - Smart Flood Detection and Early Warning System</title>
  <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body class="login-page">
  <main class="login-wrapper">
    <section class="login-card" aria-label="System Sign In">
      <div class="login-logo-circle">
        <img src="images/logo-placeholder.png" alt="Smart Flood Detection System Logo" class="login-logo-img">
      </div>

      <header class="login-header">
        <h1 class="login-title">Smart Flood Detection and Early Warning</h1>
        <p class="login-subtitle">System - Content Management System</p>
      </header>

      <?php if ($error !== ''): ?>
        <div class="login-error" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form class="login-form" action="login.php" method="post">
        <div class="login-field">
          <label for="username" class="login-label">Username</label>
          <input type="text" id="username" name="username" class="login-input" value="<?= e($username) ?>" placeholder="Enter your username" autocomplete="username" required>
        </div>

        <div class="login-field">
          <label for="password" class="login-label">Password</label>
          <input type="password" id="password" name="password" class="login-input" placeholder="Enter your password" autocomplete="current-password" required>
        </div>

        <button type="submit" class="login-submit-btn">Sign In</button>
      </form>
    </section>
  </main>
</body>
</html>
