<?php
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var bool $isOwner */
/** @var array $users */
/** @var ?string $safetyCopyAt */
/** @var ?array $restoreReport */
/** @var string $clientBotToken */
/** @var string $clientBotUser */
/** @var string $staffBotToken */
/** @var string $staffBotUser */
/** @var int $linkedClients */
/** @var bool $myTelegramLinked */
/** @var string|null $myTelegramLinkUrl */
/** @var string $cloudBackupFolder */
/** @var string|null $cloudBackupLastAt */
/** @var array $healthLog */
/** @var string|null $healthDataSize */
/** @var string $healthPhpVersion */
/** @var bool $healthCurl */
/** @var string $staffBotLang */
/** @var float $creditLimitDefault */
/** @var bool $botWorkerAlive */
/** @var array $shopInfo */

$roleLabels = ['owner' => t('role.owner'), 'manager' => t('role.manager'), 'cashier' => t('role.cashier')];
?>
<div class="topbar"><h1><?= t('nav.settings') ?></h1></div>

<?php // Этап 7.2: вместо жёлтых баннеров над каждой страницей — одна строка здесь (и точка на значке пользователя в шапке). ?>
<?php if (!empty($_SESSION['weak_password'])): ?>
    <p class="ui-chip ui-chip--warn settings-notice" role="note"><?= Icon::svg('alert') ?> <span><?= t('security.weak_password') ?></span></p>
<?php endif; ?>
<?php if (Auth::role() === 'owner' && Auth::insecureNetworkAccess()): ?>
    <p class="ui-chip ui-chip--warn settings-notice" role="note"><?= Icon::svg('alert') ?> <span><?= t('security.http_lan_owner') ?></span></p>
<?php endif; ?>

<div class="pill-toggle" id="settingsTabs" data-tabs style="margin-bottom:1.5rem;">
    <a href="#" data-tab="profile" class="active"><?= t('settings.tab_profile') ?></a>
    <?php if ($isOwner): ?><a href="#" data-tab="staff"><?= t('settings.tab_staff') ?></a><?php endif; ?>
    <a href="#" data-tab="notify"><?= t('settings.tab_notify') ?></a>
    <?php if ($isOwner): ?><a href="#" data-tab="shop"><?= t('settings.tab_shop') ?></a><?php endif; ?>
    <?php if ($isOwner): ?><a href="#" data-tab="privacy"><?= t('settings.tab_privacy') ?></a><?php endif; ?>
    <?php if ($isOwner): ?><a href="#" data-tab="backup"><?= t('settings.tab_backup') ?></a><?php endif; ?>
    <a href="#" data-tab="system"><?= t('settings.tab_system') ?></a>
</div>

<div data-tab-panel="profile">
    <div class="card" style="max-width:440px;">
        <div class="section-title"><?= t('settings.change_password') ?></div>
        <form method="post" action="/settings/password">
            <?= Csrf::field() ?>
            <div class="field">
                <label for="current_password"><?= t('settings.current_password') ?></label>
                <input type="password" id="current_password" name="current_password" required>
            </div>
            <div class="field">
                <label for="new_password"><?= t('settings.new_password') ?></label>
                <input type="password" id="new_password" name="new_password" required minlength="<?= Auth::MIN_PASSWORD_LENGTH ?>">
            </div>
            <div class="field">
                <label for="new_password_confirm"><?= t('settings.repeat_new_password') ?></label>
                <input type="password" id="new_password_confirm" name="new_password_confirm" required minlength="<?= Auth::MIN_PASSWORD_LENGTH ?>">
            </div>
            <button type="submit" class="btn btn-primary"><?= Icon::svg('check') ?> <?= t('settings.save_password') ?></button>
        </form>
    </div>
</div>

