<?php /** @var array<int,array> $tickets */ ?>
<div class="breadcrumb"><a href="<?= e(url('/')) ?>">Index</a> &raquo; Support</div>
<h1 class="maintitle">Support</h1>
<p><a class="btn" href="<?= e(url('/support/new')) ?>">Open a ticket</a></p>
<?php if (!$tickets): ?>
  <div class="empty">You have not opened any tickets yet.</div>
<?php else: ?>
<div class="recent-list">
<?php foreach ($tickets as $t): ?>
  <div class="recent-row"><span><a href="<?= e(url('/support/' . (int) $t['id'])) ?>"><?= e((string) $t['subject']) ?></a><br><small class="muted">Opened <?= time_html((string) $t['created_at']) ?></small></span></div>
<?php endforeach; ?>
</div>
<?php endif; ?>
