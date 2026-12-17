<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\TaskStore;
use App\Tests\Support\CreatesTestDatabase;
use PHPUnit\Framework\TestCase;

/** Проверяет хранилище практических задач. */
final class TaskStoreTest extends TestCase
{
    use CreatesTestDatabase;

    public function testReturnsTaskAndKeepsSolutionSeparate(): void
    {
        $database = $this->createTestDatabase();
        $database->executeStatement(
            'CREATE TABLE tasks (
                id INTEGER PRIMARY KEY, difficulty TEXT NOT NULL, title TEXT NOT NULL,
                description TEXT NOT NULL, starter_code TEXT NOT NULL, solution_code TEXT NOT NULL
            )',
        );
        $database->executeStatement(
            "INSERT INTO tasks (id, difficulty, title, description, starter_code, solution_code) VALUES
             (1, 'hard', 'Сложная задача', 'Описание', '<?php', '<?php echo 2;'),
             (5, 'easy', 'Тестовая задача', 'Описание', '<?php', '<?php echo 1;')",
        );

        $store = new TaskStore($database);
        $task = $store->random('easy');

        self::assertSame([
            'id' => 5,
            'difficulty' => 'easy',
            'title' => 'Тестовая задача',
            'description' => 'Описание',
            'starter_code' => '<?php',
        ], $task);
        self::assertSame('<?php echo 1;', $store->solution($task['id']));
        self::assertNull($store->solution(2));
        self::assertNull($store->random('unknown'));
    }
}