<?php if ($isOwner): ?>
<div data-tab-panel="staff" style="display:none;">
    <?php require __DIR__ . '/_staff_permissions.php'; ?>
    <div class="card">
        <div class="section-title"><?= t('staff.all_list') ?></div>
        <div class="table-scroll">
        <table class="data stack-sm" style="margin-bottom:16px;">
            <thead><tr><th><?= t('settings.col_name') ?></th><th><?= t('login.username') ?></th><th><?= t('settings.col_role') ?></th><th><?= t('settings.col_status') ?></th><th>Telegram</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): ?>
                <tr>
                    <td><?= View::e($u['full_name']) ?></td>
                    <td><code><?= View::e($u['username']) ?></code></td>
                    <td><?= $roleLabels[$u['role']] ?? View::e($u['role']) ?></td>
                    <td>
                        <?php if ((int)$u['is_active']): ?>
                            <span class="badge success"><?= t('settings.status_active') ?></span>
                        <?php else: ?>
                            <span class="badge danger"><?= t('settings.status_disabled') ?></span>
                        <?php endif; ?>
                        <?php if (!empty($u['needs_password'])): ?>
                            <span class="badge danger" title="<?= View::e(t('restore.no_password_hint')) ?>"><?= t('restore.no_password_badge') ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php if (!empty($u['telegram_chat_id'])): ?>
                            <span class="badge success"><?= t('settings.telegram_linked') ?></span>
                        <?php else: ?>
                            <span style="color:var(--ink-secondary); font-size:13px;">—</span>
                        <?php endif; ?>
                    </td>
                    <td style="white-space:nowrap;">
                        <form method="post" action="/settings/users/<?= (int)$u['id'] ?>/toggle" style="display:inline;">
                            <?= Csrf::field() ?>
                            <button type="submit" class="btn btn-ghost" style="padding:4px 10px; font-size:12px;">
                                <?= (int)$u['is_active'] ? t('settings.disable') : t('settings.enable') ?>
                            </button>
                        </form>
                        <button type="button" class="btn btn-ghost" style="padding:4px 10px; font-size:12px;"
                                data-reset-password="<?= (int)$u['id'] ?>" data-name="<?= View::e($u['full_name']) ?>">
                            <?= t('settings.reset_password') ?>
                        </button>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

        <div class="section-title" id="addEmployee" style="font-size:14px; margin-top:1.5rem;"><?= t('settings.add_employee') ?></div>
        <form method="post" action="/settings/users" style="max-width:420px;">
            <?= Csrf::field() ?>
            <div class="field">
                <label for="full_name"><?= t('settings.col_name') ?></label>
                <input type="text" id="full_name" name="full_name" required>
            </div>
            <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px;">
                <div class="field">
                    <label for="username"><?= t('settings.login_for_entry') ?></label>
                    <input type="text" id="username" name="username" placeholder="<?= t('settings.login_placeholder') ?>" required pattern="[a-zA-Z0-9_.]{3,50}">
                </div>
                <div class="field">
                    <label for="role"><?= t('settings.col_role') ?></label>
                    <select id="role" name="role">
                        <option value="cashier"><?= t('role.cashier') ?></option>
                        <option value="manager"><?= t('role.manager') ?></option>
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="phone"><?= t('settings.phone_optional') ?></label>
                <input type="tel" id="phone" name="phone">
            </div>
            <div class="field">
                <label for="password"><?= t('login.password') ?></label>
                <input type="password" id="password" name="password" required minlength="<?= Auth::MIN_PASSWORD_LENGTH ?>">
            </div>
            <button type="submit" class="btn btn-primary"><?= Icon::svg('user-plus') ?> <?= t('settings.add_employee_submit') ?></button>
        </form>
    </div>
</div>
<?php endif; ?>

