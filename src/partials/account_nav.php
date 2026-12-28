<?php
// Expects $accountTab: overview | orders | settings | security
$accountTab = $accountTab ?? 'overview';
$accountTabs = [
    'overview' => ['/dashboard.php', 'Overview'],
    'orders'   => ['/orders.php', 'Orders'],
    'settings' => ['/settings.php', 'Account settings'],
    'security' => ['/security.php', 'Security'],
];
?>
<nav class="account-tabs" aria-label="Account">
  <?php foreach ($accountTabs as $key => [$href, $label]): ?>
    <a href="<?= e($href) ?>"<?= $key === $accountTab ? ' class="active" aria-current="page"' : '' ?>><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
