<?php
class CountingPDOStatement extends PDOStatement {
    protected function __construct() {}

    public function execute(?array $params = null): bool {
        CountingPDO::$queryCount++;
        return parent::execute($params);
    }
}

class CountingPDO extends PDO {
    public static int $queryCount = 0;

    public function __construct(string $dsn, ?string $username = null, ?string $password = null, ?array $options = null) {
        parent::__construct($dsn, $username, $password, $options);
        $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [CountingPDOStatement::class]);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        self::$queryCount++;
        if ($fetchMode === null) {
            return parent::query($query);
        }
        return parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}

$dsn = 'mysql:host=localhost;dbname=practicum7;charset=utf8mb4';

try {
    $pdo = new CountingPDO($dsn, 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Помилка підключення до бази даних'], JSON_UNESCAPED_UNICODE);
    exit;
}

function avgSalaryCacheFile(): string {
    return sys_get_temp_dir() . '/practicum7_avg_salary.json';
}

function avgSalary(PDO $pdo, int $ttlSeconds = 60): float {
    $file = avgSalaryCacheFile();
    if (is_file($file) && (time() - filemtime($file)) < $ttlSeconds) {
        $cached = json_decode((string)file_get_contents($file), true);
        if (is_array($cached) && isset($cached['avg_salary'])) {
            return (float)$cached['avg_salary'];
        }
    }

    $avg = $pdo->query('SELECT AVG((salary_from + salary_to) / 2) FROM vacancies')->fetchColumn();
    $value = $avg === null ? 0.0 : round((float)$avg, 2);
    file_put_contents($file, json_encode(['avg_salary' => $value]), LOCK_EX);
    return $value;
}

function invalidateAvgSalaryCache(): void {
    $file = avgSalaryCacheFile();
    if (is_file($file)) {
        @unlink($file);
    }
}
