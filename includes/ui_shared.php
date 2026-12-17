<?php /** Shared UI pieces for every layout: toast stack, confirm dialog, flash data, core scripts. */ ?>
<div class="toast-stack" id="toastStack" aria-live="polite" aria-atomic="false"></div>

<div class="modal" id="confirmModal" role="dialog" aria-modal="true" aria-labelledby="confirmTitle" hidden>
  <div class="modal-dialog modal-sm">
    <div class="modal-body confirm-body">
      <div class="confirm-icon"><?= icon('triangle-alert') ?></div>
      <h3 id="confirmTitle">Are you sure?</h3>
      <p data-confirm-text>This action cannot be undone.</p>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-secondary" data-modal-close>Cancel</button>
      <button type="button" class="btn btn-danger" data-confirm-ok>Confirm</button>
    </div>
  </div>
</div>

<script>window.__FLASH = <?= json_encode(take_flashes(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="<?= e(asset('vendor/lucide.min.js')) ?>"></script>
<script src="<?= e(asset('js/app.js')) ?>"></script>
