<?php
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

function sendSuccess($data, int $code = 200): never {
    http_response_code($code);
    echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function sendError(int $code, string $message): never {
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function validateString($value, string $field, bool $required = true): string {
    if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
        sendError(400, "Поле {$field} має бути коректним рядком");
    }
    $value = trim($value);
    if ($required && $value === '') {
        sendError(400, "Поле {$field} є обов'язковим");
    }
    if (mb_strlen($value) > 255) {
        sendError(400, "Поле {$field} не може бути довшим за 255 символів");
    }
    return $value;
}

function validateInt($value, string $field, int $min): int {
    $result = false;
    if (is_int($value) || is_string($value)) {
        $result = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $min, 'max_range' => 2147483647],
        ]);
    }
    if ($result === false) {
        sendError(400, "Поле {$field} має бути цілим числом від {$min} до 2147483647");
    }
    return $result;
}

function getRequestData(): array {
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($contentType, 'application/json') === false) {
        return $_POST;
    }
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        sendError(400, 'Некоректний JSON у тілі запиту');
    }
    return $data;
}

function listVacancies(PDO $pdo): never {
    $company = validateString($_GET['company'] ?? '', 'company', false);

    if ($company !== '') {
        $stmt = $pdo->prepare('SELECT * FROM vacancies WHERE company LIKE :company ORDER BY id');
        $stmt->execute([':company' => "%{$company}%"]);
    } else {
        $stmt = $pdo->query('SELECT * FROM vacancies ORDER BY id');
    }

    sendSuccess($stmt->fetchAll());
}

function getVacancy(PDO $pdo, string $rawId): never {
    $id = validateInt($rawId, 'id', 1);

    $stmt = $pdo->prepare('SELECT * FROM vacancies WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $vacancy = $stmt->fetch();

    if (!$vacancy) {
        sendError(404, 'Вакансію з вказаним id не знайдено');
    }

    sendSuccess($vacancy);
}

function createVacancy(PDO $pdo, array $data): never {
    foreach (['title', 'company', 'salary_from', 'salary_to'] as $field) {
        if (!isset($data[$field]) || $data[$field] === '') {
            sendError(400, "Поле {$field} є обов'язковим");
        }
    }

    $title = validateString($data['title'], 'title');
    $company = validateString($data['company'], 'company');
    $salaryFrom = validateInt($data['salary_from'], 'salary_from', 0);
    $salaryTo = validateInt($data['salary_to'], 'salary_to', 0);

    if ($salaryFrom > $salaryTo) {
        sendError(400, 'Поле salary_from не може бути більшим за salary_to');
    }

    $stmt = $pdo->prepare('INSERT INTO vacancies (title, company, salary_from, salary_to) VALUES (:title, :company, :salary_from, :salary_to)');
    $stmt->execute([
        ':title' => $title,
        ':company' => $company,
        ':salary_from' => $salaryFrom,
        ':salary_to' => $salaryTo,
    ]);

    sendSuccess([
        'id' => (int)$pdo->lastInsertId(),
        'title' => $title,
        'company' => $company,
        'salary_from' => $salaryFrom,
        'salary_to' => $salaryTo,
    ], 201);
}

function vacanciesStats(PDO $pdo, array $data): never {
    $company = validateString($_GET['company'] ?? $data['company'] ?? '', 'company', false);

    if ($company !== '') {
        $stmt = $pdo->prepare('SELECT AVG((salary_from + salary_to) / 2) AS avg_salary FROM vacancies WHERE company LIKE :company');
        $stmt->execute([':company' => "%{$company}%"]);
    } else {
        $stmt = $pdo->query('SELECT AVG((salary_from + salary_to) / 2) AS avg_salary FROM vacancies');
    }

    $avg = $stmt->fetchColumn();
    sendSuccess(['avg_salary' => $avg === null ? 0 : round((float)$avg, 2)]);
}

foreach ($_GET as $key => $value) {
    if (!is_string($value)) {
        sendError(400, "Параметр {$key} має бути рядком");
    }
}

$method = $_SERVER['REQUEST_METHOD'];
$resource = $_GET['resource'] ?? null;
$id = $_GET['id'] ?? null;
$action = $_GET['action'] ?? null;

if ($resource !== 'vacancies') {
    sendError(404, 'Ресурс не знайдено');
}

require_once __DIR__ . '/db.php';

try {
    if ($method === 'GET' && $action !== null) {
        sendError(405, 'Дія action підтримується лише методом POST');
    } elseif ($method === 'GET' && $id === null) {
        listVacancies($pdo);
    } elseif ($method === 'GET') {
        getVacancy($pdo, $id);
    } elseif ($method === 'POST') {
        $data = getRequestData();
        $action = $action ?? $data['action'] ?? null;

        if ($action === null) {
            createVacancy($pdo, $data);
        } elseif ($action === 'stats') {
            vacanciesStats($pdo, $data);
        } else {
            sendError(400, 'Невідома дія action');
        }
    } else {
        sendError(405, 'Метод не підтримується для цього ресурсу');
    }
} catch (PDOException $e) {
    sendError(500, 'Помилка бази даних');
}