<div data-tab-panel="notify" style="display:none;">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:1.5rem; align-items:start;">
        <div>
        <?php if ($isOwner): ?>
        <div class="card">
            <div class="section-title"><?= t('settings.client_bot_title') ?> <?= Icon::svg('bell', '', 1.6) ?></div>
            <p style="font-size:13px; color:var(--ink-secondary);">
                <?= t('settings.client_bot_desc') ?>
            </p>

            <?php if ($clientBotToken): ?>
                <p style="font-size:14px;"><span class="badge success"><?= t('settings.connected') ?></span> — <?= t('settings.linked_clients_count') ?>: <strong><?= $linkedClients ?></strong></p>
            <?php else: ?>
                <ol style="font-size:13px; color:var(--ink-secondary); padding-left:18px;">
                    <li><?= t('settings.bot_step1') ?></li>
                    <li><?= t('settings.bot_step2_client') ?></li>
                    <li><?= t('settings.bot_step3') ?></li>
                </ol>
            <?php endif; ?>

            <form method="post" action="/settings/telegram/client">
                <?= Csrf::field() ?>
                <div class="field">
                    <label for="client_bot_token"><?= t('settings.bot_token') ?></label>
                    <input type="text" id="client_bot_token" name="telegram_bot_token" value="<?= View::e($clientBotToken) ?>" placeholder="123456789:AA...">
                </div>
                <div class="field">
                    <label for="client_bot_user"><?= t('settings.bot_username') ?></label>
                    <input type="text" id="client_bot_user" name="telegram_bot_username" value="<?= View::e($clientBotUser) ?>" placeholder="MyShopClientBot">
                </div>
                <button type="submit" class="btn btn-primary"><?= t('common.save') ?></button>
            </form>

            <?php if ($clientBotToken): ?>
                <form method="post" action="/settings/telegram/client/check" style="margin-top:10px;">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-ghost"><?= t('settings.check_new_connections') ?></button>
                </form>
            <?php endif; ?>
        </div>

        <div class="card">
            <div class="section-title"><?= t('settings.staff_bot_title') ?> <?= Icon::svg('bell', '', 1.6) ?></div>
            <p style="font-size:13px; color:var(--ink-secondary);">
                <?= t('settings.staff_bot_desc') ?>
            </p>

            <?php if (!$staffBotToken): ?>
                <ol style="font-size:13px; color:var(--ink-secondary); padding-left:18px;">
                    <li><?= t('settings.bot_step1_staff') ?></li>
                    <li><?= t('settings.bot_step2_staff') ?></li>
                    <li><?= t('settings.bot_step3') ?></li>
                </ol>
            <?php endif; ?>

            <form method="post" action="/settings/telegram/staff">
                <?= Csrf::field() ?>
                <div class="field">
                    <label for="staff_bot_token"><?= t('settings.bot_token') ?></label>
                    <input type="text" id="staff_bot_token" name="telegram_bot_token" value="<?= View::e($staffBotToken) ?>" placeholder="123456789:AA...">
                </div>
                <div class="field">
                    <label for="staff_bot_user"><?= t('settings.bot_username') ?></label>
                    <input type="text" id="staff_bot_user" name="telegram_bot_username" value="<?= View::e($staffBotUser) ?>" placeholder="MyShopStaffBot">
                </div>
                <div class="field">
                    <label for="staff_bot_lang"><?= t('settings.staff_bot_lang_label') ?></label>
                    <select id="staff_bot_lang" name="telegram_bot_lang">
                        <?php foreach (\App\Core\I18n::AVAILABLE as $langCode => $langName): ?>
                            <option value="<?= View::e($langCode) ?>"<?= ($staffBotLang ?? 'ru') === $langCode ? ' selected' : '' ?>><?= View::e($langName) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="field-hint"><?= t('settings.staff_bot_lang_hint') ?></p>
                </div>
                <button type="submit" class="btn btn-primary"><?= t('common.save') ?></button>
            </form>
        </div>
        <?php endif; ?>
        </div>

        <div>
        <?php if ($staffBotToken ?? false): ?>
        <div class="card">
            <div class="section-title"><?= t('settings.my_notifications') ?></div>
            <?php if ($myTelegramLinked): ?>
                <p style="font-size:14px;"><span class="badge success"><?= t('settings.connected') ?></span> — <?= t('settings.debt_messages_will_arrive') ?></p>
                <form method="post" action="/settings/telegram/staff/reset" data-confirm="<?= View::e(t('settings.tg_reset_confirm')) ?>">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-ghost btn-sm"><?= Icon::svg('swap') ?> <?= t('settings.tg_reset') ?></button>
                </form>
            <?php elseif ($myTelegramLinkUrl): ?>
                <p style="font-size:13px; color:var(--ink-secondary); margin-bottom:8px;">
                    <?= t('settings.scan_or_follow_link') ?>
                </p>
                <div id="staffQrBox" data-qr="<?= View::e($myTelegramLinkUrl) ?>" data-qr-size="140" style="margin-bottom:8px;"></div>
                <a href="<?= View::e($myTelegramLinkUrl) ?>" target="_blank" style="font-size:12px; word-break:break-all;">
                    <?= View::e($myTelegramLinkUrl) ?>
                </a>
                <script src="/assets/js/qr-render.js"></script>
                <?php /* QR рисует assets/js/app.js по data-qr. */ ?>
                <form method="post" action="/settings/telegram/staff/check" style="margin-top:10px;">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-ghost"><?= t('settings.i_followed_link') ?></button>
                </form>
            <?php endif; ?>

            <form method="post" action="/settings/telegram/staff/language" style="margin-top:14px;">
                <?= Csrf::field() ?>
                <div class="field">
                    <label for="my_bot_lang"><?= t('settings.my_bot_lang_label') ?></label>
                    <select id="my_bot_lang" name="bot_lang">
                        <option value=""<?= ($myBotLang ?? '') === '' ? ' selected' : '' ?>><?= t('settings.my_bot_lang_default') ?></option>
                        <?php foreach (\App\Core\I18n::AVAILABLE as $langCode => $langName): ?>
                            <option value="<?= View::e($langCode) ?>"<?= ($myBotLang ?? '') === $langCode ? ' selected' : '' ?>><?= View::e($langName) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="field-hint"><?= t('settings.my_bot_lang_hint') ?></p>
                </div>
                <button type="submit" class="btn btn-ghost"><?= t('common.save') ?></button>
            </form>
        </div>
        <?php elseif (!$isOwner): ?>
        <div class="card empty-state">
            <div class="empty-icon"><?= Icon::svg('bell') ?></div>
            <p><?= t('settings.owner_not_connected_bot') ?></p>
        </div>
        <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($isOwner): ?>
