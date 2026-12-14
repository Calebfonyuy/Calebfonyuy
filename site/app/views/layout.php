<?php
/**
 * @var string $slug @var array $pages @var array $profile @var string $title @var string $description
 * @var ?string $canonical @var ?string $markdown @var ?string $json @var array $jsonld @var bool $noindex
 * @var string $content @var int $updated
 */
$photo = field($profile, 'photo');
?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <meta name="description" content="<?= e($description) ?>">
    <meta name="author" content="<?= e(field($profile, 'name')) ?>">
<?php if ($noindex): ?>
    <meta name="robots" content="noindex, nofollow">
<?php endif; ?>
<?php if ($canonical): ?>
    <link rel="canonical" href="<?= e($canonical) ?>">
<?php endif; ?>
<?php if ($markdown): ?>
    <link rel="alternate" type="text/markdown" href="<?= e($markdown) ?>" title="This page as Markdown">
<?php endif; ?>
<?php if ($json): ?>
    <link rel="alternate" type="application/json" href="<?= e($json) ?>" title="Data behind this page">
<?php endif; ?>
    <link rel="help" type="text/plain" href="/llms.txt" title="Guide for language models">
    <meta property="og:type" content="<?= $slug === 'home' ? 'profile' : 'website' ?>">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($description) ?>">
    <meta property="og:site_name" content="<?= e(field($profile, 'name')) ?>">
<?php if ($canonical): ?>
    <meta property="og:url" content="<?= e($canonical) ?>">
<?php endif; ?>
<?php if ($photo !== ''): ?>
    <meta property="og:image" content="<?= e(starts_with($photo, '/') ? site_url($photo) : $photo) ?>">
<?php endif; ?>
    <meta name="twitter:card" content="summary">
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/img/favicon-32x32.png">
    <link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    <meta name="theme-color" content="#540B0E">
    <link rel="stylesheet" href="<?= e(asset('/assets/css/site.css')) ?>">
<?php foreach ($jsonld as $block): ?>
    <script type="application/ld+json"><?= View::jsonLd($block) ?></script>
<?php endforeach; ?>
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<div class="shell">
    <header class="sidebar">
        <a class="brand" href="/">
<?php if ($photo !== ''): ?>
            <img src="<?= e($photo) ?>" alt="" width="96" height="96" class="brand-photo">
<?php endif; ?>
            <span class="brand-name"><?= e(field($profile, 'name')) ?></span>
        </a>
        <nav aria-label="Main">
            <ul class="nav">
<?php foreach ($pages as $key => $page): ?>
                <li><a href="<?= e($page['path']) ?>"<?= $key === $slug ? ' aria-current="page"' : '' ?>><?= e($page['title']) ?></a></li>
<?php endforeach; ?>
            </ul>
        </nav>
    </header>
    <main id="main" class="content">
<?= $content ?>
    </main>
</div>
<footer class="footer">
    <p>Last updated <time datetime="<?= gmdate('Y-m-d', $updated) ?>"><?= gmdate('j F Y', $updated) ?></time>.</p>
    <p class="machine-links">
        For machines:
<?php if ($markdown): ?>
        <a href="<?= e($markdown) ?>">this page as Markdown</a> ·
<?php endif; ?>
        <a href="/cv.json">CV as JSON Resume</a> ·
        <a href="/api/index.json">JSON API</a> ·
        <a href="/llms.txt">llms.txt</a>
    </p>
</footer>
</body>
</html>
