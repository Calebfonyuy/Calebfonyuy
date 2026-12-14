<?php
/** @var string $title @var array $groups  (see Sections::groups for the entry shape) */
$hasEntries = false;
foreach ($groups as $g) {
    $hasEntries = $hasEntries || !empty($g['entries']);
}
?>
<h1 class="page-title"><?= e($title) ?></h1>
<?php if (!$hasEntries): ?>
<p class="empty">Nothing listed yet.</p>
<?php endif; ?>
<?php foreach ($groups as $group): ?>
<?php if (empty($group['entries'])) continue; ?>
<section class="group">
<?php if ($group['heading']): ?>
    <h2 class="page-subtitle"><?= e($group['heading']) ?></h2>
<?php endif; ?>
    <ul class="entries<?= $group['entries'][0]['rating'] !== null ? ' entries-compact' : '' ?>">
<?php foreach ($group['entries'] as $entry): ?>
<?php if ($entry['rating'] !== null && $entry['subtitle'] === '' && $entry['text'] === ''): ?>
        <li class="skill">
            <span class="skill-name"><?= e($entry['title']) ?></span>
            <span class="stars" role="img" aria-label="<?= (int) $entry['rating'] ?> out of 5"><?php for ($i = 1; $i <= 5; $i++): ?><span class="star<?= $i <= $entry['rating'] ? ' filled' : '' ?>" aria-hidden="true">★</span><?php endfor; ?></span>
        </li>
<?php else: ?>
        <li>
            <article class="entry">
                <h<?= $group['heading'] ? '3' : '2' ?> class="list-title"><?= e($entry['title']) ?></h<?= $group['heading'] ? '3' : '2' ?>>
<?php if ($entry['subtitle'] !== ''): ?>
                <p class="list-institution"><?= e($entry['subtitle']) ?></p>
<?php endif; ?>
<?php foreach ($entry['meta'] as $meta): ?>
                <p class="list-meta"><?= e($meta) ?></p>
<?php endforeach; ?>
<?php if ($entry['date'] !== ''): ?>
                <p class="list-date"><?= e($entry['date']) ?></p>
<?php endif; ?>
<?php if ($entry['text'] !== ''): ?>
                <p class="list-detail"><?= e($entry['text']) ?></p>
<?php endif; ?>
<?php if ($entry['facts'] || $entry['bullets']): ?>
                <ul class="facts">
<?php foreach ($entry['facts'] as [$label, $value]): ?>
                    <li><strong><?= e($label) ?>:</strong> <?= e($value) ?></li>
<?php endforeach; ?>
<?php foreach ($entry['bullets'] as $bullet): ?>
                    <li><?= e($bullet) ?></li>
<?php endforeach; ?>
                </ul>
<?php endif; ?>
<?php if ($entry['url'] !== ''): ?>
                <p><a class="entry-link" href="<?= e($entry['url']) ?>" rel="noopener" target="_blank"><?= e($entry['url_label']) ?></a></p>
<?php endif; ?>
            </article>
        </li>
<?php endif; ?>
<?php endforeach; ?>
    </ul>
</section>
<?php endforeach; ?>