<div data-tab-panel="backup" style="display:none;">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:1.5rem; align-items:start;">
        <div class="card">
            <div class="section-title"><?= t('settings.db_backup_title') ?> <?= Icon::svg('cloud', '', 1.6) ?></div>
            <p style="font-size:13px; color:var(--ink-secondary);">
                <?= t('settings.db_backup_desc') ?>
            </p>
            <a href="/settings/backup.sql" class="btn btn-ghost"><?= Icon::svg('cloud') ?> <?= t('settings.download_backup') ?></a>
        </div>

        <div class="card" style="grid-column:1 / -1;">
            <div class="section-title"><?= t('restore.title') ?></div>
            <p style="font-size:13px; color:var(--ink-secondary);"><?= t('restore.desc') ?></p>

            <?php if (!empty($restoreReport)): ?>
                <div class="alert alert-success" role="status" style="display:block;">
                    <strong><?= t('restore.report_title') ?></strong>
                    <div style="font-size:13px; margin-top:6px;">
                        <?php foreach ($restoreReport['tables'] as $table => $n): ?>
                            <span style="display:inline-block; margin-right:12px;"><code><?= View::e((string) $table) ?></code>: <?= (int) $n ?></span>
                        <?php endforeach; ?>
                    </div>
                    <?php if (!empty($restoreReport['no_password'])): ?>
                        <p style="margin-top:8px;"><?= t('restore.report_no_password', ['list' => implode(', ', array_map('strval', $restoreReport['no_password']))]) ?></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(280px, 1fr)); gap:1.5rem;">
                <form method="post" action="/settings/restore" enctype="multipart/form-data" data-confirm="<?= View::e(t('restore.confirm_js')) ?>">
                    <?= Csrf::field() ?>
                    <div class="field">
                        <label for="backup_file"><?= t('restore.file') ?></label>
                        <input type="file" id="backup_file" name="backup_file" accept=".sql,text/plain" required>
                    </div>
                    <div class="field">
                        <label for="restore_password"><?= t('restore.password') ?></label>
                        <input type="password" id="restore_password" name="password" required autocomplete="current-password">
                    </div>
                    <div class="field">
                        <label style="display:flex; gap:8px; align-items:flex-start; font-weight:400;">
                            <input type="checkbox" name="confirm_replace" value="1" required>
                            <span><?= t('restore.confirm_label') ?></span>
                        </label>
                    </div>
                    <button type="submit" class="btn btn-danger-ghost"><?= t('restore.submit') ?></button>
                </form>

                <div>
                    <p style="font-size:13px; color:var(--ink-secondary);"><?= t('restore.rollback_desc') ?></p>
                    <?php if ($safetyCopyAt): ?>
                        <p style="font-size:14px;"><?= t('restore.safety_copy_at', ['date' => View::e($safetyCopyAt)]) ?></p>
                        <form method="post" action="/settings/restore/rollback" data-confirm="<?= View::e(t('restore.rollback_confirm_js')) ?>">
                            <?= Csrf::field() ?>
                            <div class="field">
                                <label for="rollback_password"><?= t('restore.password') ?></label>
                                <input type="password" id="rollback_password" name="password" required autocomplete="current-password">
                            </div>
                            <div class="field">
                                <label style="display:flex; gap:8px; align-items:flex-start; font-weight:400;">
                                    <input type="checkbox" name="confirm_replace" value="1" required>
                                    <span><?= t('restore.confirm_label') ?></span>
                                </label>
                            </div>
                            <button type="submit" class="btn btn-ghost"><?= Icon::svg('undo') ?> <?= t('restore.rollback_submit') ?></button>
                        </form>
                    <?php else: ?>
                        <p style="font-size:13px; color:var(--ink-secondary);"><?= t('restore.no_safety_copy') ?></p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="section-title"><?= t('settings.cloud_backup_title') ?></div>
            <p style="font-size:13px; color:var(--ink-secondary);">
                <?= t('settings.cloud_backup_desc') ?>
            </p>

            <?php if ($cloudBackupLastAt): ?>
                <p style="font-size:14px;">
                    <span class="badge success"><?= t('settings.configured') ?></span>
                    <?= t('settings.last_backup') ?>: <?= View::e($cloudBackupLastAt) ?>
                </p>
            <?php endif; ?>

            <form method="post" action="/settings/backup-cloud">
                <?= Csrf::field() ?>
                <div class="field">
                    <label for="backup_cloud_folder"><?= t('settings.cloud_folder_path') ?></label>
                    <input type="text" id="backup_cloud_folder" name="backup_cloud_folder"
                           value="<?= View::e($cloudBackupFolder) ?>"
                           placeholder="<?= View::e(t('settings.backup_path_placeholder')) ?>">
                    <p class="field-hint">
                        <?= t('settings.cloud_folder_hint') ?>
                    </p>
                </div>
                <button type="submit" class="btn btn-primary"><?= t('common.save') ?></button>
            </form>

            <?php if ($cloudBackupFolder): ?>
                <form method="post" action="/settings/backup-cloud/run" style="margin-top:10px;">
                    <?= Csrf::field() ?>
                    <button type="submit" class="btn btn-ghost"><?= t('settings.backup_now') ?></button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<?php if ($isOwner): ?>
