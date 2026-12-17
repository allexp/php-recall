<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ConceptCatalog;
use App\Service\FunctionCatalog;
use App\Service\MaterialStore;
use App\Tests\Support\CreatesTestDatabase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\TestCase;

/** Проверяет единое хранилище учебных материалов. */
final class MaterialStoreTest extends TestCase
{
    use CreatesTestDatabase;

    private Connection $database;

    #[\Override]
    protected function setUp(): void
    {
        $this->database = $this->createTestDatabase();
        $this->createMaterialSchema($this->database);
    }

    public function testReadsFunctionCatalogWithoutDuplicates(): void
    {
        $store = new MaterialStore($this->database);
        $catalog = [
            'arrays' => ['title' => 'Массивы', 'functions' => ['array_map', 'array_filter']],
        ];

        foreach ($catalog['arrays']['functions'] as $position => $function) {
            $material = [
                'title' => $function,
                'slug' => $function,
                'definition' => '',
                'short_description' => '',
                'full_description' => '',
                'position' => $position,
            ];
            $id = $store->saveMaterial('function', 'PHP-функции', 'arrays', 'Массивы', $material);
            self::assertSame($id, $store->saveMaterial('function', 'PHP-функции', 'arrays', 'Массивы', $material));
        }

        self::assertSame($catalog, $store->functionCatalog());
        self::assertSame($catalog, (new FunctionCatalog($store))->all());
        self::assertSame(['array_filter', 'array_map'], $store->functionNames());
        self::assertTrue($store->containsFunction('array_map'));
        self::assertFalse($store->containsFunction('strlen'));
    }

    public function testStoresFunctionDocumentationInSeparateFields(): void
    {
        $store = new MaterialStore($this->database);
        $store->saveMaterial('function', 'PHP-функции', 'arrays', 'Массивы', [
            'title' => 'array_map',
            'slug' => 'array_map',
            'definition' => '',
            'short_description' => '',
            'full_description' => '',
        ]);

        self::assertNull($store->functionDocumentation('array_map'));
        $store->saveFunctionDocumentation(
            'array_map',
            'array_map(?callable $callback, array $array, array ...$arrays): array',
            'Применяет callback к элементам массивов.',
            '<section><p>Полное описание.</p></section>',
            'https://www.php.net/manual/ru/function.array-map.php',
        );

        $documentation = $store->functionDocumentation('array_map');
        self::assertNotNull($documentation);
        self::assertSame('Применяет callback к элементам массивов.', $documentation['short_description']);
        self::assertStringContainsString('array_map', $documentation['definition']);
        self::assertSame('<section><p>Полное описание.</p></section>', $documentation['full_description']);
    }

