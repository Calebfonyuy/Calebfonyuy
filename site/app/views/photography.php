<?php /** @var array $photos */ ?>
<h1 class="page-title">Photography</h1>
<?php if (!$photos): ?>
<p class="empty">Nothing here yet.</p>
<?php else: ?>
<ul class="gallery">
<?php foreach ($photos as $i => $photo): ?>
<?php if (!is_array($photo) || field($photo, 'url') === '') continue; ?>
    <li class="photo-item">
        <figure>
            <img src="<?= e(field($photo, 'url')) ?>" alt="<?= e(field($photo, 'alt') ?: (field($photo, 'title') ?: 'Photo ' . ($i + 1))) ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer">
<?php if (field($photo, 'caption') !== ''): ?>
            <figcaption><?= e(field($photo, 'caption')) ?></figcaption>
<?php endif; ?>
        </figure>
    </li>
<?php endforeach; ?>
</ul>
<?php endif; ?>
