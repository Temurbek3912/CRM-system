<?php
use App\Core\Icon;
use App\Core\View;
/** @var array $clients */
/** @var string $q */
?>
<div class="topbar">
    <div>
        <h1><?= t('nav.clients') ?></h1>
        <p class="topbar-sub"><?= count($clients) ?> <?= $q ? t('clients.found') : t('clients.total') ?></p>
    </div>
    <div class="topbar-actions">
        <?php if (\App\Core\Auth::can('clients.broadcast')): ?>
            <a href="/broadcast" class="btn btn-ghost"><?= Icon::svg('bell') ?> <?= t('broadcast.button') ?></a>
        <?php endif; ?>
        <?php if (\App\Core\Auth::can('clients.create')): ?>
            <a href="/clients/create" class="btn btn-primary"><?= Icon::svg('user-plus') ?> <?= t('clients.new') ?></a>
        <?php endif; ?>
    </div>
</div>

<form method="get" action="/clients" style="margin-bottom:18px; max-width:420px; position:relative;">
    <span style="position:absolute; left:13px; top:12px; color:var(--ink-muted);"><?= Icon::svg('search', '', 1.7) ?></span>
    <input type="text" name="q" placeholder="<?= t('clients.search_placeholder') ?>" aria-label="<?= t('clients.search_placeholder') ?>" value="<?= View::e($q) ?>"
           style="padding-left:38px;" data-autosubmit>
</form>

<?php if (!$clients): ?>
    <div class="card empty-state">
        <div class="empty-icon"><?= Icon::svg('users') ?></div>
        <p><?= $q ? t('clients.nothing_found') : t('clients.empty') ?></p>
        <?php if (!$q && \App\Core\Auth::can('clients.create')): ?><a href="/clients/create" class="btn btn-primary" style="margin-top:14px;"><?= Icon::svg('user-plus') ?> <?= t('clients.add') ?></a><?php endif; ?>
    </div>
<?php else: ?>
    <div class="people-grid">
        <?php foreach ($clients as $c): ?>
            <a href="/clients/<?= (int)$c['id'] ?>" class="people-card">
                <div class="photo-wrap">
                    <?php if ($c['photo']): ?>
                        <img src="<?= View::e($c['photo']) ?>" alt="<?= View::e($c['full_name']) ?>">
                    <?php else: ?>
                        <div class="photo-fallback" style="background:<?= View::avatarGradient($c['full_name']) ?>;">
                            <?= View::initials($c['full_name']) ?>
                        </div>
                    <?php endif; ?>
                    <?php if ((float)$c['debt'] > 0 && !\App\Core\Privacy::masked()): // скрыто (7.3) — не видно, кто должник ?>
                        <span class="debt-chip"><?= View::money($c['debt']) ?></span>
                    <?php endif; ?>
                </div>
                <div class="body">
                    <div class="name"><?= View::e($c['full_name']) ?></div>
                    <div class="meta"><?= View::e($c['phone1']) ?></div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