<div data-tab-panel="shop" style="display:none;">
    <form method="post" action="/settings/shop" class="card settings-shop" enctype="multipart/form-data">
        <?= Csrf::field() ?>
        <div class="section-title"><?= t('settings.brand_title') ?></div>
        <p class="field-hint"><?= t('settings.brand_hint') ?></p>
        <div class="brand-setting">
            <img src="<?= View::e(\App\Core\Brand::logoUrl()) ?>" alt="" class="brand-preview">
            <div class="field">
                <label for="shop_logo"><?= t('settings.brand_logo') ?></label>
                <input type="file" id="shop_logo" name="shop_logo" accept="image/png,image/jpeg,image/webp,image/gif">
                <p class="field-hint"><?= t('settings.brand_logo_hint') ?></p>
                <?php if (\App\Core\Brand::customLogo() !== null): ?>
                    <label style="display:flex; gap:6px; align-items:center; font-weight:400;"><input type="checkbox" name="shop_logo_remove" value="1"> <?= t('settings.brand_logo_remove') ?></label>
                <?php endif; ?>
            </div>
        </div>
        <div class="section-title" style="margin-top:1rem;"><?= t('settings.shop_contacts') ?></div>
        <p class="field-hint"><?= t('settings.shop_contacts_hint') ?></p>
        <?php foreach (\App\Core\ShopInfo::FIELDS as $key => $labelKey): ?>
            <?php if ($key === 'shop_legal_name'): ?>
                <div class="section-title" style="margin-top:1rem;"><?= t('settings.shop_requisites') ?></div>
                <p class="field-hint"><?= t('settings.shop_requisites_hint') ?></p>
            <?php endif; ?>
            <div class="field">
                <label for="<?= $key ?>"><?= t($labelKey) ?></label>
                <input type="text" id="<?= $key ?>" name="<?= $key ?>" maxlength="255" value="<?= View::e($key === 'shop_name' ? (string) \App\Core\Settings::get('shop_name', '') : $shopInfo[$key]) ?>"<?= $key === 'shop_name' ? ' placeholder="' . View::e($shopInfo['shop_name']) . '"' : '' ?>>
            </div>
        <?php endforeach; ?>
        <div class="section-title" style="margin-top:1rem;"><?= t('settings.regional_title') ?></div>
        <p class="field-hint"><?= t('settings.regional_hint') ?></p>
        <div class="field">
            <label for="currency_label"><?= t('settings.currency_label') ?></label>
            <input type="text" id="currency_label" name="currency_label" maxlength="12" value="<?= View::e((string) \App\Core\Settings::get('currency_label', '')) ?>" placeholder="<?= View::e(\App\Core\I18n::defaultCurrency()) ?>">
        </div>
        <div class="field">
            <label for="timezone"><?= t('settings.timezone') ?></label>
            <select id="timezone" name="timezone">
                <?php $tzNow = \App\Core\Clock::zone(); ?>
                <?php foreach (\App\Core\Clock::CHOICES as $tz): ?>
                    <option value="<?= View::e($tz) ?>"<?= $tz === $tzNow ? ' selected' : '' ?>><?= View::e(\App\Core\Clock::label($tz)) ?></option>
                <?php endforeach; ?>
            </select>
            <p class="field-hint"><?= t('settings.timezone_hint') ?></p>
        </div>
        <div class="section-title" style="margin-top:1rem;"><?= t('settings.contract_text') ?></div>
        <p class="field-hint"><?= View::e(t('settings.contract_text_hint', ['items' => '{items}', 'schedule' => '{schedule}'])) ?></p>
        <details class="contract-placeholders">
            <summary><?= t('settings.contract_placeholders') ?></summary>
            <ul>
                <?php foreach (array_merge(\App\Core\ContractTemplate::PLACEHOLDERS, ['items', 'schedule']) as $ph): ?>
                    <li><code>{<?= $ph ?>}</code> — <?= t('contract.ph_' . $ph) ?></li>
                <?php endforeach; ?>
            </ul>
        </details>
        <?php foreach (['ru' => 'settings.contract_ru', 'uz' => 'settings.contract_uz'] as $cLang => $cLabel): ?>
            <?php $cKey = \App\Core\ContractTemplate::settingKey($cLang); ?>
            <div class="field">
                <label for="<?= $cKey ?>"><?= t($cLabel) ?></label>
                <textarea id="<?= $cKey ?>" name="<?= $cKey ?>" rows="8" maxlength="<?= \App\Core\ContractTemplate::MAX_LENGTH ?>"><?= View::e((string) \App\Core\Settings::get($cKey, '')) ?></textarea>
                <details class="contract-sample">
                    <summary><?= t('settings.contract_sample') ?></summary>
                    <textarea rows="8" readonly aria-label="<?= t('settings.contract_sample') ?>"><?= View::e(\App\Core\ContractTemplate::defaultText($cLang)) ?></textarea>
                </details>
            </div>
        <?php endforeach; ?>
        <div class="section-title" style="margin-top:1rem;"><?= t('settings.shop_credit') ?></div>
        <div class="field">
            <label for="creditLimitDefault"><?= t('rating.default_limit') ?></label>
            <input type="text" inputmode="decimal" data-money id="creditLimitDefault" name="credit_limit_default" value="<?= View::e(View::moneyInput($creditLimitDefault, true)) ?>">
            <p class="field-hint"><?= t('rating.default_limit_hint') ?></p>
        </div>
        <p class="field-hint"><?= t('rating.explain') ?></p>
        <button type="submit" class="btn btn-primary"><?= Icon::svg('check') ?> <?= t('common.save') ?></button>
    </form>
