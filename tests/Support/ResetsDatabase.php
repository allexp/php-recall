<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Kernel;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

/** Пересоздаёт схему только в изолированной базе test-окружения. */
trait ResetsDatabase
{
    private function entityManager(): EntityManagerInterface
    {
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }

    protected function resetDatabase(): EntityManagerInterface
    {
        if (!static::$kernel instanceof Kernel || static::$kernel->getEnvironment() !== 'test') {
            throw new \LogicException('Сброс базы разрешён только в test-окружении.');
        }

        $entityManager = $this->entityManager();
        $connection = $entityManager->getConnection();
        if (!$connection->getDatabasePlatform() instanceof SQLitePlatform) {
            throw new \LogicException('Сброс схемы разрешён только в тестовой SQLite.');
        }
        $databasePath = (string) $connection->fetchOne("SELECT file FROM pragma_database_list WHERE name = 'main'");
        $cacheDirectory = rtrim(str_replace('\\', '/', static::$kernel->getCacheDir()), '/') . '/';
        if (!str_starts_with(str_replace('\\', '/', $databasePath), $cacheDirectory)) {
            throw new \LogicException('Тестовая база должна находиться в каталоге кэша test-окружения.');
        }

        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();

        $schemaTool->dropDatabase();
        $schemaTool->createSchema($metadata);

        return $entityManager;
    }
}
