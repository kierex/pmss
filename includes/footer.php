    </main>
    <footer class="footer">
      <span>&copy; <?= date('Y') ?> <?= e(app_name()) ?> — <?= e(APP_SUBTITLE) ?></span>
    </footer>
  </div>
</div>
<?php if (is_logged_in()) require __DIR__ . '/assistant.php'; ?>
<script src="<?= asset_url('assets/js/app.js') ?>"></script>
</body>
</html>
<?php while (ob_get_level() > 0) ob_end_flush(); ?>
