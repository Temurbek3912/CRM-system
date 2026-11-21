<?php
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $errors */
/** @var array|null $initialClient */
$initialClient = $initialClient ?? null;
?>
<div class="topbar">
    <div>
        <h1><?= t('nav.new_sale') ?></h1>
        <p class="topbar-sub"><?= t('sales.create_subtitle') ?></p>
    </div>
</div>

<?php foreach ($errors as $err): ?>
    <div class="alert alert-danger"><?= Icon::svg('alert') ?> <?= View::e($err) ?></div>
<?php endforeach; ?>

<form method="post" action="/sales" id="saleForm">
    <?= Csrf::field() ?><?= \App\Core\FormOnce::field() ?>
    <input type="hidden" name="client_id" id="clientIdInput">
    <input type="hidden" name="cart_json" id="cartJsonInput">

    <div class="pos">
        <section class="card pos-cart">
            <div class="pos-search">
                <span class="pos-search-icon"><?= Icon::svg('search', '', 1.7) ?></span>
                <input type="text" id="productSearch" placeholder="<?= t('sales.product_search_placeholder') ?>" aria-label="<?= t('sales.product_search_placeholder') ?>" aria-keyshortcuts="F2" autocomplete="off" autofocus>
                <kbd>F2</kbd>
                <div id="productResults" class="search-dropdown"></div>
            </div>

            <div class="table-scroll">
            <table class="data stack-sm cart-table">
                <thead><tr><th><?= t('common.product') ?></th><th class="num"><?= t('sales.price') ?></th><th><?= t('sales.qty') ?></th><th class="num"><?= t('common.amount') ?></th><th><?= t('sales.on_credit_short') ?></th><th></th></tr></thead>
                <tbody id="cartBody">
                    <tr id="cartEmptyRow" class="stack-note"><td colspan="6"><?= t('sales.cart_empty') ?></td></tr>
                </tbody>
            </table>
            </div>
            <p class="field-hint pos-hint"><?= t('sales.pos_hint') ?></p>
        </section>

        <aside class="pos-panel">
            <section class="card">
                <h2 class="pos-h"><?= Icon::svg('users', '', 1.6) ?> <?= t('common.client') ?> <kbd>F4</kbd></h2>
                <div id="selectedClient"></div>
                <div class="pos-client-search" id="clientSearchBox">
                    <span class="pos-search-icon"><?= Icon::svg('search', '', 1.7) ?></span>
                    <input type="text" id="clientSearch" placeholder="<?= t('sales.client_search_placeholder') ?>" aria-label="<?= t('sales.client_search_placeholder') ?>" aria-keyshortcuts="F4" autocomplete="off">
                    <div id="clientResults" class="search-dropdown"></div>
                </div>
                <p class="field-hint">
                    <?php if (\App\Core\Auth::can('clients.create')): ?><?= t('sales.not_in_list') ?> <a href="/clients/create" target="_blank" class="tap-link"><?= t('sales.add_new_client') ?></a><?php endif; ?>
                </p>
            </section>

            <section class="card">
                <h2 class="pos-h"><?= t('sales.total_title') ?></h2>
                <div class="pos-line"><span><?= t('sales.items_count_label') ?> <span id="itemsCount">0</span></span><span id="subtotalPreview">0 <?= t('common.currency') ?></span></div>
                <div class="pos-line pos-total"><span><?= t('sales.grand_total') ?></span><strong id="totalPreview">0 <?= t('common.currency') ?></strong></div>
                <div id="splitPreview" style="display:none;">
                    <div class="pos-line"><span><?= t('sales.pay_now') ?></span><span id="cashPreview">0 <?= t('common.currency') ?></span></div>
                    <div class="pos-line"><span><?= t('sales.on_credit_short') ?></span><span id="creditPreview">0 <?= t('common.currency') ?></span></div>
                    <p class="pos-limit-warn" id="limitWarning" role="status" hidden></p>
                </div>
            </section>

            <section class="card" id="installmentCard">
                <h2 class="pos-h"><?= t('sales.installment_card_title') ?></h2>
                <p id="noCreditNote" class="field-hint"><?= t('sales.installment_hint') ?></p>
                <div id="installmentFields" style="display:none;">
                    <div class="pos-row2">
                        <div class="field">
                            <label for="months"><?= t('sales.months') ?></label>
                            <div class="segmented month-chips" role="group" aria-label="<?= t('sales.months') ?>">
                                <?php foreach ([3, 6, 9, 12] as $m): ?>
                                    <button type="button" data-months="<?= $m ?>"<?= $m === 3 ? ' class="active"' : '' ?>><?= $m ?></button>
                                <?php endforeach; ?>
                            </div>
                            <input type="number" id="months" name="months" min="1" max="24" value="3" class="months-input">
                        </div>
                        <div class="field">
                            <label for="down_payment"><?= t('sales.down_payment_label') ?></label>
                            <input type="text" inputmode="decimal" data-money id="down_payment" name="down_payment" value="0">
                        </div>
                    </div>
                    <p class="field-hint"><?= t('sales.monthly_payment') ?>: <strong id="monthlyPreview">—</strong></p>
                </div>
            </section>

            <section class="card" id="cashMethodBox" style="display:none;">
                <fieldset class="segmented-field">
                    <legend class="pos-h"><?= t('sales.pay_now') ?>: <strong id="nowPreview">0</strong></legend>
                    <div class="segmented">
                        <label class="active"><input type="radio" name="cash_payment_method" value="cash" checked> <?= Icon::svg('cash') ?> <?= t('common.cash') ?></label>
                        <label><input type="radio" name="cash_payment_method" value="card"> <?= Icon::svg('card') ?> <?= t('common.card') ?></label>
                    </div>
                </fieldset>
                <div id="receivedBox">
                    <div class="field">
                        <label for="receivedInput"><?= t('sales.received') ?></label>
                        <input type="text" inputmode="decimal" data-money id="receivedInput" autocomplete="off">
                    </div>
                    <div class="change-box" id="changeBox" hidden><span><?= t('sales.change') ?></span><strong id="changePreview">0</strong></div>
                    <p class="field-hint danger" id="shortPreview" hidden></p>
                </div>
            </section>

            <button type="submit" class="btn btn-accent btn-lg btn-block" id="saleSubmit" disabled aria-keyshortcuts="F9"><?= Icon::svg('cart') ?> <?= t('sales.submit') ?> <kbd>F9</kbd></button>
        </aside>
    </div>
