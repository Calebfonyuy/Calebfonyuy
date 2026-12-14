<?php /** @var int $code @var string $message */ ?>
<div class="not-found">
    <h1><?= $code === 404 ? 'Oops — page not found' : 'Something went wrong' ?></h1>
    <p><?= e($message) ?></p>
    <p><a href="/">Go back to the home page</a></p>
</div>
