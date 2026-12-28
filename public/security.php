<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';

header('Cache-Control: no-store');
$user   = require_login();
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(403);
        exit('Invalid request.');
    }
    $action = post_string('action');
    $id     = post_int('credential_id', 1, 2147483647);

    if ($id === null) {
        set_flash('error', 'Invalid passkey.');
    } elseif ($action === 'remove') {
        $count = db()->prepare('SELECT COUNT(*) FROM webauthn_credentials WHERE user_id = ?');
        $count->execute([$userId]);
        if ((int) $count->fetchColumn() === 1 && post_string('confirm_last') !== '1') {
            set_flash('error', 'Please tick the box to confirm that you want to remove your only passkey.');
        } else {
            // Authorization check: users can only remove their own passkeys.
            $stmt = db()->prepare('DELETE FROM webauthn_credentials WHERE id = ? AND user_id = ?');
            $stmt->execute([$id, $userId]);
            if ($stmt->rowCount() === 1) {
                set_flash('success', 'Passkey removed.');
            } else {
                set_flash('error', 'That passkey could not be found.');
            }
        }
    } elseif ($action === 'rename') {
        $nickname = trim(post_string('nickname'));
        if (!preg_match('/^[\p{L}\p{N} _.\-]{1,100}$/u', $nickname)) {
            set_flash('error', 'Passkey names can only use letters, numbers, spaces and the characters . _ -');
        } else {
            $own = db()->prepare('SELECT COUNT(*) FROM webauthn_credentials WHERE id = ? AND user_id = ?');
            $own->execute([$id, $userId]);
            if ((int) $own->fetchColumn() !== 1) {
                set_flash('error', 'That passkey could not be found.');
            } else {
                db()->prepare('UPDATE webauthn_credentials SET nickname = ? WHERE id = ? AND user_id = ?')
                    ->execute([$nickname, $id, $userId]);
                set_flash('success', 'Passkey renamed.');
            }
        }
    }
    redirect('/security.php');
}

$stmt = db()->prepare(
    'SELECT id, nickname, transports, created_at, last_used_at
     FROM webauthn_credentials WHERE user_id = ? ORDER BY created_at DESC'
);
$stmt->execute([$userId]);
$passkeys     = $stmt->fetchAll();
$passkeyCount = count($passkeys);

$stmt = db()->prepare(
    'SELECT COUNT(*) FROM login_attempts
     WHERE email = ? AND was_successful = 0 AND attempted_at > (NOW() - INTERVAL 24 HOUR)'
);
$stmt->execute([$user['email']]);
$failedRecently = (int) $stmt->fetchColumn();

$pageTitle = 'Security';
require __DIR__ . '/../src/partials/header.php';
?>
<main class="container">
  <?php $accountTab = 'security'; require __DIR__ . '/../src/partials/account_nav.php'; ?>
  <h1 class="page-title">Security</h1>

  <section class="section">
    <h2 class="section-title">Security summary</h2>
    <div class="info-row"><span>Password</span><span><span class="badge badge-ok">Set</span></span></div>
    <div class="info-row">
      <span>Passkeys registered</span>
      <span>
        <?php if ($passkeyCount === 0): ?><span class="badge badge-warn">None</span>
        <?php else: ?><span class="badge badge-ok"><?= $passkeyCount ?></span><?php endif; ?>
      </span>
    </div>
    <div class="info-row"><span>Failed logins on your account (last 24 hours)</span><span><?= $failedRecently ?></span></div>
    <?php if ($passkeyCount === 0): ?>
      <p class="security-note">Tip: add a passkey below to log in with your fingerprint, face or device PIN.</p>
    <?php elseif ($passkeyCount === 1): ?>
      <p class="security-note">Tip: register a second passkey, for example on your phone and your laptop, so you have a backup.</p>
    <?php endif; ?>
  </section>

  <section class="section">
    <h2 class="section-title">Your passkeys</h2>
    <?php if (!$passkeys): ?>
      <p class="empty">You have no passkeys yet. Add one below.</p>
    <?php else: ?>
      <ul class="passkey-list">
        <?php foreach ($passkeys as $pk): ?>
          <li class="passkey-item">
            <div>
              <div class="passkey-name"><?= e($pk['nickname']) ?></div>
              <div class="passkey-meta">
                Added <?= e(date('j M Y, H:i', strtotime($pk['created_at']))) ?>
                &middot; Last used <?= $pk['last_used_at'] ? e(date('j M Y, H:i', strtotime($pk['last_used_at']))) : 'never' ?>
                <?php if ($pk['transports']): ?>&middot; <?= e($pk['transports']) ?><?php endif; ?>
              </div>
            </div>
            <div class="passkey-actions">
              <form method="post" action="/security.php" class="rename-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="rename">
                <input type="hidden" name="credential_id" value="<?= (int) $pk['id'] ?>">
                <label class="sr-only" for="name-<?= (int) $pk['id'] ?>">New name</label>
                <input type="text" id="name-<?= (int) $pk['id'] ?>" name="nickname" value="<?= e($pk['nickname']) ?>" maxlength="100" required>
                <button type="submit" class="btn btn-outline btn-small">Rename</button>
              </form>
              <form method="post" action="/security.php" class="remove-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="credential_id" value="<?= (int) $pk['id'] ?>">
                <?php if ($passkeyCount === 1): ?>
                  <label class="confirm-check">
                    <input type="checkbox" name="confirm_last" value="1" required>
                    I understand this is my only passkey
                  </label>
                <?php endif; ?>
                <button type="submit" class="btn btn-danger btn-small">Remove</button>
              </form>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="section">
    <h2 class="section-title">Add a passkey</h2>
    <p>A passkey lets you log in with the fingerprint, face recognition or PIN you already use to unlock this device.</p>
    <div class="form-group">
      <label for="passkey-nickname">Passkey name (optional)</label>
      <input type="text" id="passkey-nickname" maxlength="100" placeholder="e.g. My phone">
    </div>
    <button type="button" id="passkey-register" class="btn btn-primary">🔐 Add a passkey</button>
    <div id="passkey-status" role="alert" hidden></div>
    <p class="security-note">
      Your fingerprint or face never leaves your device. This site only stores a public key,
      which cannot be used to log in without your device. Removing a passkey here does not delete it from your device,
      and your password always remains available as a fallback.
    </p>
  </section>
</main>
<script src="/assets/js/passkeys.js" defer></script>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
