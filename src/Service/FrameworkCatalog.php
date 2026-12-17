<?php

declare(strict_types=1);

namespace App\Service;

/** Предоставляет учебные карточки по фреймворкам. */
final class FrameworkCatalog
{
    public function __construct(private readonly MaterialStore $materials)
    {
    }

    /**
     * Возвращает сгруппированный список карточек.
     *
     * @return array<string, array{
     *     title: string,
     *     materials: list<array{title: string, slug: string, short_description: string}>
     * }>
     */
    public function all(): array
    {
        return $this->materials->frameworkCatalog();
    }

    /**
     * Возвращает карточку с полным объяснением.
     *
     * @return array<string, mixed>|null
     */
    public function get(string $slug): ?array
    {
        return $this->materials->material('framework', $slug);
    }
}
