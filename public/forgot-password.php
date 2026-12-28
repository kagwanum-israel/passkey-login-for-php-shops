<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

$pageTitle = 'Forgot password';
require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <div class="auth-card">
    <h1>Forgot your password?</h1>
    <p class="auth-sub">Password reset by email is not available in this prototype because it needs a mail server.</p>
    <p>Once you have registered a passkey, you can log in with your fingerprint or face instead of your password.</p>
    <p class="auth-links"><a href="/login.php">Back to login</a></p>
  </div>
</main>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
