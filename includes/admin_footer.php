  <div class="back-row">
    <form id="logout-form" method="post" action="/admin/logout.php">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    </form>
    <a href="/admin/logout.php" class="back-link" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
      <?= icon('back') ?><span>Back to login</span>
    </a>
  </div>
  </main>
</div>
</body>
</html>
