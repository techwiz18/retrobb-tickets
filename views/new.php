<?php /** @var string $subject */ /** @var string $body */ /** @var string|null $error */ ?>
<div class="breadcrumb"><a href="<?= e(url('/')) ?>">Index</a> &raquo; <a href="<?= e(url('/support')) ?>">Support</a> &raquo; Open a ticket</div>
<h1 class="maintitle">Open a ticket</h1>
<?php if (!empty($error)): ?><div class="flash-error"><?= e((string) $error) ?></div><?php endif; ?>
<form method="post" action="<?= e(url('/support/new')) ?>" class="form">
  <?= \RetroBB\Core\Csrf::field() ?>
  <label>Subject<br><input type="text" name="subject" minlength="<?= \Tickets\Ticket::SUBJECT_MIN ?>" maxlength="<?= \Tickets\Ticket::SUBJECT_MAX ?>" value="<?= e($subject) ?>" required style="width:100%"></label><br><br>
  <?php \RetroBB\Core\View::partial('partials/bbtoolbar'); ?>
  <label>Message (BBCode)<br><textarea name="body" rows="10" minlength="<?= \Tickets\Ticket::MESSAGE_MIN ?>" maxlength="<?= \Tickets\Ticket::MESSAGE_MAX ?>" required style="width:100%"><?= e($body) ?></textarea></label><br><br>
  <button class="btn" type="submit">Open ticket</button>
  <a class="smallbtn" href="<?= e(url('/support')) ?>">Cancel</a>
</form>
