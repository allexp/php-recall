<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

/** Хранит учётные записи пользователей и их учебный прогресс. */
final class UserStore
{
    private const PROGRESS = [
        'function' => ['known_functions', 'function_name'],
        'concept' => ['known_concepts', 'concept_slug'],
        'framework' => ['known_frameworks', 'framework_slug'],
    ];

    public function __construct(private readonly Connection $database)
    {
    }

    /** Создаёт пользователя и возвращает его идентификатор. */
    public function create(string $email, string $password): int
    {
        return (int) $this->database->fetchOne(
            'INSERT INTO users (email, password_hash, created_at)
             VALUES (:email, :password_hash, :created_at)
             RETURNING id',
            [
                'email' => $this->normaliseEmail($email),
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'created_at' => (new \DateTimeImmutable())->format(DATE_ATOM),
            ],
        );
    }

    /**
     * Возвращает пользователя по email или null.
     *
     * @return array{id: int, email: string, password_hash: string}|null
     */
    public function findByEmail(string $email): ?array
    {
        $user = $this->database->fetchAssociative(
            'SELECT id, email, password_hash FROM users WHERE email = :email',
            ['email' => $this->normaliseEmail($email)],
        );
        if ($user === false) {
            return null;
        }

        return [
            'id' => (int) $user['id'],
            'email' => (string) $user['email'],
            'password_hash' => (string) $user['password_hash'],
        ];
    }

    /**
     * Возвращает список функций, которые пользователь отметил как известные.
     *
     * @return list<string>
     */
    public function knownFunctions(int $userId): array
    {
        return $this->knownItems($userId, 'function');
    }

    /** Добавляет или удаляет функцию из списка известных пользователю. */
    public function setFunctionKnown(int $userId, string $function, bool $known): void
    {
        $this->setItemKnown($userId, 'function', $function, $known);
    }

    /**
     * Возвращает список концепций, которые пользователь отметил как известные.
     *
     * @return list<string>
     */
    public function knownConcepts(int $userId): array
    {
        return $this->knownItems($userId, 'concept');
    }

    /** Добавляет или удаляет концепцию из списка известных пользователю. */
    public function setConceptKnown(int $userId, string $slug, bool $known): void
    {
        $this->setItemKnown($userId, 'concept', $slug, $known);
    }

    /**
     * Возвращает список карточек фреймворков, которые пользователь отметил как известные.
     *
     * @return list<string>
     */
    public function knownFrameworks(int $userId): array
    {
        return $this->knownItems($userId, 'framework');
    }

    /** Добавляет или удаляет карточку фреймворка из списка известных пользователю. */
    public function setFrameworkKnown(int $userId, string $slug, bool $known): void
    {
        $this->setItemKnown($userId, 'framework', $slug, $known);
    }

    /** @return list<string> */
    private function knownItems(int $userId, string $type): array
    {
        [$table, $column] = self::PROGRESS[$type];

        return $this->database->fetchFirstColumn(
            "SELECT $column FROM $table WHERE user_id = :user_id ORDER BY $column",
            ['user_id' => $userId],
        );
    }

    private function setItemKnown(int $userId, string $type, string $value, bool $known): void
    {
        [$table, $column] = self::PROGRESS[$type];

        if (!$known) {
            $this->database->delete($table, ['user_id' => $userId, $column => $value]);

            return;
        }

        $this->database->executeStatement(
            "INSERT INTO $table (user_id, $column, created_at)
             VALUES (:user_id, :value, :created_at)
             ON CONFLICT (user_id, $column) DO NOTHING",
            [
                'user_id' => $userId,
                'value' => $value,
                'created_at' => (new \DateTimeImmutable())->format(DATE_ATOM),
            ],
        );
    }

    private function normaliseEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
