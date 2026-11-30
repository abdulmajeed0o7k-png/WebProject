<?php if ($error !== ''): ?><div class="notice notice-error" role="alert"><?= icon('alert', 18) ?><span><?= e($error) ?></span></div><?php endif ?>
<?php if ($message !== ''): ?><div class="notice notice-success" role="status"><?= icon('check', 18) ?><span><?= e($message) ?></span></div><?php endif ?>
