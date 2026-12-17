<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Kernel;
use App\Service\UserStore;
use App\Tests\Support\CreatesTestDatabase;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** Проверяет регистрацию пользователей тренажёра. */
final class AuthControllerTest extends WebTestCase
{
    use CreatesTestDatabase;

    protected static function getKernelClass(): string
    {
        return Kernel::class;
    }

    public function testRejectsDuplicateEmail(): void
    {
        $client = static::createClient();
        $client->disableReboot();
        $database = $this->createTestDatabase();
        $this->createUserSchema($database);
        $users = new UserStore($database);
        $users->create('student@example.com', 'secret-password');
        static::getContainer()->set(UserStore::class, $users);

        $client->request('GET', '/register');
        $client->submitForm('Зарегистрироваться', [
            'email' => 'Student@example.com',
            'password' => 'another-password',
            'password_confirmation' => 'another-password',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.form-errors', 'Пользователь с таким email уже зарегистрирован.');
    }
}
