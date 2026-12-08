<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';

$user = require_login();
$pdo = get_pdo();

$flashSuccess = '';
$flashError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'update_profile') {
            $fullName = trim((string)($_POST['full_name'] ?? ''));
            $username = trim((string)($_POST['username'] ?? ''));
            $email    = trim((string)($_POST['email'] ?? ''));
            $newPass  = (string)($_POST['new_password'] ?? '');
            $confPass = (string)($_POST['confirm_password'] ?? '');

            if ($fullName === '' || $username === '' || $email === '') {
                $flashError = 'Full name, username, and email are required.';
            } elseif ($newPass !== '' && $newPass !== $confPass) {
                $flashError = 'New password and confirmation do not match.';
            } elseif ($newPass !== '' && strlen($newPass) < 6) {
                $flashError = 'New password must be at least 6 characters.';
            } else {
                if ($newPass !== '') {
                    $hash = password_hash($newPass, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare(
                        'UPDATE users SET full_name = ?, username = ?, email = ?, password_hash = ? WHERE id = ?'
                    );
                    $stmt->execute([$fullName, $username, $email, $hash, $user['id']]);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE users SET full_name = ?, username = ?, email = ? WHERE id = ?'
                    );
                    $stmt->execute([$fullName, $username, $email, $user['id']]);
                }

                $_SESSION['user']['full_name'] = $fullName;
                $_SESSION['user']['username']  = $username;
                $_SESSION['user']['email']     = $email;
                $user = $_SESSION['user'];

                $flashSuccess = 'Profile updated successfully.';
            }
        } elseif ($action === 'add_user') {
            $fullName = trim((string)($_POST['new_full_name'] ?? ''));
            $username = trim((string)($_POST['new_username'] ?? ''));
            $email    = trim((string)($_POST['new_email'] ?? ''));
            $role     = (string)($_POST['new_role'] ?? 'operator');
            $password = (string)($_POST['new_user_password'] ?? '');

            if (!in_array($role, ['admin', 'operator'], true)) {
                $role = 'operator';
            }

            if ($fullName === '' || $username === '' || $email === '' || strlen($password) < 6) {
                $flashError = 'All fields are required and password must be at least 6 characters.';
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare(
                    'INSERT INTO users (full_name, username, password_hash, email, role, status)
                     VALUES (?, ?, ?, ?, ?, "active")'
                );
                $stmt->execute([$fullName, $username, $hash, $email, $role]);
                $flashSuccess = "User {$username} added successfully.";
            }
        } elseif ($action === 'toggle_status') {
            $targetId = (int)($_POST['user_id'] ?? 0);
            if ($targetId === (int)$user['id']) {
                $flashError = 'You cannot deactivate your own active session.';
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE users SET status = IF(status = "active", "inactive", "active") WHERE id = ?'
                );
                $stmt->execute([$targetId]);
                $flashSuccess = 'User status updated.';
            }
        } elseif ($action === 'delete_user') {
            $targetId = (int)($_POST['user_id'] ?? 0);
            if ($targetId === (int)$user['id']) {
                $flashError = 'You cannot delete your own account while logged in.';
            } else {
                $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
                $stmt->execute([$targetId]);
                $flashSuccess = 'User removed.';
            }
        }
    } catch (PDOException $e) {
        if ((int)($e->errorInfo[1] ?? 0) === 1062) {
            $flashError = 'Username or email address already exists.';
        } else {
            $flashError = 'Database error while updating account settings.';
        }
    }
}

