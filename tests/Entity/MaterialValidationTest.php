<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Category;
use App\Entity\CodeExample;
use App\Entity\Material;
use App\Entity\MaterialSection;
use App\Entity\MaterialType;
use App\Tests\Support\ResetsDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** Проверяет совместимость правил валидации с существующими материалами. */
final class MaterialValidationTest extends KernelTestCase
{
    use ResetsDatabase;

    public function testReloadsMaterialWithItsCategorySectionAndExample(): void
    {
        self::bootKernel();
        $manager = $this->resetDatabase();
        $type = (new MaterialType())->setCode('guide')->setTitle('Руководства');
        $category = (new Category())->setType($type)->setCode('testing')->setTitle('Тесты')->setPosition(2);
        $material = (new Material())
            ->setType($type)
            ->setCategory($category)
            ->setTitle('Проверки')
            ->setSlug('checks')
            ->setDefinition('Определение')
            ->setShortDescription('Кратко')
            ->setFullDescription('Подробно')
            ->setContentFormat(Material::FORMAT_TEXT)
            ->setSourceUrl('https://example.com/checks')
            ->setCreatedAt('2026-01-01T00:00:00+00:00')
            ->setPosition(3);
        $section = (new MaterialSection())
            ->setMaterial($material)
            ->setTitle('Примеры')
            ->setSlug('examples')
            ->setDescription('Проверка условия')
            ->setPosition(4);
        $example = (new CodeExample())
            ->setMaterial($material)
            ->setSection($section)
            ->setTitle('Условие')
            ->setLanguage('php')
            ->setCode('echo true;')
            ->setPosition(5);
        foreach ([$type, $category, $material, $section, $example] as $entity) {
            $manager->persist($entity);
        }
        $manager->flush();
        $manager->clear();

        $stored = $manager->find(Material::class, $material->getId());
        self::assertNotNull($stored);
        self::assertSame('checks', $stored->getSlug());
        self::assertSame('Определение', $stored->getDefinition());
        self::assertSame('Кратко', $stored->getShortDescription());
        self::assertSame('Подробно', $stored->getFullDescription());
        self::assertSame(Material::FORMAT_TEXT, $stored->getContentFormat());
        self::assertSame('https://example.com/checks', $stored->getSourceUrl());
        self::assertSame('2026-01-01T00:00:00+00:00', $stored->getCreatedAt());
        self::assertSame(3, $stored->getPosition());
        $storedType = $stored->getType();
        self::assertNotNull($storedType);
        self::assertSame('guide', $storedType->getCode());
        self::assertSame('Руководства', $storedType->getTitle());
        $storedCategory = $stored->getCategory();
        self::assertNotNull($storedCategory);
        self::assertSame('testing', $storedCategory->getCode());
        self::assertSame('Тесты', $storedCategory->getTitle());
        self::assertSame(2, $storedCategory->getPosition());
        $storedSection = $stored->getSections()->first();
        self::assertInstanceOf(MaterialSection::class, $storedSection);
        self::assertSame('Примеры', $storedSection->getTitle());
        self::assertSame('examples', $storedSection->getSlug());
        self::assertSame('Проверка условия', $storedSection->getDescription());
        self::assertSame(4, $storedSection->getPosition());
        $storedExample = $storedSection->getCodeExamples()->first();
        self::assertInstanceOf(CodeExample::class, $storedExample);
        self::assertSame('Условие', $storedExample->getTitle());
        self::assertSame('php', $storedExample->getLanguage());
        self::assertSame('echo true;', $storedExample->getCode());
        self::assertSame(5, $storedExample->getPosition());
        self::assertSame($storedExample, $stored->getCodeExamples()->first());
    }

    public function testExistingMaterialDataIsValid(): void
    {
        self::bootKernel();
        $entityManager = $this->resetDatabase();
        $validator = static::getContainer()->get(ValidatorInterface::class);
        self::assertInstanceOf(ValidatorInterface::class, $validator);

        $type = (new MaterialType())->setCode('guide')->setTitle('Руководства');
        $category = (new Category())->setType($type)->setCode('testing')->setTitle('Тестирование');
        $material = (new Material())
            ->setType($type)
            ->setCategory($category)
            ->setTitle('Тестовый материал')
            ->setSlug('test-material');
        $section = (new MaterialSection())
            ->setMaterial($material)
            ->setTitle('Первый раздел')
            ->setSlug('first-section');
        $example = (new CodeExample())
            ->setMaterial($material)
            ->setSection($section)
            ->setLanguage('php')
            ->setCode('<?php echo true;');

        foreach ([$type, $category, $material, $section, $example] as $entity) {
            $entityManager->persist($entity);
        }
        $entityManager->flush();

        $entityClasses = [
            MaterialType::class,
            Category::class,
            Material::class,
            MaterialSection::class,
            CodeExample::class,
        ];
        foreach ($entityClasses as $entityClass) {
            foreach ($entityManager->getRepository($entityClass)->findAll() as $entity) {
                $id = $entity->getId();
                self::assertNotNull($id);
                $violations = $validator->validate($entity);

                self::assertCount(
                    0,
                    $violations,
                    sprintf('Объект %s с ID %s не прошёл валидацию: %s', $entityClass, $id, (string) $violations),
                );
            }
        }
    }
}
