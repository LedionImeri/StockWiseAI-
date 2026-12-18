    </main>
    <footer class="app-footer">
      <span>© <?= date('Y') ?> <?= e(config('app.name')) ?> · Intelligent Warehouse &amp; Inventory Management</span>
      <span><?= e(config('app.demo_name')) ?> · PHP <?= e(PHP_VERSION) ?></span>
    </footer>
  </div>
</div>
<div class="modal" id="confirm-modal" hidden>
  <div class="modal-dialog modal-sm" role="dialog" aria-modal="true" aria-labelledby="confirm-title">
    <div class="modal-head"><h3 id="confirm-title">Please confirm</h3><button class="icon-btn" data-action="close-modal" aria-label="Close"><?= icon('x') ?></button></div>
    <div class="modal-body"><p id="confirm-text"></p></div>
    <div class="modal-foot"><button class="btn btn-ghost" data-action="close-modal">Cancel</button><button class="btn btn-danger" id="confirm-ok">Confirm</button></div>
  </div>
</div>
<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach (($pageScripts ?? []) as $s): ?><script src="<?= e(asset('js/' . $s)) ?>"></script><?php endforeach; ?>
</body>
</html>
