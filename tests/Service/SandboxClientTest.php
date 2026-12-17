<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\SandboxClient;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Проверяет клиент внутреннего сервиса песочницы. */
final class SandboxClientTest extends TestCase
{
    public function testAddsOpeningTagAndReturnsRunnerResult(): void
    {
        $httpClient = new MockHttpClient(static function (string $method, string $url, array $options): MockResponse {
            self::assertSame('POST', $method);
            self::assertSame('http://runner:8080/run', $url);
            self::assertContains('Authorization: Bearer secret', $options['headers']);
            self::assertSame(6.0, $options['timeout']);
            self::assertSame(6.0, $options['max_duration']);
            self::assertSame(0, $options['max_redirects']);
            $requestBody = json_decode((string) $options['body'], true, flags: JSON_THROW_ON_ERROR);
            self::assertStringContainsString('<?php', $requestBody['code']);

            return new MockResponse('{"output":"42","exit_code":0,"timed_out":false}');
        });
        $client = new SandboxClient($httpClient, 'http://runner:8080', 'secret');

        self::assertSame(['output' => '42', 'exit_code' => 0, 'timed_out' => false], $client->run('echo 42;'));
    }

    public function testReturnsExecutionTimeoutAsRunnerResult(): void
    {
        $response = new MockResponse('{"output":"42","exit_code":null,"timed_out":true}');
        $client = new SandboxClient(new MockHttpClient($response), 'http://runner:8080', 'secret');

        self::assertSame(['output' => '42', 'exit_code' => null, 'timed_out' => true], $client->run('echo 42;'));
    }

    #[DataProvider('failedRequests')]
    public function testHidesRunnerAndHttpClientErrors(MockResponse|\Closure $response): void
    {
        $client = new SandboxClient(new MockHttpClient($response), 'http://runner:8080', 'secret');

        try {
            $client->run('echo 42;');
            self::fail('Ожидалась ошибка сервиса песочницы.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Сервис песочницы временно недоступен.', $exception->getMessage());
        }
    }

    /** @return iterable<string, array{MockResponse|\Closure}> */
    public static function failedRequests(): iterable
    {
        yield 'нет соединения' => [static function (): never {
            throw new TransportException('Ошибка подключения к http://runner:8080');
        }];
        yield 'тайм-аут при чтении' => [new MockResponse(['{"output":', ''])];
        yield 'перенаправление' => [new MockResponse('', ['http_code' => 302])];
        yield 'ошибка авторизации' => [new MockResponse('{"error":"Bearer secret"}', ['http_code' => 401])];
        yield 'ошибочный статус при корректном JSON' => [
            new MockResponse('{"output":"42","exit_code":0,"timed_out":false}', ['http_code' => 500]),
        ];
        yield 'сервис недоступен' => [new MockResponse('<html>runner</html>', ['http_code' => 503])];
        yield 'повреждённый JSON' => [new MockResponse('{"output":')];
        yield 'скаляр' => [new MockResponse('42')];
        yield 'нет кода возврата' => [new MockResponse('{"output":"","timed_out":false}')];
        yield 'вывод не строка' => [new MockResponse('{"output":[],"exit_code":0,"timed_out":false}')];
        yield 'код возврата не число' => [new MockResponse('{"output":"","exit_code":"0","timed_out":false}')];
        yield 'некорректный флаг' => [new MockResponse('{"output":"","exit_code":0,"timed_out":"false"}')];
    }

    public function testRejectsEmptyAndOversizedCode(): void
    {
        $client = new SandboxClient(new MockHttpClient(), 'http://runner:8080', 'secret');

        try {
            $client->run('   ');
            self::fail('Пустой код должен быть отклонён.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame('Введите PHP-код для запуска.', $exception->getMessage());
        }

        $this->expectException(\InvalidArgumentException::class);
        $client->run(str_repeat('x', 20_001));
    }
}
