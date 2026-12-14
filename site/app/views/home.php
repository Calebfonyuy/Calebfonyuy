<?php /** @var array $profile @var array $pages */ ?>
<section class="personal-info" aria-label="About">
    <h1 class="name"><?= e(field($profile, 'name')) ?></h1>
    <p class="title"><?= e(field($profile, 'title')) ?></p>
    <p class="enterprise"><?= e(field($profile, 'affiliation')) ?></p>
    <p class="email"><?= e(field($profile, 'email')) ?></p>
</section>

<section aria-labelledby="bio-heading">
    <h2 id="bio-heading" class="page-title">Bio</h2>
    <p class="bio"><?= e(field($profile, 'bio')) ?></p>
</section>

<?php $socials = array_filter(field_list($profile, 'socials'), 'is_array'); ?>
<?php if ($socials): ?>
<section aria-labelledby="socials-heading">
    <h2 id="socials-heading" class="page-title">Socials</h2>
    <ul class="socials">
<?php foreach ($socials as $s): ?>
        <li><a href="<?= e(field($s, 'url')) ?>" rel="me noopener" target="_blank"><?= e(field($s, 'name')) ?></a></li>
<?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
