<?php declare(strict_types=1); require __DIR__."/../../stubs.php"; ?>
<?php require_once __DIR__ . '/../../app/ui/order-sections-css.php'; ?>
<style>
<?= tv_order_shipping_css() ?>
<?= tv_order_files_css() ?>
</style>
  <?php include __DIR__ . '/../../app/ui/order-files.php'; ?>
  <?php include __DIR__ . '/../../app/ui/order-shipping.php'; ?>
END
