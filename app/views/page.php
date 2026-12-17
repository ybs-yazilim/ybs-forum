<?php /** @var array $page */ ?>
<h1 class="page"><?= e($page['title']) ?></h1>
<div class="card"><div class="card-b"><?= BBCode::render($page['body']) ?></div></div>
