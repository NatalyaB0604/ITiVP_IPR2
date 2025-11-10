<?php
header("Content-Type: application/json; charset=UTF-8");

require_once "config/Database.php";
require_once "config/Auth.php";
require_once "models/ProductModel.php";

$database = new Database();
$db = $database->getConnection();

$auth = new Auth($db);
$product = new ProductModel($db);

$headers = getallheaders();
$apiKey = $headers['X-API-Key'] ?? '';

if (!$auth->checkApiKey($apiKey)) {
    http_response_code(401);
    echo json_encode(["error" => "Не авторизован: неверный или отсутствует API-ключ"]);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$request = explode('/', trim($_SERVER['REQUEST_URI'], '/'));
$endpoint = $request[1] ?? null;
$id = $request[2] ?? null;

if ($endpoint !== 'products') {
    http_response_code(404);
    echo json_encode(["error" => "Endpoint не найдена"]);
    exit;
}

function validateProductData($data, $isCreate = true) {
    $errors = [];

    if ($isCreate && empty($data['name'])) {
        $errors[] = "Поле 'name' обязательно и не может быть пустым";
    }
    if ($isCreate && !isset($data['price'])) {
        $errors[] = "Поле 'price' обязательно";
    }
    if ($isCreate && !isset($data['category_id'])) {
        $errors[] = "Поле 'category_id' обязательно";
    }

    if (isset($data['price']) && (!is_numeric($data['price']) || $data['price'] < 0)) {
        $errors[] = "Цена должна быть положительным числом";
    }

    if (isset($data['category_id']) && (!is_numeric($data['category_id']) || $data['category_id'] <= 0)) {
        $errors[] = "ID категории должен быть положительным целым числом";
    }

    return $errors;
}

switch ($method) {
    case 'GET':
        if ($id) {
            $item = $product->getById($id);
            if ($item) {
                echo json_encode($item);
            } else {
                http_response_code(404);
                echo json_encode(["error" => "Товар не найден"]);
            }
        } else {
            $items = $product->getAll();
            echo json_encode($items);
        }
        break;

    case 'POST':
        $data = json_decode(file_get_contents("php://input"), true);
        if (!$data || !is_array($data)) {
            http_response_code(400);
            echo json_encode(["error" => "Некорректный JSON в теле запроса"]);
            exit;
        }

        $errors = validateProductData($data, true);
        if ($errors) {
            http_response_code(400);
            echo json_encode(["error" => "Ошибка валидации данных", "details" => $errors]);
            exit;
        }

        $product->name = $data['name'];
        $product->description = $data['description'] ?? null;
        $product->price = (float)$data['price'];
        $product->category_id = (int)$data['category_id'];

        if ($product->create()) {
            http_response_code(201);
            $newId = $db->lastInsertId();
            echo json_encode(["message" => "Товар успешно создан", "id" => $newId]);
        } else {
            http_response_code(500);
            echo json_encode(["error" => "Не удалось создать товар"]);
        }
        break;

    case 'PUT':
        if (!$id) {
            http_response_code(400);
            echo json_encode(["error" => "Требуется ID товара для обновления"]);
            exit;
        }

        $data = json_decode(file_get_contents("php://input"), true);
        if (!$data || !is_array($data)) {
            http_response_code(400);
            echo json_encode(["error" => "Некорректный JSON в теле запроса"]);
            exit;
        }

        $existing = $product->getById($id);
        if (!$existing) {
            http_response_code(404);
            echo json_encode(["error" => "Товар не найден"]);
            exit;
        }

        $errors = validateProductData($data, false);
        if ($errors) {
            http_response_code(400);
            echo json_encode(["error" => "Ошибка валидации данных", "details" => $errors]);
            exit;
        }

        $product->name = $data['name'] ?? $existing['name'];
        $product->description = $data['description'] ?? $existing['description'];
        $product->price = isset($data['price']) ? (float)$data['price'] : $existing['price'];
        $product->category_id = isset($data['category_id']) ? (int)$data['category_id'] : $existing['category_id'];

        if ($product->update($id)) {
            echo json_encode(["message" => "Товар успешно обновлен"]);
        } else {
            http_response_code(500);
            echo json_encode(["error" => "Не удалось обновить товар"]);
        }
        break;

    case 'DELETE':
        if (!$id) {
            http_response_code(400);
            echo json_encode(["error" => "Требуется ID товара для удаления"]);
            exit;
        }

        $existing = $product->getById($id);
        if (!$existing) {
            http_response_code(404);
            echo json_encode(["error" => "Товар не найден"]);
            exit;
        }

        if ($product->delete($id)) {
            echo json_encode(["message" => "Товар успешно удален"]);
        } else {
            http_response_code(500);
            echo json_encode(["error" => "Не удалось удалить товар"]);
        }
        break;

    default:
        http_response_code(405);
        echo json_encode(["error" => "Метод не поддерживается"]);
        break;
}
?>
