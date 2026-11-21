<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Activity;
use App\Core\AppLog;
use App\Core\Barcode;
use App\Core\Csrf;
use App\Core\FormOnce;
use App\Core\Database;
use App\Core\Money;
use App\Core\Upload;
use App\Core\View;
use PDO;

class ProductController
{
    public function index(): void
    {
        Auth::requireLogin();
        $db = Database::connection();
        $location = ($_GET['loc'] ?? 'shop') === 'warehouse' ? 'warehouse' : 'shop';
        $q = trim((string) ($_GET['q'] ?? ''));
        $categoryId = (int) ($_GET['cat'] ?? 0);
        $stock = in_array($_GET['stock'] ?? '', ['low', 'out'], true) ? $_GET['stock'] : 'all';
        // Вид «таблица / плитка» запоминаем в сессии: по умолчанию таблица (этап 3).
        if (in_array($_GET['view'] ?? '', ['table', 'grid'], true)) {
            $_SESSION['products_view'] = $_GET['view'];
        }
        $view = $_SESSION['products_view'] ?? 'table';

        $where = 'p.branch_id = :b AND p.is_active = 1';
        $params = ['b' => Auth::branchId()];
        if ($q !== '') {
            $where .= ' AND (p.model LIKE :q1 OR p.barcode LIKE :q2)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $params += ['q1' => $like, 'q2' => $like];
        }
        if ($categoryId > 0) {
            $where .= ' AND p.category_id = :cat';
            $params['cat'] = $categoryId;
        }
        if ($stock === 'low') {
            $where .= ' AND p.qty_in_stock <= p.min_stock_alert';
        } elseif ($stock === 'out') {
            $where .= ' AND p.qty_in_stock <= 0';
        }

        // Счётчики вкладок «В магазине / Дома» — с теми же фильтрами, чтобы было видно, где искать.
        $counts = $db->prepare("SELECT p.location, COUNT(*) AS cnt FROM products p WHERE {$where} GROUP BY p.location");
        $counts->execute($params);
        $byLoc = ['shop' => 0, 'warehouse' => 0];
        foreach ($counts->fetchAll() as $row) {
            $byLoc[$row['location']] = (int) $row['cnt'];
        }

        $stmt = $db->prepare(
            "SELECT p.*, c.name AS category_name
             FROM products p
             LEFT JOIN categories c ON c.id = p.category_id
             WHERE {$where} AND p.location = :loc
             ORDER BY p.created_at DESC"
        );
        $stmt->execute($params + ['loc' => $location]);

        View::render('products/index', [
            'products'   => $stmt->fetchAll(),
            'location'   => $location,
            'q'          => $q,
            'categoryId' => $categoryId,
            'stock'      => $stock,
            'view'       => $view,
            'byLoc'      => $byLoc,
            'categories' => $db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll(),
        ]);
    }

    public function create(): void
    {
        Auth::requirePermission('products.manage');
        $db = Database::connection();
        $categories = $db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();

        View::render('products/create', ['categories' => $categories, 'errors' => []]);
    }

    public function store(): void
    {
        Auth::requirePermission('products.manage');
        Csrf::requireValid();

        $model          = trim($_POST['model'] ?? '');
        $categoryId     = (int) ($_POST['category_id'] ?? 0) ?: null;
        // Закупку задаёт только тот, кому её видно (products.view_cost, этап 7.8); остальным — 0, владелец допишет.
        $purchasePrice  = Auth::can('products.view_cost') ? Money::parse($_POST['purchase_price'] ?? '0') : 0.0;
        $salePrice      = Money::parse($_POST['sale_price'] ?? '0');
        $qty            = (int) ($_POST['qty_in_stock'] ?? 0);
        $minStock       = (int) ($_POST['min_stock_alert'] ?? 2);
        $location       = ($_POST['location'] ?? 'shop') === 'warehouse' ? 'warehouse' : 'shop';

        $errors = [];
        if ($model === '') {
            $errors[] = t('err.product_name_required');
        }
        if ($salePrice <= 0) {
            $errors[] = t('err.price_positive');
        }
        if ($salePrice > 0 && $purchasePrice > 0 && $salePrice < $purchasePrice) {
            $errors[] = t('err.price_below_cost');
        }

        // Фото товара — полностью необязательно, ошибка загрузки не блокирует
        // сохранение (если файл не пришёл вообще, Upload::image просто вернёт
        // пустой путь, а не ошибку).
        [$photoOk, $photoPathOrError] = Upload::image($_FILES['photo'] ?? [], 'products');
        if (!$photoOk) {
            $errors[] = $photoPathOrError;
        }

        if ($errors) {
            $db = Database::connection();
            $categories = $db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
            View::render('products/create', compact('categories', 'errors'));
            return;
        }

        $db = Database::connection();
        $db->beginTransaction();

        try {
            $stmt = $db->prepare(
                'INSERT INTO products (branch_id, category_id, model, purchase_price, sale_price, qty_in_stock, min_stock_alert, location, photo, created_at)
                 VALUES (:branch_id, :category_id, :model, :purchase_price, :sale_price, :qty, :min_stock, :location, :photo, NOW())'
            );
            $stmt->execute([
                'branch_id'      => Auth::branchId(),
                'category_id'    => $categoryId,
                'model'          => $model,
                'purchase_price' => $purchasePrice,
                'sale_price'     => $salePrice,
                'qty'            => $qty,
                'min_stock'      => $minStock,
                'location'       => $location,
                'photo'          => $photoPathOrError ?: null,
            ]);
            $productId = (int) $db->lastInsertId();

            // Код генерируется автоматически сразу после создания товара —
            // вручную придумывать и вбивать номер штрихкода больше не нужно.
            $barcode = Barcode::generateForProduct($productId);
            $update = $db->prepare('UPDATE products SET barcode = :code WHERE id = :id');
            $update->execute(['code' => $barcode, 'id' => $productId]);

            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            AppLog::write('Product create failed: ' . $e->getMessage());
            View::render('products/create', [
                'categories' => $db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll(),
                'errors'     => [t('err.product_save_failed')],
            ]);
            return;
        }

        Activity::log('create', 'product', $productId, "model={$model}, barcode={$barcode}");

        header('Location: /products/' . $productId . '/barcode');
        exit;
    }