</div>
<?php endif; ?>

<?php if ($isOwner): ?>
<?php // «Скрытие сумм» (этап 7.3). Что главная открывается скрытой — не настройка: выключателя нет (решение владельца). ?>
<div data-tab-panel="privacy" style="display:none;">
    <form method="post" action="/settings/privacy" class="card settings-privacy">
        <?= Csrf::field() ?>
        <div class="section-title"><?= Icon::svg('eye-off') ?> <?= t('settings.privacy_title') ?></div>
        <p class="field-hint"><?= t('settings.privacy_hint') ?></p>
        <fieldset class="field">
            <legend><?= t('settings.privacy_autohide') ?></legend>
            <div class="ui-seg" role="radiogroup">
                <?php foreach (\App\Core\Privacy::AUTOHIDE_CHOICES as $m): ?>
                    <label class="privacy-choice"><input type="radio" name="autohide" value="<?= $m ?>"<?= $privacyAutoHide === $m ? ' checked' : '' ?>>
                        <span><?= $m > 0 ? t('settings.privacy_minutes', ['n' => $m]) : t('settings.privacy_never') ?></span></label>
                <?php endforeach; ?>
            </div>
            <p class="field-hint"><?= t('settings.privacy_autohide_hint') ?></p>
        </fieldset>
        <label class="privacy-pin-opt"><input type="checkbox" name="require_pin" value="1"<?= $privacyPin ? ' checked' : '' ?>>
            <span><b><?= t('settings.privacy_pin') ?></b><small><?= t('settings.privacy_pin_hint') ?></small></span></label>
        <button type="submit" class="btn btn-primary"><?= Icon::svg('check') ?> <?= t('common.save') ?></button>
    </form>
