<?php /** @var array $ticket */ /** @var array<int,array> $messages */ ?>
<div class="breadcrumb"><a href="<?= e(url('/')) ?>">Index</a> &raquo; <a href="<?= e(url('/support')) ?>">Support</a> &raquo; <?= e((string) $ticket['subject']) ?></div>
<h1 class="maintitle"><?= e((string) $ticket['subject']) ?></h1>
<div class="actionrow"><span class="muted">Opened by <?= username_html(['user_id' => $ticket['user_id'], 'username' => $ticket['opener'] ?? '']) ?> · <?= time_html((string) $ticket['created_at']) ?></span></div>
<?php foreach ($messages as $m): ?>
<div class="postbit" id="m<?= (int) $m['id'] ?>">
  <div class="posthead">
    <span class="postdate"><?= time_html((string) $m['created_at']) ?></span>
    <span class="muted"><?= username_html(['user_id' => $m['user_id'], 'username' => $m['username'] ?? '']) ?></span>
  </div>
  <div class="postbody"><div class="postright" style="width:100%"><?= \RetroBB\Core\PostBody::display((string) $m['body_bbcode'], (string) $m['body_html']) ?></div></div>
</div>
<?php endforeach; ?>
