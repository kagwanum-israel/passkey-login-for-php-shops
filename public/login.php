<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

if (current_user() !== null) {
    redirect('/dashboard.php');
}

$errors = [];
$email  = trim(post_string('email'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(403);
        $errors[] = 'Your session expired or the form was invalid. Please try again.';
    } else {
        $ip     = client_ip();
        $result = authenticate($email, post_string('password'), $ip);
        if ($result['ok']) {
            login_user($result['user_id']);
            redirect('/dashboard.php');
        }
        $errors[] = $result['error'];
    }
}

$pageTitle = 'Login';
require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <div class="auth-card">
    <h1>Welcome back</h1>
    <p class="auth-sub">Log in to your Passkey Shop account.</p>

    <?php if ($errors): ?>
      <div class="alert alert-error" role="alert"><ul>
        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
      </ul></div>
    <?php endif; ?>

    <form method="post" action="/login.php">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="email">Email address</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" maxlength="255" autocomplete="username" required>
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" maxlength="128" autocomplete="current-password" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Log in</button>
    </form>

    <p class="auth-links"><a href="/forgot-password.php">Forgot your password?</a></p>
    <div class="divider">or</div>
    <button type="button" id="passkey-login" class="btn btn-outline btn-block">🔐 Log in with a passkey</button>
    <div id="passkey-status" role="alert" hidden></div>
    <p class="auth-links">New here? <a href="/register.php">Create an account</a></p>
  </div>
</main>
<script src="/assets/js/passkeys.js" defer></script>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
