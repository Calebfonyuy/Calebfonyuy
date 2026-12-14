<?php
/** @var array $s @var string[] $months */
$table = static function (string $title, array $rows, string $keyLabel = 'Item'): string {
    if (!$rows) {
        return '<h2 class="content-header">' . e($title) . '</h2><p class="empty">No data.</p>';
    }
    $html = '<h2 class="content-header">' . e($title) . '</h2><table class="stats-table"><thead><tr><th scope="col">'
        . e($keyLabel) . '</th><th scope="col" class="num">Requests</th></tr></thead><tbody>';
    foreach ($rows as $k => $v) {
        $html .= '<tr><td>' . e($k) . '</td><td class="num">' . (int) $v . '</td></tr>';
    }
    return $html . '</tbody></table>';
};
?>
<h1 class="page-title">Statistics — <?= e($s['month']) ?></h1>

<form method="get" action="/stats" class="stats-filter">
    <label for="month">Month</label>
    <select id="month" name="month">
<?php foreach ($months ?: [$s['month']] as $m): ?>
        <option value="<?= e($m) ?>"<?= $m === $s['month'] ? ' selected' : '' ?>><?= e($m) ?></option>
<?php endforeach; ?>
    </select>
    <button type="submit" class="button">Show</button>
    <a href="/stats?month=<?= e($s['month']) ?>&amp;format=json">JSON</a>
</form>

<?php
$problems = $s['data_problems'];
$broken = array_filter($s['data_status'], static function ($st) {
    return !empty($st['error']);
});
?>
<?php if ($broken || $problems): ?>
<section class="alert" aria-labelledby="data-heading">
    <h2 id="data-heading" class="content-header">Data file problems</h2>
<?php foreach ($broken as $name => $st): ?>
    <p><strong>data/<?= e($name) ?>.json</strong> has failed to load since <?= e($st['since']) ?>: <?= e($st['error']) ?>. The last good version is being served.</p>
<?php endforeach; ?>
<?php if ($problems): ?>
    <ul>
<?php foreach ($problems as $p): ?>
        <li><?= e($p) ?></li>
<?php endforeach; ?>
    </ul>
<?php endif; ?>
</section>
<?php else: ?>
<p>All data files are valid.</p>
<?php endif; ?>

<p><strong><?= (int) $s['total'] ?></strong> requests logged this month.</p>

<?= $table('By client type', $s['by_class'], 'Client type') ?>

<h2 class="content-header">Per day</h2>
<?php if ($s['daily']): ?>
<table class="stats-table">
    <thead><tr><th scope="col">Day</th><th scope="col" class="num">Requests</th><th scope="col" class="num">Human requests</th><th scope="col" class="num">Bot requests</th><th scope="col" class="num">Visitors</th><th scope="col" class="num">Human visitors</th></tr></thead>
    <tbody>
<?php foreach ($s['daily'] as $day => $d): ?>
        <tr><td><?= e($day) ?></td><td class="num"><?= (int) $d['requests'] ?></td><td class="num"><?= (int) $d['human_requests'] ?></td><td class="num"><?= (int) $d['bot_requests'] ?></td><td class="num"><?= (int) $d['visitors'] ?></td><td class="num"><?= (int) $d['human_visitors'] ?></td></tr>
<?php endforeach; ?>
    </tbody>
</table>
<?php else: ?>
<p class="empty">No data.</p>
<?php endif; ?>

<?= $table('Top pages', $s['top_pages'], 'Path') ?>
<?= $table('Bots and agents', $s['bots'], 'Bot (type)') ?>
<?= $table('Markdown, JSON and text fetches', $s['machine_formats'], 'Path — client type') ?>
<?= $table('Referrers', $s['referrers'], 'Site') ?>
<?= $table('Contact form', $s['contact'], 'Outcome') ?>
<?= $table('Visitor languages (humans)', $s['languages'], 'Language') ?>
<?= $table('Not found (404)', $s['not_found'], 'Path') ?>
<?= $table('Response types', $s['by_kind'], 'Type') ?>
<?= $table('Status codes', $s['by_status'], 'Status') ?>
