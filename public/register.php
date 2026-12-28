<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

if (current_user() !== null) {
    redirect('/dashboard.php');
}

$errors = [];
$name   = '';
$email  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name  = trim(post_string('full_name'));
    $email = normalize_email(post_string('email'));

    if (!verify_csrf()) {
        http_response_code(403);
        $errors[] = 'Your session expired or the form was invalid. Please try again.';
    } else {
        $errors = validate_registration($name, $email, post_string('password'), post_string('confirm_password'));
        if (!$errors) {
            $error = register_user($name, $email, post_string('password'));
            if ($error === null) {
                set_flash('success', 'Account created successfully. Please log in.');
                redirect('/login.php');
            }
            $errors[] = $error;
        }
    }
}

$pageTitle = 'Create account';
require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <div class="auth-card">
    <h1>Create your account</h1>
    <p class="auth-sub">Join Passkey Shop and shop with confidence.</p>

    <?php if ($errors): ?>
      <div class="alert alert-error" role="alert"><ul>
        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
      </ul></div>
    <?php endif; ?>

    <form method="post" action="/register.php">
      <?= csrf_field() ?>
      <div class="form-group">
        <label for="full_name">Full name</label>
        <input type="text" id="full_name" name="full_name" value="<?= e($name) ?>" maxlength="100" autocomplete="name" required>
      </div>
      <div class="form-group">
        <label for="email">Email address</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>" maxlength="255" autocomplete="email" required>
      </div>
      <div class="form-group">
        <label for="password">Password</label>
        <input type="password" id="password" name="password" minlength="8" maxlength="128" autocomplete="new-password" required>
        <div class="form-hint">At least 8 characters, with a letter and a number.</div>
      </div>
      <div class="form-group">
        <label for="confirm_password">Confirm password</label>
        <input type="password" id="confirm_password" name="confirm_password" minlength="8" maxlength="128" autocomplete="new-password" required>
      </div>
      <button type="submit" class="btn btn-primary btn-block">Create account</button>
    </form>
    <p class="auth-links">Already have an account? <a href="/login.php">Log in</a></p>
  </div>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
