# Контракт API — Каталог вакансій (Варіант 10)

Точка входу: `api.php`  
Ресурс: `resource=vacancies` (`id, title, company, salary_from, salary_to`)

## 1. Отримання списку вакансій

- **Метод:** `GET`
- **Ресурс:** `resource=vacancies`
- **Параметри:** `company` (необов'язковий) — фільтр за компанією
- **Код статусу:** `200 OK`
- **Приклад відповіді:**
```json
{
  "success": true,
  "data": [
    {
      "id": 3,
      "title": "Junior PHP Developer",
      "company": "Genesis",
      "salary_from": 900,
      "salary_to": 1300
    }
  ]
}
```

## 2. Отримання однієї вакансії за `id`

- **Метод:** `GET`
- **Ресурс:** `resource=vacancies`
- **Параметри:** `id` (обов'язковий, ціле додатне число)
- **Коди статусу:** `200 OK` або `404 Not Found`
- **Приклад відповіді (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "id": 3,
    "title": "Junior PHP Developer",
    "company": "Genesis",
    "salary_from": 900,
    "salary_to": 1300
  }
}
```
- **Приклад відповіді (`404 Not Found`):**
```json
{
  "success": false,
  "error": "Вакансію з вказаним id не знайдено"
}
```

## 3. Створення вакансії

- **Метод:** `POST`
- **Ресурс:** `resource=vacancies`
- **Параметри (`$_POST` або JSON-тіло):** `title`, `company`, `salary_from`, `salary_to` (усі обов'язкові)
- **Коди статусу:** `201 Created` або `400 Bad Request`
- **Приклад відповіді (`201 Created`):**
```json
{
  "success": true,
  "data": {
    "id": 12,
    "title": "Middle PHP Developer",
    "company": "Genesis",
    "salary_from": 2000,
    "salary_to": 3000
  }
}
```
- **Приклад відповіді (`400 Bad Request`):**
```json
{
  "success": false,
  "error": "Поле title є обов'язковим"
}
```

## 4. Середня зарплата за поточним фільтром

- **Метод:** `POST`
- **Ресурс:** `resource=vacancies`
- **Параметри:** `action=stats` (обов'язковий), `company` (необов'язковий фільтр)
- **Код статусу:** `200 OK`
- **Приклад відповіді (`200 OK`):**
```json
{
  "success": true,
  "data": {
    "avg_salary": 1209.17
  }
}
```

## 5. Некоректні запити

- Невідомий ресурс -> `404 Not Found`: `{"success": false, "error": "Ресурс не знайдено"}`
- Непідтримуваний метод -> `405 Method Not Allowed`: `{"success": false, "error": "Метод не підтримується для цього ресурсу"}`
- Некоректні параметри -> `400 Bad Request` з описом конкретного поля.
