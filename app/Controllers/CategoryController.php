<?php

namespace App\Controllers;

use App\Core\Activity;
use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\View;

class CategoryController
{
    public function index(): void
    {
        Auth::requirePermission('categories.manage');
        $db = Database::connection();

        $stmt = $db->prepare(
            'SELECT c.id, c.name, COUNT(p.id) AS product_count
             FROM categories c
             LEFT JOIN products p ON p.category_id = c.id AND p.branch_id = :b
             GROUP BY c.id, c.name
             ORDER BY c.name'
        );
        $stmt->execute(['b' => Auth::branchId()]);

        View::render('categories/index', ['categories' => $stmt->fetchAll(), 'errors' => []]);
    }

    public function store(): void
    {
        Auth::requirePermission('categories.manage');
        Csrf::requireValid();

        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            $_SESSION['flash_error'] = t('err.category_name_required');
            header('Location: /products/categories');
            exit;
        }

        $db = Database::connection();
        $exists = $db->prepare('SELECT id FROM categories WHERE name = :name');
        $exists->execute(['name' => $name]);
        if ($exists->fetch()) {
            $_SESSION['flash_error'] = t('err.category_exists');
            header('Location: /products/categories');
            exit;
        }

        $db->prepare('INSERT INTO categories (name) VALUES (:name)')->execute(['name' => $name]);
        Activity::log('create', 'category', (int) $db->lastInsertId(), "name={$name}");

        header('Location: /products/categories');
        exit;
    }

    public function update(int $id): void
    {
        Auth::requirePermission('categories.manage');
        Csrf::requireValid();

        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            $_SESSION['flash_error'] = t('err.category_name_empty');
            header('Location: /products/categories');
            exit;
        }

        $db = Database::connection();
        $db->prepare('UPDATE categories SET name = :name WHERE id = :id')->execute(['name' => $name, 'id' => $id]);
        Activity::log('update', 'category', $id, "name={$name}");

        header('Location: /products/categories');
        exit;
    }

    /** Удалить можно только пустую категорию — иначе у товаров "оторвётся" категория молча. */
    public function delete(int $id): void
    {
        Auth::requirePermission('categories.manage');
        Csrf::requireValid();

        $db = Database::connection();
        $count = $db->prepare('SELECT COUNT(*) AS c FROM products WHERE category_id = :id');
        $count->execute(['id' => $id]);

        if ((int) $count->fetch()['c'] > 0) {
            $_SESSION['flash_error'] = t('err.category_has_products');
            header('Location: /products/categories');
            exit;
        }

        $db->prepare('DELETE FROM categories WHERE id = :id')->execute(['id' => $id]);
        Activity::log('delete', 'category', $id);

        header('Location: /products/categories');
        exit;
    }
}
