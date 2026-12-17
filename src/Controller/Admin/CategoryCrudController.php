<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Category;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\SlugField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;

/**
 * Настраивает управление категориями материалов.
 *
 * @extends AbstractCrudController<Category>
 */
final class CategoryCrudController extends AbstractCrudController
{
    #[\Override]
    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    #[\Override]
    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Категория')
            ->setEntityLabelInPlural('Категории')
            ->setSearchFields(['title', 'code', 'type.title'])
            ->setDefaultSort(['position' => 'ASC', 'title' => 'ASC']);
    }

    #[\Override]
    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('type', 'Тип')->autocomplete());
    }

    #[\Override]
    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id', 'ID')->hideOnForm();
        yield AssociationField::new('type', 'Тип')
            ->setCrudController(MaterialTypeCrudController::class)
            ->setSortProperty('title')
            ->setColumns(6);
        yield TextField::new('title', 'Название')->setColumns(8);
        yield SlugField::new('code', 'Код')
            ->setTargetFieldName('title')
            ->setUnlockConfirmationMessage('Изменение кода может нарушить существующие связи. Продолжить?')
            ->setHelp('Строчные латинские буквы, цифры и дефисы.')
            ->setColumns(4);
        yield IntegerField::new('position', 'Позиция')->setColumns(2);
    }
}
