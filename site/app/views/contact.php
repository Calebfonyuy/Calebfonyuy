<?php
/** @var array $profile @var array $old @var array $errors @var ?string $notice @var string $token */
$val = static function (string $k) use ($old): string {
    return e($old[$k] ?? '');
};
$err = static function (string $k) use ($errors): string {
    return isset($errors[$k]) ? '<p class="field-error" id="' . e($k) . '-error">' . e($errors[$k]) . '</p>' : '';
};
$invalid = static function (string $k) use ($errors): string {
    return isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="' . e($k) . '-error"' : '';
};
?>
<h1 class="page-title">Contact</h1>

<section class="contact-info" aria-labelledby="contact-info-heading">
    <h2 id="contact-info-heading" class="content-header">Contact information</h2>
<?php if (field($profile, 'location') !== ''): ?>
    <p><strong>Location:</strong> <?= e(field($profile, 'location')) ?></p>
<?php endif; ?>
    <p><strong>Email:</strong> <span class="email-inline"><?= e(field($profile, 'email')) ?></span></p>
</section>

<section class="contact-form" aria-labelledby="contact-form-heading">
    <h2 id="contact-form-heading" class="content-header">Leave me a message</h2>
    <p>Feel free to reach out. I will get back to you as soon as possible.</p>

    <div class="form-status<?= $notice ? ' is-error' : '' ?>" role="status" aria-live="polite" data-form-status><?= $notice ? e($notice) : '' ?></div>

    <form method="post" action="/contact" class="form" data-contact-form novalidate>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="field">
            <label for="name">Name</label>
            <input type="text" id="name" name="name" value="<?= $val('name') ?>" maxlength="100" autocomplete="name" required<?= $invalid('name') ?>>
            <?= $err('name') ?>
        </div>
        <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= $val('email') ?>" maxlength="254" autocomplete="email" required<?= $invalid('email') ?>>
            <?= $err('email') ?>
        </div>
        <div class="field hp" aria-hidden="true">
            <label for="website">Leave this field empty</label>
            <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>
        <div class="field">
            <label for="message">Message</label>
            <textarea id="message" name="message" rows="6" minlength="10" maxlength="5000" required<?= $invalid('message') ?>><?= $val('message') ?></textarea>
            <?= $err('message') ?>
        </div>
        <button type="submit" class="button">Send message</button>
    </form>
</section>
<script src="<?= e(asset('/assets/js/contact.js')) ?>" defer></script>