</div>
<?php endif; ?>

<div data-tab-panel="system" style="display:none;">
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:1.5rem; align-items:start;">
        <div class="card">
            <div class="section-title"><?= t('settings.system_health') ?></div>
            <p style="font-size:13px; color:var(--ink-secondary);">
                <?= t('settings.system_health_desc') ?>
            </p>

            <table class="data" style="margin-bottom:14px;">
                <tbody>
                    <tr><td style="color:var(--ink-secondary);"><?= t('settings.data_size') ?></td><td><strong><?= View::e($healthDataSize ?? '—') ?></strong></td></tr>
                    <tr><td style="color:var(--ink-secondary);"><?= t('settings.php_version') ?></td><td><?= View::e($healthPhpVersion) ?></td></tr>
                    <tr><td style="color:var(--ink-secondary);"><?= t('settings.telegram_send_method') ?></td><td><?= $healthCurl ? t('settings.curl_reliable') : t('settings.fallback_method') ?></td></tr>
                    <tr><td style="color:var(--ink-secondary);"><?= t('settings.bot_worker') ?></td><td><?= $botWorkerAlive ? '<span class="badge success">' . t('settings.bot_worker_on') . '</span>' : '<span class="badge warning">' . t('settings.bot_worker_off') . '</span>' ?></td></tr>
                </tbody>
            </table>

            <p style="font-size:12px; color:var(--ink-secondary); margin-bottom:6px;">
                <?= t('settings.data_size_explainer') ?>
            </p>

            <?php if (!$healthLog): ?>
                <p style="font-size:13px; color:var(--ink-secondary);"><?= t('settings.no_errors') ?></p>
            <?php else: ?>
                <details>
                    <summary style="cursor:pointer; font-size:13px; color:var(--ink-secondary);">
                        <?= t('settings.recent_entries') ?> (<?= count($healthLog) ?>)
                    </summary>
                    <div style="max-height:260px; overflow-y:auto; margin-top:8px; background:var(--paper); border-radius:var(--radius-sm); padding:10px 12px;">
                        <?php foreach ($healthLog as $line): ?>
                            <div style="font-family:monospace; font-size:11.5px; color:var(--ink-secondary); white-space:pre-wrap; margin-bottom:4px;"><?= View::e($line) ?></div>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
        </div>

        <?php if (Auth::can('activity.view')): ?>
        <div class="card">
            <div class="section-title"><?= t('settings.activity_log') ?></div>
            <p style="font-size:13px; color:var(--ink-secondary);"><?= t('activity.card_desc') ?></p>
            <a href="/settings/activity" class="btn btn-ghost"><?= Icon::svg('receipt') ?> <?= t('activity.open') ?></a>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal-backdrop" id="resetPwdModal" style="display:none;">
    <div class="modal-box">
        <button type="button" class="modal-close" aria-label="<?= t('common.close') ?>"><?= Icon::svg('x') ?></button>
        <h3 id="resetPwdTitle"><?= t('settings.new_password_title') ?></h3>
        <form method="post" id="resetPwdForm" style="text-align:left;">
            <?= Csrf::field() ?>
            <div class="field">
                <label for="reset_new_password"><?= t('settings.new_password') ?></label>
                <input type="password" id="reset_new_password" name="new_password" required minlength="<?= Auth::MIN_PASSWORD_LENGTH ?>" autocomplete="new-password">
            </div>
            <div class="field">
                <label for="reset_new_password_confirm"><?= t('settings.repeat_password') ?></label>
                <input type="password" id="reset_new_password_confirm" name="new_password_confirm" required minlength="<?= Auth::MIN_PASSWORD_LENGTH ?>" autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary btn-block"><?= Icon::svg('check') ?> <?= t('settings.save_password') ?></button>
        </form>
    </div>
</div>

<?= View::data('settings-data', ['newPasswordFor' => t('settings.new_password_for')]) ?>
<script src="/assets/js/pages/settings.js"></script>
