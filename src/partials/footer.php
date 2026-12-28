<footer class="site-footer">
  <div class="container">
    <div class="footer-grid">
      <div>
        <h4>Passkey Shop</h4>
        <p>An e-commerce prototype with passkey (WebAuthn) authentication.</p>
      </div>
      <div>
        <h4>Shop</h4>
        <ul>
          <?php foreach ($categories as $c): ?>
            <li><a href="/category.php?slug=<?= e(urlencode($c['slug'])) ?>"><?= e($c['name']) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div>
        <h4>Account</h4>
        <ul>
          <li><a href="/login.php">Login</a></li>
          <li><a href="/register.php">Create an account</a></li>
          <li><a href="/cart.php">Shopping cart</a></li>
        </ul>
      </div>
    </div>
    <p class="footer-note">Demo storefront for passkey login. No real products or payments. &copy; <?= date('Y') ?> Passkey Shop.</p>
  </div>
</footer>
</body>
</html>
