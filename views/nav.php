<?php /** nav_links: Support link for signed-in Members */ ?>
<?php if (\RetroBB\Core\Auth::check()): ?> · <a href="<?= e(url('/support')) ?>">Support</a><?php endif; ?>
