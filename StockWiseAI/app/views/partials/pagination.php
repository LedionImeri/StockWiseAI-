<?php
/** Expects $page, $pages, $total, $perPage. */
if (($pages ?? 1) > 1): ?>
<div class="card-foot">
  <span class="muted">Showing <?= num(($page - 1) * $perPage + 1) ?>–<?= num(min($total, $page * $perPage)) ?> of <?= num($total) ?></span>
  <nav class="pagination" aria-label="Pagination">
    <?php if ($page > 1): ?><a href="<?= e(qs(['page' => $page - 1])) ?>" aria-label="Previous">‹</a><?php endif; ?>
    <?php for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++): ?>
      <?= $i === $page ? '<span class="current">' . $i . '</span>' : '<a href="' . e(qs(['page' => $i])) . '">' . $i . '</a>' ?>
    <?php endfor; ?>
    <?php if ($page < $pages): ?><a href="<?= e(qs(['page' => $page + 1])) ?>" aria-label="Next">›</a><?php endif; ?>
  </nav>
</div>
<?php endif; ?>