    public function testRejectsDocumentationForUnknownFunction(): void
    {
        $store = new MaterialStore($this->database);
        self::assertNull($store->functionDocumentation('missing'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Нельзя сохранить документацию функции вне каталога.');
        $store->saveFunctionDocumentation('missing', '', 'Кратко', 'Подробно', 'https://example.com');
    }

    public function testStoresConceptWithOrderedCodeExamples(): void
    {
        $store = new MaterialStore($this->database);
        $materialId = $store->saveMaterial('concept', 'Концепции разработки', 'principles', 'Принципы', [
            'title' => 'SOLID',
            'slug' => 'solid',
            'definition' => 'Пять принципов объектно-ориентированного проектирования.',
            'short_description' => 'Помогает создавать поддерживаемый код.',
            'full_description' => '# SOLID',
            'content_format' => 'markdown',
        ]);
        $store->replaceCodeExamples($materialId, [
            ['title' => 'До', 'language' => 'php', 'code' => '<?php echo "до";'],
            ['title' => 'После', 'language' => 'php', 'code' => '<?php echo "после";'],
        ]);

        $material = $store->material('concept', 'solid');
        self::assertNotNull($material);
        self::assertSame($materialId, $material['id']);
        self::assertNull($material['source_url']);
        self::assertSame('SOLID', $material['title']);
        self::assertSame('markdown', $material['content_format']);
        self::assertSame(['До', 'После'], array_column($material['code_examples'], 'title'));
        self::assertSame([0, 1], array_column($material['code_examples'], 'position'));

        $store->replaceCodeExamples($materialId, []);
        $updated = $store->material('concept', 'solid');
        self::assertNotNull($updated);
        self::assertSame([], $updated['code_examples']);
    }

    public function testStoresIndependentlyExpandableConceptSections(): void
    {
        $store = new MaterialStore($this->database);
        $materialId = $store->saveMaterial('concept', 'Концепции разработки', 'principles', 'Принципы', [
            'title' => 'SOLID',
            'slug' => 'solid',
            'definition' => 'Пять принципов.',
            'short_description' => 'Краткое описание.',
            'full_description' => '<p>Полное объяснение.</p>',
        ]);
        $store->replaceSections($materialId, [
            [
                'title' => 'S — Single Responsibility',
                'slug' => 'srp',
                'description' => '<p>Одна причина для изменения.</p>',
                'examples' => [['title' => 'Пример', 'language' => 'php', 'code' => 'final class Service {}']],
            ],
            ['title' => 'O — Open/Closed', 'slug' => 'ocp', 'description' => '<p>Открыт для расширения.</p>'],
        ]);

        $material = $store->material('concept', 'solid');

        self::assertNotNull($material);
        self::assertSame(['srp', 'ocp'], array_column($material['sections'], 'slug'));
        self::assertArrayNotHasKey('id', $material['sections'][0]);
        self::assertSame('Пример', $material['sections'][0]['code_examples'][0]['title']);
        self::assertSame($material['code_examples'], $material['sections'][0]['code_examples']);
        self::assertSame([], $material['sections'][1]['code_examples']);
    }

    public function testRollsBackSectionReplacementIncludingExamplesOnConflict(): void
    {
        $store = new MaterialStore($this->database);
        $id = $store->saveMaterial('concept', 'Концепции', 'principles', 'Принципы', [
            'title' => 'SOLID',
            'slug' => 'solid',
            'definition' => '',
            'short_description' => '',
            'full_description' => '',
        ]);
        $store->replaceSections($id, [[
            'title' => 'Исходная секция',
            'slug' => 'original',
            'description' => '',
            'examples' => [['language' => 'php', 'code' => 'echo 1;']],
        ]]);
        $before = $store->material('concept', 'solid');
        $section = ['title' => 'Новая секция', 'slug' => 'new', 'description' => ''];

        try {
            $store->replaceSections($id, [$section, $section]);
            self::fail('Повторяющийся slug должен нарушить ограничение уникальности.');
        } catch (UniqueConstraintViolationException) {
            self::assertFalse($this->database->isTransactionActive());
            self::assertSame($before, $store->material('concept', 'solid'));
        }
    }

    public function testKeepsFrameworkCatalogSeparateFromConcepts(): void
    {
        $store = new MaterialStore($this->database);
        $store->saveMaterial('concept', 'Концепции разработки', 'architecture', 'Архитектура', [
            'title' => 'MVC',
            'slug' => 'mvc',
            'definition' => 'Архитектурный шаблон.',
            'short_description' => 'Разделяет ответственности.',
            'full_description' => '<p>Описание MVC.</p>',
        ]);
        $store->saveMaterial('framework', 'Фреймворки', 'laravel', 'Laravel', [
            'title' => 'Что такое Service Container?',
            'slug' => 'service-container',
            'definition' => 'Контейнер зависимостей.',
            'short_description' => 'Создаёт объекты приложения.',
            'full_description' => '<p>Описание контейнера.</p>',
        ]);

        self::assertSame(['architecture'], array_keys($store->conceptCatalog()));
        $concepts = new ConceptCatalog($store);
        self::assertSame($store->conceptCatalog(), $concepts->all());
        self::assertNull($concepts->get('service-container'));
        self::assertSame(['laravel'], array_keys($store->frameworkCatalog()));
        self::assertSame('service-container', $store->frameworkCatalog()['laravel']['materials'][0]['slug']);
    }

    public function testReturnsAddedMaterialTypesAndTheirCatalogs(): void
    {
        $store = new MaterialStore($this->database);
        $id = $store->saveMaterial('article', 'Статьи', 'architecture', 'Архитектура', [
            'title' => 'Гексагональная архитектура',
            'slug' => 'hexagonal-architecture',
            'definition' => 'Архитектурный подход.',
            'short_description' => 'Изолирует бизнес-логику.',
            'full_description' => '<p>Полное описание.</p>',
        ]);

        self::assertSame([['code' => 'article', 'title' => 'Статьи']], $store->materialTypes());
        self::assertSame(
            'hexagonal-architecture',
            $store->materialCatalog('article')['architecture']['materials'][0]['slug'],
        );

        $store->deleteMaterial('concept', 'hexagonal-architecture');
        $article = $store->material('article', 'hexagonal-architecture');
        self::assertNotNull($article);
        self::assertSame($id, $article['id']);
        $store->deleteMaterial('article', 'hexagonal-architecture');
        self::assertNull($store->material('article', 'hexagonal-architecture'));
        self::assertSame([], $store->materialCatalog('article'));
    }
}