$usersList = $pdo->query(
    'SELECT id, full_name, username, email, role, status FROM users ORDER BY id ASC'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Account Settings - Smart Flood Detection and Early Warning System</title>
  <link rel="stylesheet" href="assets/css/styles.css">
</head>
<body>
  <div class="dashboard-shell">
    <!-- Left Vertical Sidebar -->
    <aside class="sidebar" aria-label="Primary Navigation">
      <div class="sidebar-top">
        <header class="sidebar-header">
          <h1 class="system-title">Smart Flood Detection and Early Warning System</h1>
          <p class="system-subtitle">Content Management System</p>
        </header>

        <nav class="sidebar-nav">
          <ul class="nav-list">
            <li class="nav-item">
              <a href="index.php" class="nav-link">
                <img src="images/icon-dashboard.png" alt="Dashboard icon" class="nav-icon">
                <span>Dashboard</span>
              </a>
            </li>
            <li class="nav-item">
              <a href="monitoring.php" class="nav-link">
                <img src="images/icon-monitoring.png" alt="Monitoring icon" class="nav-icon">
                <span>Monitoring</span>
              </a>
            </li>
            <li class="nav-item">
              <a href="history.php" class="nav-link">
                <img src="images/icon-history.png" alt="History icon" class="nav-icon">
                <span>History</span>
              </a>
            </li>
            <li class="nav-item">
              <a href="settings.php" class="nav-link active" aria-current="page">
                <img src="images/icon-settings.png" alt="Account Settings icon" class="nav-icon">
                <span>Account Settings</span>
              </a>
            </li>
          </ul>
        </nav>
      </div>

      <footer class="sidebar-footer">
        <a href="logout.php" class="logout-btn">Logout</a>
      </footer>
    </aside>

    <!-- Main Content Area -->
    <main class="main-content">
      <!-- Top Bar -->
      <header class="top-bar">
        <h2 class="current-date"><?= e(date('l, F j, Y')) ?></h2>

        <div class="user-profile">
          <img src="images/avatar-placeholder.png" alt="User avatar for <?= e($user['full_name']) ?>" class="user-avatar">
          <div class="user-meta">
            <span class="user-name"><?= e($user['full_name']) ?></span>
            <span class="user-id"><?= e(ucfirst($user['role'])) ?></span>
          </div>
        </div>
      </header>

      <?php if ($flashSuccess !== ''): ?>
        <div class="flash-banner flash-banner--success" role="status"><?= e($flashSuccess) ?></div>
      <?php endif; ?>
      <?php if ($flashError !== ''): ?>
        <div class="flash-banner flash-banner--error" role="alert"><?= e($flashError) ?></div>
      <?php endif; ?>

      <!-- Two Side-by-Side Outlined Lavender Cards -->
      <section class="settings-grid" aria-label="Account Settings and User Management">
        <!-- Left Card: My Profile & Password -->
        <article class="detail-panel">
          <header class="detail-panel__header">
            <h3 class="detail-panel__title">My Profile &amp; Password</h3>
          </header>

          <form class="profile-form" action="settings.php" method="post">
            <input type="hidden" name="action" value="update_profile">

            <div class="profile-avatar-row">
              <img src="images/avatar-placeholder.png" alt="Profile avatar preview" class="profile-avatar-lg">
              <div class="profile-avatar-info">
                <p class="profile-avatar-name"><?= e($user['full_name']) ?></p>
                <p class="profile-avatar-role"><?= e(ucfirst($user['role'])) ?></p>
              </div>
            </div>

            <div class="form-group">
              <label for="full-name" class="form-label">Full Name</label>
              <input type="text" id="full-name" name="full_name" class="form-control" value="<?= e($user['full_name']) ?>" required>
            </div>

            <div class="form-group">
              <label for="profile-username" class="form-label">Username</label>
              <input type="text" id="profile-username" name="username" class="form-control" value="<?= e($user['username']) ?>" required>
            </div>

            <div class="form-group">
              <label for="profile-email" class="form-label">Email Address</label>
              <input type="email" id="profile-email" name="email" class="form-control" value="<?= e($user['email']) ?>" required>
            </div>

            <div class="form-group">
              <label for="new-password" class="form-label">New Password (leave blank to keep current)</label>
              <input type="password" id="new-password" name="new_password" class="form-control" placeholder="Enter new password">
            </div>

            <div class="form-group">
              <label for="confirm-password" class="form-label">Confirm Password</label>
              <input type="password" id="confirm-password" name="confirm_password" class="form-control" placeholder="Confirm new password">
            </div>

            <div class="form-footer-actions">
              <button type="submit" class="btn btn--primary">Save Changes</button>
            </div>
          </form>
        </article>

        <!-- Right Card: CMS User Management -->
        <article class="detail-panel">
          <header class="detail-panel__header panel-header-inline">
            <h3 class="detail-panel__title">CMS User Management</h3>
          </header>

          <details class="add-user-details">
            <summary class="btn btn--primary btn--sm">+ Add User</summary>
            <form class="add-user-form" action="settings.php" method="post">
              <input type="hidden" name="action" value="add_user">
              <div class="add-user-grid">
                <div class="form-group">
                  <label for="new-full-name" class="form-label">Full Name</label>
                  <input type="text" id="new-full-name" name="new_full_name" class="form-control" required>
                </div>
                <div class="form-group">
                  <label for="new-username" class="form-label">Username</label>
                  <input type="text" id="new-username" name="new_username" class="form-control" required>
                </div>
                <div class="form-group">
                  <label for="new-email" class="form-label">Email</label>
                  <input type="email" id="new-email" name="new_email" class="form-control" required>
                </div>
                <div class="form-group">
                  <label for="new-role" class="form-label">Role</label>
                  <select id="new-role" name="new_role" class="form-control">
                    <option value="operator" selected>Operator</option>
                    <option value="admin">Admin</option>
                  </select>
                </div>
                <div class="form-group">
                  <label for="new-user-password" class="form-label">Password</label>
                  <input type="password" id="new-user-password" name="new_user_password" class="form-control" placeholder="Min 6 chars" required>
                </div>
              </div>
              <div class="form-footer-actions">
                <button type="submit" class="btn btn--primary btn--sm">Create User</button>
              </div>
            </form>
          </details>

          <div class="table-responsive">
            <table class="cms-table">
              <thead>
                <tr>
                  <th>User ID</th>
                  <th>Name</th>
                  <th>Username</th>
                  <th>Role</th>
                  <th>Status</th>
                  <th>Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($usersList as $u): ?>
                  <tr>
                    <td>USR-<?= e(str_pad((string)$u['id'], 3, '0', STR_PAD_LEFT)) ?></td>
                    <td><?= e($u['full_name']) ?></td>
                    <td><?= e($u['username']) ?></td>
                    <td><?= e(ucfirst($u['role'])) ?></td>
                    <td>
                      <span class="status-badge <?= $u['status'] === 'active' ? 'status-badge--normal' : 'status-badge--warning' ?>">
                        <?= e(ucfirst($u['status'])) ?>
                      </span>
                    </td>
                    <td class="table-actions">
                      <form action="settings.php" method="post" class="inline-action-form">
                        <input type="hidden" name="action" value="toggle_status">
                        <input type="hidden" name="user_id" value="<?= e((string)$u['id']) ?>">
                        <button type="submit" class="text-action-btn">
                          <?= $u['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                        </button>
                      </form>
                      <form action="settings.php" method="post" class="inline-action-form">
                        <input type="hidden" name="action" value="delete_user">
                        <input type="hidden" name="user_id" value="<?= e((string)$u['id']) ?>">
                        <button type="submit" class="text-action-btn text-action-btn--danger">Remove</button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </article>
      </section>
    </main>
  </div>
</body>
</html>
