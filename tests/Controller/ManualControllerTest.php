<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Service\ManualService;
use App\Service\MaterialStore;
use App\Tests\Support\CreatesTestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Проверяет загрузку, кеширование и обработку ошибок PHP Manual. */
final class ManualControllerTest extends WebTestCase
{
    use CreatesTestDatabase;

    public function testLoadsAndReusesDocumentation(): void
    {
        $http = new MockHttpClient(new MockResponse(<<<'HTML'
            <div class="refpurpose">Maps items</div>
            <pre class="methodsynopsis">array_map(   ... )</pre>
            <section class="refsect1 example"><a href="example.php">Example</a></section>
            HTML));
        $client = $this->createManualClient($http);
        $previous = libxml_use_internal_errors();
        $client->request('GET', '/api/manual/array_map');
        self::assertResponseIsSuccessful();
        self::assertSame($previous, libxml_use_internal_errors());
        $content = $client->getResponse()->getContent();
        self::assertIsString($content);
        $data = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('array_map( ... )', $data['definition']);
        self::assertSame('Maps items', $data['short_description']);
        self::assertSame('https://www.php.net/manual/ru/function.array-map.php', $data['source']);
        self::assertStringContainsString('https://www.php.net/manual/ru/example.php', $data['full']);

        $client->request('GET', '/api/manual/array_map');
        self::assertResponseIsSuccessful();
        self::assertSame($content, $client->getResponse()->getContent());
        $client->request('GET', '/api/manual/missing');
        self::assertResponseStatusCodeSame(404);
        self::assertSame(1, $http->getRequestsCount());
    }

    #[DataProvider('failedResponses')]
    public function testDoesNotExposeManualErrors(MockResponse $response): void
    {
        $client = $this->createManualClient(new MockHttpClient($response));
        $client->request('GET', '/api/manual/array_map');

        self::assertResponseStatusCodeSame(502);
        self::assertJsonStringEqualsJsonString(
            '{"error":"Не удалось загрузить документацию функции."}',
            (string) $client->getResponse()->getContent(),
        );
    }

    /** @return iterable<string, array{MockResponse}> */
    public static function failedResponses(): iterable
    {
        yield 'нет содержимого' => [new MockResponse('')];
        yield 'нет описания' => [new MockResponse('<p>Нет документации</p>')];
        yield 'ошибка HTTP' => [new MockResponse('Внутренняя ошибка', ['http_code' => 503])];
        yield 'обрыв соединения' => [new MockResponse('', ['error' => 'Сбой внутренней сети'])];
    }

    private function createManualClient(MockHttpClient $http): KernelBrowser
    {
        $client = static::createClient();
        $client->disableReboot();
        $database = $this->createTestDatabase();
        $this->createMaterialSchema($database);
        $materials = new MaterialStore($database);
        $materials->saveMaterial('function', 'Функции', 'arrays', 'Массивы', [
            'title' => 'array_map',
            'slug' => 'array_map',
            'definition' => '',
            'short_description' => '',
            'full_description' => '',
        ]);
        static::getContainer()->set(MaterialStore::class, $materials);
        static::getContainer()->set(ManualService::class, new ManualService($http));

        return $client;
    }
}
