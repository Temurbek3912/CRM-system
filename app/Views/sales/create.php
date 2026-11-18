<?php
use App\Core\Csrf;
use App\Core\Icon;
use App\Core\View;
/** @var array $errors */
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
    <?= Csrf::field() ?>
    <input type="hidden" name="client_id" id="clientIdInput">
    <input type="hidden" name="cart_json" id="cartJsonInput">

    <div style="display:grid; grid-template-columns:1.4fr 1fr; gap:1.5rem; align-items:start;">
        <div>
            <div class="card">
                <h3><?= Icon::svg('box', '', 1.6) ?> <?= t('nav.products') ?></h3>
                <div style="position:relative;">
                    <span style="position:absolute; left:13px; top:12px; color:var(--ink-muted); pointer-events:none;"><?= Icon::svg('search', '', 1.7) ?></span>
                    <input type="text" id="productSearch" placeholder="<?= t('sales.product_search_placeholder') ?>" aria-label="<?= t('sales.product_search_placeholder') ?>" autocomplete="off" autofocus style="padding-left:38px;">
                    <div id="productResults" class="search-dropdown"></div>
                </div>

                <div class="table-scroll">
                <table class="data stack-sm cart-table" style="margin-top:14px;">
                    <thead><tr><th><?= t('common.product') ?></th><th style="width:70px;"><?= t('sales.qty') ?></th><th style="width:110px;"><?= t('sales.price') ?></th><th style="width:100px;"><?= t('common.amount') ?></th><th style="width:70px;text-align:center;"><?= t('sales.on_credit_short') ?></th><th></th></tr></thead>
                    <tbody id="cartBody">
                        <tr id="cartEmptyRow" class="stack-note"><td colspan="6" style="color:var(--ink-secondary);"><?= t('sales.cart_empty') ?></td></tr>
                    </tbody>
                </table>
                </div>
            </div>
        </div>

        <div>
            <div class="card">
                <h3><?= Icon::svg('users', '', 1.6) ?> <?= t('common.client') ?></h3>
                <div style="position:relative;">
                    <span style="position:absolute; left:13px; top:12px; color:var(--ink-muted); pointer-events:none;"><?= Icon::svg('search', '', 1.7) ?></span>
                    <input type="text" id="clientSearch" placeholder="<?= t('sales.client_search_placeholder') ?>" aria-label="<?= t('sales.client_search_placeholder') ?>" autocomplete="off" style="padding-left:38px;">
                    <div id="clientResults" class="search-dropdown"></div>
                </div>
                <div id="selectedClient" style="margin-top:10px; font-size:14px;"></div>
                <p style="font-size:13px; margin-top:8px;">
                    <?= t('sales.not_in_list') ?> <a href="/clients/create" target="_blank" class="tap-link"><?= t('sales.add_new_client') ?></a>
                </p>
            </div>

            <div class="card">
                <h3><?= t('sales.installment_card_title') ?></h3>
                <p id="noCreditNote" style="font-size:13px; color:var(--ink-secondary);">
                    <?= t('sales.installment_hint') ?>
                </p>
                <div id="installmentFields" style="display:none;">
                    <div class="field">
                        <label for="months"><?= t('sales.months') ?></label>
                        <input type="number" id="months" name="months" min="1" max="24" value="3">
                    </div>
                    <div class="field">
                        <label for="down_payment"><?= t('sales.down_payment_label') ?></label>
                        <input type="number" id="down_payment" name="down_payment" min="0" step="any" value="0">
                    </div>
                    <p style="font-size:13px; color:var(--ink-secondary);"><?= t('sales.monthly_payment') ?>: <strong id="monthlyPreview">—</strong></p>
                </div>
            </div>

            <div class="card">
                <div style="display:flex; justify-content:space-between; font-size:15px; margin-bottom:6px;">
                    <span><?= t('sales.grand_total') ?></span>
                    <strong id="totalPreview" style="font-family:var(--font-display); font-size:22px; color:var(--accent-dark);">0 <?= t('common.currency') ?></strong>
                </div>
                <div id="splitPreview" style="font-size:13px; color:var(--ink-secondary); margin-bottom:14px; display:none;">
                    <div style="display:flex; justify-content:space-between;"><span><?= t('common.cash') ?></span><span id="cashPreview">0 <?= t('common.currency') ?></span></div>
                    <div style="display:flex; justify-content:space-between;"><span><?= t('sales.on_credit_short') ?></span><span id="creditPreview">0 <?= t('common.currency') ?></span></div>
                </div>

                <div id="cashMethodBox" style="margin-bottom:14px; display:none;">
                    <label style="margin-bottom:6px;"><?= t('sales.immediate_payment_label') ?></label>
                    <div style="display:flex; gap:16px; font-size:14px;">
                        <label style="display:flex; align-items:center; gap:6px;">
                            <input type="radio" name="cash_payment_method" value="cash" checked style="width:auto;"> <?= t('common.cash') ?>
                        </label>
                        <label style="display:flex; align-items:center; gap:6px;">
                            <input type="radio" name="cash_payment_method" value="card" style="width:auto;"> <?= t('common.card') ?>
                        </label>
                    </div>
                </div>

                <button type="submit" class="btn btn-accent btn-lg btn-block"><?= Icon::svg('cart') ?> <?= t('sales.submit') ?></button>
            </div>
        </div>
    </div>
</form>

<style>
.search-dropdown {
    position:absolute; left:0; right:0; top:100%; z-index:20;
    background:var(--surface); border:1px solid var(--border-strong); border-radius:var(--radius-sm);
    margin-top:4px; max-height:220px; overflow-y:auto; display:none;
}
.search-dropdown .item { padding:10px 12px; font-size:14px; cursor:pointer; border-bottom:1px solid var(--border); }
.search-dropdown .item:last-child { border-bottom:none; }
.search-dropdown .item:hover { background:var(--paper); }
.search-dropdown .item.active { background:var(--paper); box-shadow:inset 3px 0 0 var(--brand-plum-dark); }
.search-dropdown .item .muted { color:var(--ink-secondary); font-size:12px; }
</style>

<?= View::data('sale-data', [
    'trashIcon'      => Icon::svg('trash'),
    'currency'       => t('common.currency'),
    'canChangePrice' => \App\Core\Auth::can('sales.change_price'),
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
    ],
]) ?>
<script src="/assets/js/pages/sale-create.js"></script>
