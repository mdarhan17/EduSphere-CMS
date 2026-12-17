<?php /** App shell footer: closes layout, adds toasts, confirm dialog and scripts. */ ?>
    </main>
    <footer class="app-footer">
      <span>© <?= date('Y') ?> <?= e(app_name()) ?>. All rights reserved.</span>
      <span><a href="<?= e(url('certificates/verify.php')) ?>">Verify certificate</a> · <a href="<?= e(url('courses/index.php')) ?>">Course catalog</a></span>
    </footer>
  </div>
</div>
<?php include __DIR__ . '/ui_shared.php'; ?>
<?php if (!empty($useCharts)): ?>
<script src="<?= e(asset('vendor/chart.umd.min.js')) ?>"></script>
<script src="<?= e(asset('js/charts.js')) ?>"></script>
<?php endif; ?>
<?php foreach ($pageScripts ?? [] as $script): ?>
<script src="<?= e(asset('js/' . $script)) ?>"></script>
<?php endforeach; ?>
<?= $inlineScript ?? '' ?>
</body>
</html>
