<?php

declare(strict_types=1);

namespace App\Service;

use Doctrine\DBAL\Connection;

/** Хранит категории, учебные материалы и примеры кода в основной базе данных. */
final class MaterialStore
{
    public function __construct(private readonly Connection $database)
    {
    }

    /**
     * Возвращает каталог функций в формате публичного API.
     *
     * @return array<string, array{title: string, functions: list<string>}>
     */
    public function functionCatalog(): array
    {
        $rows = $this->database->fetchAllAssociative(
            "SELECT categories.code, categories.title, materials.slug
             FROM materials
             JOIN material_types ON material_types.id = materials.type_id
             JOIN categories ON categories.id = materials.category_id
             WHERE material_types.code = 'function'
             ORDER BY categories.position, categories.id, materials.position, materials.id",
        );

        $catalog = [];
        foreach ($rows as $row) {
            $code = (string) $row['code'];
            $catalog[$code] ??= ['title' => (string) $row['title'], 'functions' => []];
            $catalog[$code]['functions'][] = (string) $row['slug'];
        }

        return $catalog;
    }

    /**
     * Возвращает каталог концепций, сгруппированный по категориям.
     *
     * @return array<string, array{
     *     title: string,
     *     materials: list<array{title: string, slug: string, short_description: string}>
     * }>
     */
    public function conceptCatalog(): array
    {
        return $this->materialCatalog('concept');
    }

    /**
     * Возвращает каталог фреймворков, сгруппированный по категориям.
     *
     * @return array<string, array{
     *     title: string,
     *     materials: list<array{title: string, slug: string, short_description: string}>
     * }>
     */
    public function frameworkCatalog(): array
    {
        return $this->materialCatalog('framework');
    }

    /**
     * Возвращает типы материалов для построения публичного меню.
     *
     * @return list<array{code: string, title: string}>
     */
    public function materialTypes(): array
    {
        $rows = $this->database->fetchAllAssociative(
            'SELECT code, title FROM material_types ORDER BY title, id',
        );

        return array_map(static fn (array $row): array => [
            'code' => (string) $row['code'],
            'title' => (string) $row['title'],
        ], $rows);
    }

    /**
     * Возвращает каталог материалов указанного типа, сгруппированный по категориям.
     *
     * @return array<string, array{
     *     title: string,
     *     materials: list<array{title: string, slug: string, short_description: string}>
     * }>
     */
    public function materialCatalog(string $typeCode): array
    {
        $rows = $this->database->fetchAllAssociative(
            "SELECT categories.code, categories.title AS category_title,
                    materials.title, materials.slug, materials.short_description
             FROM materials
             JOIN material_types ON material_types.id = materials.type_id
             JOIN categories ON categories.id = materials.category_id
             WHERE material_types.code = :type_code
             ORDER BY categories.position, categories.id, materials.position, materials.id",
            ['type_code' => $typeCode],
        );

        $catalog = [];
        foreach ($rows as $row) {
            $code = (string) $row['code'];
            $catalog[$code] ??= ['title' => (string) $row['category_title'], 'materials' => []];
            $catalog[$code]['materials'][] = [
                'title' => (string) $row['title'],
                'slug' => (string) $row['slug'],
                'short_description' => (string) $row['short_description'],
            ];
        }

        return $catalog;
    }

    /** Проверяет наличие функции в каталоге материалов. */
    public function containsFunction(string $function): bool
    {
        return $this->database->fetchOne(
            "SELECT 1 FROM materials
             JOIN material_types ON material_types.id = materials.type_id
             WHERE material_types.code = 'function' AND materials.slug = :slug",
            ['slug' => $function],
        ) !== false;
    }

    /**
     * Возвращает имена всех функций каталога.
     *
     * @return list<string>
     */
    public function functionNames(): array
    {
        return $this->database->fetchFirstColumn(
            "SELECT materials.slug FROM materials
             JOIN material_types ON material_types.id = materials.type_id
             WHERE material_types.code = 'function'
             ORDER BY materials.slug",
        );
    }

