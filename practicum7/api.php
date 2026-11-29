<?php
ini_set('display_errors', '0');
$startTime = microtime(true);
header('Content-Type: application/json; charset=utf-8');

function sendProfileHeaders(): void {
    global $startTime;
    $elapsed = (microtime(true) - $startTime) * 1000;
    $peakMemory = memory_get_peak_usage(true) / 1024 / 1024;
    $queries = class_exists('CountingPDO', false) ? CountingPDO::$queryCount : 0;

    header(sprintf('X-Execution-Time-Ms: %.2f', $elapsed));
    header(sprintf('X-Peak-Memory-Mb: %.2f', $peakMemory));
    header('X-Query-Count: ' . $queries);
    error_log(sprintf('Час: %.2f мс, пам\'ять: %.2f МБ, SQL-запитів: %d', $elapsed, $peakMemory, $queries));
}

function sendSuccess($data, int $code = 200): never {
    sendProfileHeaders();
    http_response_code($code);
    echo json_encode(['success' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
    exit;
}

function sendError(int $code, string $message): never {
    sendProfileHeaders();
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
    $raw = trim((string)file_get_contents('php://input'));
    if ($raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || ($data !== [] && array_is_list($data))) {
        sendError(400, 'Некоректний JSON у тілі запиту');
    }
    return $data;
}

function listVacancies(PDO $pdo): never {
    $company = validateString($_GET['company'] ?? '', 'company', false);

    if ($company !== '') {
        $stmt = $pdo->prepare('SELECT * FROM vacancies WHERE company = :company ORDER BY id');
        $stmt->execute([':company' => $company]);
        $vacancies = $stmt->fetchAll();

        $avgStmt = $pdo->prepare('SELECT company, AVG((salary_from + salary_to) / 2) FROM vacancies WHERE company = :company GROUP BY company');
        $avgStmt->execute([':company' => $company]);
        $companyAvgs = $avgStmt->fetchAll(PDO::FETCH_KEY_PAIR);
    } else {
        $stmt = $pdo->query('SELECT * FROM vacancies ORDER BY id');
        $vacancies = $stmt->fetchAll();

        $companyAvgs = $pdo->query('SELECT company, AVG((salary_from + salary_to) / 2) FROM vacancies GROUP BY company')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    foreach ($vacancies as &$vacancy) {
        $vacancy['company_avg_salary'] = round((float)($companyAvgs[$vacancy['company']] ?? 0), 2);
    }
    unset($vacancy);

    sendSuccess($vacancies);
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

    invalidateAvgSalaryCache();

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
        $stmt = $pdo->prepare('SELECT AVG((salary_from + salary_to) / 2) FROM vacancies WHERE company = :company');
        $stmt->execute([':company' => $company]);
        $avg = $stmt->fetchColumn();
        $result = $avg === null ? 0.0 : round((float)$avg, 2);
    } else {
        $result = avgSalary($pdo);
    }

    sendSuccess(['avg_salary' => $result]);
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
