<?php use App\Core\View; use App\Config\Env; ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= View::e(($title ?? '') . ' · ' . Env::get('APP_NAME', 'Sopa Downloader')) ?></title>
<script>
  // Tema claro/oscuro según la preferencia guardada o la del sistema
  (() => {
    const t = localStorage.getItem('theme') || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    document.documentElement.setAttribute('data-bs-theme', t);
  })();
</script>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
      integrity="sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+" crossorigin="anonymous">
<link rel="stylesheet" href="<?= View::asset('css/app.css') ?>">
<?php $brand = View::basePath() . '/assets/brand'; ?>
<link rel="icon" href="<?= $brand ?>/favicon.ico" sizes="48x48">
<link rel="icon" href="<?= $brand ?>/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="<?= $brand ?>/apple-touch-icon.png">
<link rel="manifest" href="<?= $brand ?>/site.webmanifest">
<meta name="theme-color" content="#1F9E6E">
