<?php
declare(strict_types=1);

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

function send(int $code, $data): void
{
    http_response_code($code);
    echo json_encode($data);
    exit;
}

function getId()
{
    if (!isset($_GET['id'])) {
        return false;
    }
    return filter_var($_GET['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
}

function findProduct(PDO $pdo, int $id)
{
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch();
}

function readBody(): array
{
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        send(422, ['error' => 'validation', 'fields' => ['body' => 'invalid JSON']]);
    }
    return $data;
}

function validate(array $data): array
{
    $errors = [];

    $name = $data['name'] ?? null;
    if (!is_string($name) || trim($name) === '') {
        $errors['name'] = 'name is required';
    } elseif (mb_strlen(trim($name)) > 100) {
        $errors['name'] = 'name must be 1-100 characters';
    }

    $price = $data['price'] ?? null;
    if (!is_int($price) && !is_float($price)) {
        $errors['price'] = 'price is required and must be a number';
    } elseif ($price < 0) {
        $errors['price'] = 'price must be 0 or more';
    }

    $stock = $data['stock'] ?? 0;
    if (!is_int($stock)) {
        $errors['stock'] = 'stock must be a whole number';
    } elseif ($stock < 0) {
        $errors['stock'] = 'stock must be 0 or more';
    }

    if (count($errors) > 0) {
        send(422, ['error' => 'validation', 'fields' => $errors]);
    }

    return ['name' => trim($name), 'price' => $price, 'stock' => $stock];
}

if ($method === 'GET') {
    if (isset($_GET['id'])) {
        $id = getId();
        $product = $id ? findProduct($pdo, $id) : false;
        if (!$product) {
            send(404, ['error' => 'not found']);
        }
        send(200, $product);
    }

    $stmt = $pdo->prepare('SELECT * FROM products ORDER BY id');
    $stmt->execute();
    send(200, $stmt->fetchAll());
}

if ($method === 'POST') {
    $p = validate(readBody());

    $stmt = $pdo->prepare('INSERT INTO products (name, price, stock) VALUES (?, ?, ?)');
    $stmt->execute([$p['name'], $p['price'], $p['stock']]);

    $newId = (int) $pdo->lastInsertId();
    send(201, findProduct($pdo, $newId));
}

if ($method === 'PUT') {
    $id = getId();
    if (!$id || !findProduct($pdo, $id)) {
        send(404, ['error' => 'not found']);
    }

    $p = validate(readBody());

    $stmt = $pdo->prepare('UPDATE products SET name = ?, price = ?, stock = ? WHERE id = ?');
    $stmt->execute([$p['name'], $p['price'], $p['stock'], $id]);

    send(200, findProduct($pdo, $id));
}

if ($method === 'DELETE') {
    $id = getId();
    if (!$id || !findProduct($pdo, $id)) {
        send(404, ['error' => 'not found']);
    }

    $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
    $stmt->execute([$id]);

    send(200, ['deleted' => true]);
}

send(405, ['error' => 'method not allowed']);
