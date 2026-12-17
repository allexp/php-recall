<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\UserStore;
use App\Tests\Support\CreatesTestDatabase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

/** Проверяет хранение пользовательского прогресса. */
final class UserStoreTest extends TestCase
{
    use CreatesTestDatabase;

    private Connection $database;

    #[\Override]
    protected function setUp(): void
    {
        $this->database = $this->createTestDatabase();
        $this->createUserSchema($this->database);
    }

    public function testCreatesAndFindsUserByNormalisedEmail(): void
    {
        $store = new UserStore($this->database);
        self::assertNull($store->findByEmail('student@example.com'));

        $id = $store->create('  Student@Example.com ', 'secret-password');
        $user = $store->findByEmail(' STUDENT@example.com ');

        self::assertNotNull($user);
        self::assertSame($id, $user['id']);
        self::assertSame('student@example.com', $user['email']);
        self::assertTrue(password_verify('secret-password', $user['password_hash']));
    }

    public function testProgressIsSortedIdempotentAndScopedToUserAndType(): void
    {
        $store = new UserStore($this->database);
        $first = $store->create('first@example.com', 'secret-password');
        $second = $store->create('second@example.com', 'secret-password');

        $store->setFunctionKnown($first, 'trim', true);
        $store->setFunctionKnown($first, 'count', true);
        $store->setFunctionKnown($first, 'trim', true);
        $store->setFunctionKnown($second, 'trim', true);
        $store->setConceptKnown($first, 'service-container', true);
        $store->setFrameworkKnown($first, 'service-container', true);

        self::assertSame(['count', 'trim'], $store->knownFunctions($first));
        self::assertSame(['service-container'], $store->knownConcepts($first));
        self::assertSame([], $store->knownConcepts($second));

        $store->setFunctionKnown($first, 'trim', false);
        $store->setFunctionKnown($first, 'trim', false);
        $store->setConceptKnown($first, 'service-container', false);

        self::assertSame(['count'], $store->knownFunctions($first));
        self::assertSame(['trim'], $store->knownFunctions($second));
        self::assertSame([], $store->knownConcepts($first));
        self::assertSame(['service-container'], $store->knownFrameworks($first));
    }

    public function testStoresFrameworkProgressSeparately(): void
    {
        $store = new UserStore($this->database);
        $userId = $store->create('student@example.com', 'secret-password');

        $store->setFrameworkKnown($userId, 'service-container', true);
        self::assertSame(['service-container'], $store->knownFrameworks($userId));
        self::assertSame([], $store->knownConcepts($userId));
        self::assertSame([], $store->knownFunctions($userId));

        $store->setFrameworkKnown($userId, 'service-container', false);
        self::assertSame([], $store->knownFrameworks($userId));
    }
}
