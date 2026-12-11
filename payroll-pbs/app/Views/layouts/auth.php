<?php

use App\Core\View;
use App\Helpers\SecurityHelper;

$title = $pageTitle ?? 'Payroll System — PT. Putra Bangsa Sejati';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= SecurityHelper::e($title) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <link href="<?= SecurityHelper::e(View::asset('css/app.css')) ?>" rel="stylesheet">
</head>
<body>
  <?= $content ?>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="<?= SecurityHelper::e(View::asset('js/app.js')) ?>"></script>
</body>
</html>