    /** Печатная страница со штрихкодом только что созданного (или любого) товара. */
    public function barcodeLabel(int $id): void
    {
        Auth::requirePermission('labels.print');
        $db = Database::connection();

        $stmt = $db->prepare('SELECT * FROM products WHERE id = :id AND branch_id = :b');
        $stmt->execute(['id' => $id, 'b' => Auth::branchId()]);
        $product = $stmt->fetch();

        if (!$product) {
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        $copies = max(1, min(50, (int) ($_GET['copies'] ?? 1)));

        View::render('products/barcode_label', ['product' => $product, 'copies' => $copies], withLayout: false);
    }

    /**
     * Раздел «Штрихкоды» (этап 7.2): найти товар и напечатать его наклейку — та же страница наклейки, что и из карточки
     * товара. Выбор нескольких товаров, размер ленты и логотип — пункт 7.11.
     */
    public function barcodes(): void
    {
        Auth::requirePermission('labels.print');
        $q = trim((string) ($_GET['q'] ?? ''));
        $params = ['b' => Auth::branchId()];
        $where = 'p.branch_id = :b AND p.is_active = 1';
        if ($q !== '') {
            $where .= ' AND (p.model LIKE :q OR p.barcode LIKE :q2)';
            $params['q'] = '%' . $q . '%';
            $params['q2'] = $q . '%';
        }
        $stmt = Database::connection()->prepare(
            "SELECT p.id, p.model, p.barcode, p.sale_price, p.qty_in_stock, p.location, c.name AS category_name
             FROM products p LEFT JOIN categories c ON c.id = p.category_id
             WHERE {$where} ORDER BY p.model LIMIT 200"
        );
        $stmt->execute($params);
        View::render('products/barcodes', ['products' => $stmt->fetchAll(), 'q' => $q]);
    }

    /** JSON-поиск товара по названию или штрихкоду — используется в корзине продажи. */
    public function search(): void
    {
        Auth::requireLogin();
        $q = trim($_GET['q'] ?? '');
        header('Content-Type: application/json; charset=utf-8');

        $db = Database::connection();

        if ($q === '') {
            // Пустой запрос — список по алфавиту, чтобы можно было открыть
            // выпадающий список и выбрать товар, даже ничего не печатая.
            $stmt = $db->prepare(
                "SELECT id, model, barcode, sale_price, qty_in_stock, photo FROM products
                 WHERE branch_id = :b AND is_active = 1 AND location = 'shop'
                 ORDER BY model LIMIT 8"
            );
            $stmt->execute(['b' => Auth::branchId()]);
            echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
            return;
        }

        $stmt = $db->prepare(
            "SELECT id, model, barcode, sale_price, qty_in_stock, photo FROM products
             WHERE branch_id = :b AND is_active = 1 AND location = 'shop' AND (model LIKE :q OR barcode LIKE :q2)
             ORDER BY model LIMIT 8"
        );
        $stmt->execute(['b' => Auth::branchId(), 'q' => '%' . $q . '%', 'q2' => $q . '%']);
        echo json_encode($stmt->fetchAll(), JSON_UNESCAPED_UNICODE);
    }

    /** Переместить товар между складом (дома) и магазином — продавать можно только то, что в магазине. */
    public function moveLocation(int $id): void
    {
        Auth::requirePermission('stock.move');
        Csrf::requireValid();

        $db = Database::connection();
        $product = $this->findOwnedProduct($db, $id);
        if (!$product) {
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        $newLocation = $product['location'] === 'shop' ? 'warehouse' : 'shop';
        $db->prepare('UPDATE products SET location = :loc WHERE id = :id')
           ->execute(['loc' => $newLocation, 'id' => $id]);

        Activity::log('move_location', 'product', $id, "location={$newLocation}");
        $_SESSION['flash_success'] = $newLocation === 'shop'
            ? t('flash.moved_to_store')
            : t('flash.moved_to_warehouse');

        // Только адрес внутри сайта (раньше значение из формы шло в Location как есть — открытый редирект).
        $back = DebtController::safeRedirect($_POST['redirect'] ?? '', '/products');
        header('Location: ' . $back);
        exit;
    }

    public function edit(int $id): void
    {
        Auth::requirePermission('products.manage');
        $db = Database::connection();

        $product = $this->findOwnedProduct($db, $id);
        if (!$product) {
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        $categories = $db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
        View::render('products/edit', ['product' => $product, 'categories' => $categories, 'errors' => []]);
    }

    public function update(int $id): void
    {
        Auth::requirePermission('products.manage');
        Csrf::requireValid();

        $db = Database::connection();
        $product = $this->findOwnedProduct($db, $id);
        if (!$product) {
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        $model         = trim($_POST['model'] ?? '');
        $categoryId    = (int) ($_POST['category_id'] ?? 0) ?: null;
        // Без права видеть закупку поле не показывается — прежняя закупка остаётся (этап 7.8).
        $purchasePrice = Auth::can('products.view_cost') ? Money::parse($_POST['purchase_price'] ?? '0') : (float) $product['purchase_price'];
        $salePrice     = Money::parse($_POST['sale_price'] ?? '0');
        $minStock      = (int) ($_POST['min_stock_alert'] ?? 2);
        $isActive      = isset($_POST['is_active']) ? 1 : 0;

        $errors = [];
        if ($model === '') {
            $errors[] = t('err.product_name_required');
        }
        if ($salePrice <= 0) {
            $errors[] = t('err.price_positive');
        }

        [$photoOk, $photoPathOrError] = Upload::image($_FILES['photo'] ?? [], 'products');
        if (!$photoOk) {
            $errors[] = $photoPathOrError;
        }

        if ($errors) {
            $categories = $db->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
            View::render('products/edit', ['product' => array_merge($product, $_POST), 'categories' => $categories, 'errors' => $errors]);
            return;
        }

        $photo = $photoPathOrError ?: $product['photo'];

        $db->prepare(
            'UPDATE products SET model=:model, category_id=:cat, purchase_price=:pp, sale_price=:sp,
                min_stock_alert=:min, is_active=:active, photo=:photo WHERE id=:id'
        )->execute([
            'model'  => $model,
            'cat'    => $categoryId,
            'pp'     => $purchasePrice,
            'sp'     => $salePrice,
            'min'    => $minStock,
            'active' => $isActive,
            'photo'  => $photo,
            'id'     => $id,
        ]);

        Activity::log('update', 'product', $id, "model={$model}");

        header('Location: /products');
        exit;
    }

    /** Приход товара — пополнение остатка на складе (плюсом к тому, что уже есть). */
    public function receive(int $id): void
    {
        Auth::requirePermission('products.receive');
        $db = Database::connection();

        $product = $this->findOwnedProduct($db, $id);
        if (!$product) {
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        View::render('products/receive', ['product' => $product, 'errors' => []]);
    }

    public function receiveStore(int $id): void
    {
        Auth::requirePermission('products.receive');
        Csrf::requireValid();
        FormOnce::redirectIfReplayed();

        $db = Database::connection();
        $product = $this->findOwnedProduct($db, $id);
        if (!$product) {
            http_response_code(404);
            View::render('errors/404', [], withLayout: false);
            return;
        }

        $qty = (int) ($_POST['qty'] ?? 0);
        $newPurchasePrice = Auth::can('products.view_cost') ? trim($_POST['purchase_price'] ?? '') : '';

        if ($qty <= 0) {
            View::render('products/receive', ['product' => $product, 'errors' => [t('err.receive_qty')]]);
            return;
        }

        if ($newPurchasePrice !== '') {
            // Если указали новую закупочную цену — обновляем её на будущее
            // (для уже проданных товаров прошлая себестоимость не меняется).
            $db->prepare('UPDATE products SET qty_in_stock = qty_in_stock + :qty, purchase_price = :pp WHERE id = :id')
               ->execute(['qty' => $qty, 'pp' => Money::parse($newPurchasePrice), 'id' => $id]);
        } else {
            $db->prepare('UPDATE products SET qty_in_stock = qty_in_stock + :qty WHERE id = :id')
               ->execute(['qty' => $qty, 'id' => $id]);
        }

        Activity::log('stock_receive', 'product', $id, "qty=+{$qty}");
        $_SESSION['flash_success'] = t('flash.received', ['qty' => $qty]);

        // Раз товар физически только что приехал — почти всегда на него сразу
        // нужны новые наклейки со штрихкодом, поэтому ведём прямо на печать,
        // сразу с нужным количеством копий (можно поменять на самой странице).
        FormOnce::remember('/products/' . $id . '/barcode?copies=' . $qty);
        header('Location: /products/' . $id . '/barcode?copies=' . $qty);
        exit;
    }

    private function findOwnedProduct(PDO $db, int $id): ?array
    {
        $stmt = $db->prepare('SELECT * FROM products WHERE id = :id AND branch_id = :b');
        $stmt->execute(['id' => $id, 'b' => Auth::branchId()]);
        $product = $stmt->fetch();
        return $product ?: null;
    }
}