</form>

<?= View::data('sale-data', [
    'trashIcon'      => Icon::svg('trash'),
    'currency'       => t('common.currency'),
    'canChangePrice' => \App\Core\Auth::can('sales.change_price'),
    'initialClient'  => $initialClient,
    'msg'            => [
        'stockWord'   => t('sales.stock_word'),
        'changeLink'  => t('sales.change_client_link'),
        'emptyCart'   => t('sales.cart_empty'),
        'needProduct' => t('sales.alert_need_product'),
        'needClient'  => t('sales.alert_need_client'),
        'searchFailed'=> t('sales.search_failed'),
        'qty'         => t('sales.qty'),
        'price'       => t('sales.price'),
        'priceLocked' => t('sales.price_locked'),
        'onCredit'    => t('sales.on_credit_short'),
        'remove'      => t('common.delete'),
        'less'        => t('sales.qty_less'),
        'more'        => t('sales.qty_more'),
        'inStock'     => t('sales.in_stock', ['count' => '{count}']),
        'debt'        => t('search.debt'),
        'overdue'     => t('status.overdue'),
        'short'       => t('sales.short', ['amount' => '{amount}']),
        'firstDue'    => t('sales.first_due', ['date' => '{date}']),
        'limit'       => t('rating.limit_short', ['limit' => '{limit}']),
        'overLimit'   => \App\Core\Auth::can('sales.exceed_limit')
            ? t('rating.over_limit_manager', ['debt' => '{debt}', 'limit' => '{limit}'])
            : t('rating.over_limit_cashier', ['debt' => '{debt}', 'limit' => '{limit}']),
        'gradeTitle'  => t('rating.label'),
    ],
]) ?>
<script src="/assets/js/pages/sale-create.js"></script>
