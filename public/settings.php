<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

header('Cache-Control: no-store');
$user   = require_login();
$userId = (int) $user['id'];

$name           = $user['full_name'];
$profileErrors  = [];
$passwordErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(403);
        exit('Invalid request.');
    }
    $action = post_string('action');

    if ($action === 'update_profile') {
        $name = trim(post_string('full_name'));
        $error = validate_full_name($name);
        if ($error !== null) {
            $profileErrors[] = $error;
        } else {
            db()->prepare('UPDATE users SET full_name = ? WHERE id = ?')->execute([$name, $userId]);
            set_flash('success', 'Your name has been updated.');
            redirect('/settings.php');
        }
    } elseif ($action === 'change_password') {
        $attemptKey = 'pwchange:' . $userId;
        if (failed_attempts_for_email($attemptKey) >= MAX_FAILED_PER_EMAIL) {
            $passwordErrors[] = 'Too many incorrect attempts. Please wait ' . LOCKOUT_MINUTES . ' minutes and try again.';
        } else {
            $current = post_string('current_password');
            $new     = post_string('new_password');
            $confirm = post_string('confirm_password');

            $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
            $stmt->execute([$userId]);
            $hash = (string) $stmt->fetchColumn();

            if ($current === '' || strlen($current) > 128 || !password_verify($current, $hash)) {
                record_login_attempt($attemptKey, client_ip(), false);
                $passwordErrors[] = 'Your current password is incorrect.';
            } else {
                $passwordErrors = validate_new_password($new, $confirm);
                if (!$passwordErrors && hash_equals($current, $new)) {
                    $passwordErrors[] = 'Your new password must be different from your current password.';
                }
                if (!$passwordErrors) {
                    change_password($userId, $new);
                    db()->prepare('DELETE FROM login_attempts WHERE email = ? AND was_successful = 0')->execute([$attemptKey]);
                    set_flash('success', 'Password changed. Any other devices have been logged out.');
                    redirect('/settings.php');
                }
            }
        }
    }
}

$pageTitle = 'Account settings';
require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <?php $accountTab = 'settings'; require __DIR__ . '/../src/partials/account_nav.php'; ?>
  <h1 class="page-title">Account settings</h1>

  <section class="section form-narrow">
    <h2 class="section-title">Profile</h2>
    <?php if ($profileErrors): ?>
      <div class="alert alert-error" role="alert"><ul>
        <?php foreach ($profileErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
      </ul></div>
    <?php endif; ?>
    <form method="post" action="/settings.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_profile">
      <div class="form-group">
        <label for="full_name">Full name</label>
        <input type="text" id="full_name" name="full_name" value="<?= e($name) ?>" maxlength="100" autocomplete="name" required>
      </div>
      <div class="form-group">
        <label for="email">Email address</label>
        <input type="email" id="email" value="<?= e($user['email']) ?>" disabled>
        <div class="form-hint">Email changes are not available in this prototype because they need email verification.</div>
      </div>
      <button type="submit" class="btn btn-primary">Save name</button>
    </form>
  </section>

  <section class="section form-narrow">
    <h2 class="section-title">Change password</h2>
    <?php if ($passwordErrors): ?>
      <div class="alert alert-error" role="alert"><ul>
        <?php foreach ($passwordErrors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
      </ul></div>
    <?php endif; ?>
    <form method="post" action="/settings.php">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="change_password">
      <div class="form-group">
        <label for="current_password">Current password</label>
        <input type="password" id="current_password" name="current_password" maxlength="128" autocomplete="current-password" required>
      </div>
      <div class="form-group">
        <label for="new_password">New password</label>
        <input type="password" id="new_password" name="new_password" minlength="8" maxlength="128" autocomplete="new-password" required>
        <div class="form-hint">At least 8 characters, with a letter and a number.</div>
      </div>
      <div class="form-group">
        <label for="confirm_password">Confirm new password</label>
        <input type="password" id="confirm_password" name="confirm_password" minlength="8" maxlength="128" autocomplete="new-password" required>
      </div>
      <button type="submit" class="btn btn-primary">Change password</button>
      <p class="security-note">For your protection, changing your password logs you out on all your other devices.</p>
    </form>
  </section>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