    /**
     * Создаёт или обновляет учебный материал и возвращает его идентификатор.
     *
     * @param array{
     *     title: string,
     *     slug: string,
     *     definition: string,
     *     short_description: string,
     *     full_description: string,
     *     content_format?: string,
     *     source_url?: string|null,
     *     position?: int
     * } $material
     */
    public function saveMaterial(
        string $typeCode,
        string $typeTitle,
        string $categoryCode,
        string $categoryTitle,
        array $material,
    ): int {
        $typeId = $this->ensureType($typeCode, $typeTitle);
        $categoryId = $this->ensureCategory($typeId, $categoryCode, $categoryTitle);
        $now = $this->now();

        return (int) $this->database->fetchOne(
            'INSERT INTO materials (
                type_id, category_id, title, slug, definition, short_description,
                full_description, content_format, source_url, position, created_at, updated_at
            ) VALUES (
                :type_id, :category_id, :title, :slug, :definition, :short_description,
                :full_description, :content_format, :source_url, :position, :created_at, :updated_at
            )
            ON CONFLICT(type_id, slug) DO UPDATE SET
                category_id = excluded.category_id,
                title = excluded.title,
                definition = excluded.definition,
                short_description = excluded.short_description,
                full_description = excluded.full_description,
                content_format = excluded.content_format,
                source_url = excluded.source_url,
                position = excluded.position,
                updated_at = excluded.updated_at
            RETURNING id',
            [
                'type_id' => $typeId,
                'category_id' => $categoryId,
                'title' => $material['title'],
                'slug' => $material['slug'],
                'definition' => $material['definition'],
                'short_description' => $material['short_description'],
                'full_description' => $material['full_description'],
                'content_format' => $material['content_format'] ?? 'html',
                'source_url' => $material['source_url'] ?? null,
                'position' => $material['position'] ?? 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    /**
     * Заменяет примеры кода материала, сохраняя порядок переданного списка.
     *
     * @param list<array{title?: string, language: string, code: string}> $examples
     */
    public function replaceCodeExamples(int $materialId, array $examples): void
    {
        $this->database->transactional(function (Connection $database) use ($materialId, $examples): void {
            $database->delete('code_examples', ['material_id' => $materialId]);
            $this->insertCodeExamples($materialId, $examples);
        });
    }

    /**
     * Заменяет подсекции материала и связанные с ними примеры кода.
     *
     * @param list<array{
     *     title: string,
     *     slug: string,
     *     description: string,
     *     examples?: list<array{title?: string, language: string, code: string}>
     * }> $sections
     */
    public function replaceSections(int $materialId, array $sections): void
    {
        $this->database->transactional(function (Connection $database) use ($materialId, $sections): void {
            $database->delete('material_sections', ['material_id' => $materialId]);

            foreach ($sections as $position => $section) {
                $sectionId = (int) $database->fetchOne(
                    'INSERT INTO material_sections (material_id, title, slug, description, position)
                     VALUES (:material_id, :title, :slug, :description, :position)
                     RETURNING id',
                    [
                        'material_id' => $materialId,
                        'title' => $section['title'],
                        'slug' => $section['slug'],
                        'description' => $section['description'],
                        'position' => $position,
                    ],
                );
                $this->insertCodeExamples($materialId, $section['examples'] ?? [], $sectionId);
            }
        });
    }

    /**
     * Возвращает материал вместе с упорядоченными примерами кода.
     *
     * @return array<string, mixed>|null
     */
    public function material(string $typeCode, string $slug): ?array
    {
        $material = $this->database->fetchAssociative(
            'SELECT materials.*, categories.code AS category_code, categories.title AS category_title
             FROM materials
             JOIN material_types ON material_types.id = materials.type_id
             LEFT JOIN categories ON categories.id = materials.category_id
             WHERE material_types.code = :type_code AND materials.slug = :slug',
            ['type_code' => $typeCode, 'slug' => $slug],
        );
        if ($material === false) {
            return null;
        }

        $material['code_examples'] = $this->database->fetchAllAssociative(
            'SELECT title, language, code, position FROM code_examples
             WHERE material_id = :material_id ORDER BY position, id',
            ['material_id' => $material['id']],
        );
        $material['sections'] = $this->database->fetchAllAssociative(
            'SELECT id, title, slug, description, position FROM material_sections
             WHERE material_id = :material_id ORDER BY position, id',
            ['material_id' => $material['id']],
        );
        foreach ($material['sections'] as &$section) {
            $section['code_examples'] = $this->database->fetchAllAssociative(
                'SELECT title, language, code, position FROM code_examples
                 WHERE section_id = :section_id ORDER BY position, id',
                ['section_id' => $section['id']],
            );
            unset($section['id']);
        }
        unset($section);

        return $material;
    }

    /** Удаляет материал указанного типа, если он существует. */
    public function deleteMaterial(string $typeCode, string $slug): void
    {
        $this->database->executeStatement(
            'DELETE FROM materials
             WHERE type_id = (SELECT id FROM material_types WHERE code = :type_code)
               AND slug = :slug',
            ['type_code' => $typeCode, 'slug' => $slug],
        );
    }

    /**
     * Возвращает документацию функции или null, если она ещё не загружена.
     *
     * @return array{
     *     definition: string,
     *     short_description: string,
     *     full_description: string,
     *     content_format: string,
     *     source_url: string|null
     * }|null
     */
    public function functionDocumentation(string $function): ?array
    {
        $material = $this->database->fetchAssociative(
            "SELECT definition, short_description, full_description, content_format, source_url
             FROM materials
             JOIN material_types ON material_types.id = materials.type_id
             WHERE material_types.code = 'function' AND materials.slug = :slug",
            ['slug' => $function],
        );

        if ($material === false || $material['short_description'] === '' || $material['full_description'] === '') {
            return null;
        }

        return [
            'definition' => (string) $material['definition'],
            'short_description' => (string) $material['short_description'],
            'full_description' => (string) $material['full_description'],
            'content_format' => (string) $material['content_format'],
            'source_url' => $material['source_url'] === null ? null : (string) $material['source_url'],
        ];
    }

    /** Сохраняет загруженную документацию существующей функции. */
    public function saveFunctionDocumentation(
        string $function,
        string $definition,
        string $shortDescription,
        string $fullDescription,
        string $sourceUrl,
    ): void {
        $affectedRows = $this->database->executeStatement(
            "UPDATE materials SET
                definition = :definition,
                short_description = :short_description,
                full_description = :full_description,
                content_format = 'html',
                source_url = :source_url,
                updated_at = :updated_at
             WHERE type_id = (SELECT id FROM material_types WHERE code = 'function')
               AND slug = :slug",
            [
                'definition' => $definition,
                'short_description' => $shortDescription,
                'full_description' => $fullDescription,
                'source_url' => $sourceUrl,
                'updated_at' => $this->now(),
                'slug' => $function,
            ],
        );

        if ((int) $affectedRows === 0 && !$this->containsFunction($function)) {
            throw new \RuntimeException('Нельзя сохранить документацию функции вне каталога.');
        }
    }

    /** @param list<array{title?: string, language: string, code: string}> $examples */
    private function insertCodeExamples(int $materialId, array $examples, ?int $sectionId = null): void
    {
        foreach ($examples as $position => $example) {
            $this->database->insert('code_examples', [
                'material_id' => $materialId,
                'section_id' => $sectionId,
                'title' => $example['title'] ?? '',
                'language' => $example['language'],
                'code' => $example['code'],
                'position' => $position,
            ]);
        }
    }

    private function ensureType(string $code, string $title): int
    {
        return (int) $this->database->fetchOne(
            'INSERT INTO material_types (code, title) VALUES (:code, :title)
             ON CONFLICT(code) DO UPDATE SET title = excluded.title
             RETURNING id',
            ['code' => $code, 'title' => $title],
        );
    }

    private function ensureCategory(int $typeId, string $code, string $title): int
    {
        return (int) $this->database->fetchOne(
            'INSERT INTO categories (type_id, code, title, position) VALUES (:type_id, :code, :title, :position)
             ON CONFLICT(type_id, code) DO UPDATE SET title = excluded.title
             RETURNING id',
            [
                'type_id' => $typeId,
                'code' => $code,
                'title' => $title,
                'position' => $this->nextCategoryPosition($typeId),
            ],
        );
    }

    private function nextCategoryPosition(int $typeId): int
    {
        return (int) $this->database->fetchOne(
            'SELECT COALESCE(MAX(position), -1) + 1 FROM categories WHERE type_id = :type_id',
            ['type_id' => $typeId],
        );
    }

    private function now(): string
    {
        return (new \DateTimeImmutable())->format(DATE_ATOM);
    }
}
