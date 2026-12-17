<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

/** Хранилище практических задач и вариантов решений. */
final class TaskStore
{
    public function __construct(private readonly Connection $database)
    {
    }

    /**
     * Возвращает случайную задачу без решения.
     *
     * @return array{id: int, difficulty: string, title: string, description: string, starter_code: string}|null
     */
    public function random(string $difficulty): ?array
    {
        $task = $this->database->fetchAssociative(
            <<<'SQL'
                SELECT id, difficulty, title, description, starter_code
                FROM tasks
                WHERE difficulty = :difficulty
                ORDER BY RANDOM()
                LIMIT 1
                SQL,
            ['difficulty' => $difficulty],
        );

        if ($task === false) {
            return null;
        }

        return [
            'id' => (int) $task['id'],
            'difficulty' => (string) $task['difficulty'],
            'title' => (string) $task['title'],
            'description' => (string) $task['description'],
            'starter_code' => (string) $task['starter_code'],
        ];
    }

    /** Возвращает вариант решения по идентификатору задачи. */
    public function solution(int $id): ?string
    {
        $solution = $this->database->fetchOne(
            'SELECT solution_code FROM tasks WHERE id = :id',
            ['id' => $id],
        );

        return is_string($solution) ? $solution : null;
    }
}
