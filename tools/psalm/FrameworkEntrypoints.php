<?php

declare(strict_types=1);

namespace App\Analysis;

use Doctrine\ORM\Mapping\PreUpdate;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\SymfonyPsalmPlugin\Symfony\FrameworkCalls;
use Psalm\Type\Union;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\Callback;

/**
 * В сборке Psalm PHAR имена классов внутри плагинов имеют префикс PsalmPhar.
 * Восстанавливает связи с вызовами фреймворков по исходным именам классов проекта.
 */
final class FrameworkEntrypoints implements AfterCodebasePopulatedInterface
{
    private const TEST_RUNNER = 'PHPUnit\Framework\TestSuite::run';

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        foreach ($codebase->classlike_storage_provider->getAll() as $class) {
            if (!$class->location || !$codebase->config->isInProjectDirs($class->location->file_path)) {
                continue;
            }

            $name = $class->name;
            $test = $codebase->classExtends($name, TestCase::class);
            if ($test) {
                $class->cli_only = true;
            }

            foreach ($class->attributes as $attribute) {
                if ($attribute->fq_class_name === AsCommand::class) {
                    FrameworkCalls::useClass($codebase, $name, FrameworkCalls::CONTAINER);
                    FrameworkCalls::callMethod($codebase, $name, '__construct', FrameworkCalls::CONTAINER);
                    $caller = 'Symfony\Component\Console\Command\Command::run';
                    FrameworkCalls::callMethod($codebase, $name, 'execute', $caller);
                }
                if ($attribute->fq_class_name === AdminDashboard::class) {
                    FrameworkCalls::useClass($codebase, $name, FrameworkCalls::KERNEL);
                    FrameworkCalls::callMethod($codebase, $name, 'index', FrameworkCalls::KERNEL);
                }
            }

            foreach ($class->methods as $method => $storage) {
                if (
                    $test && str_starts_with($method, 'test')
                    && $storage->visibility === \ReflectionMethod::IS_PUBLIC
                ) {
                    FrameworkCalls::useClass($codebase, $name, self::TEST_RUNNER);
                    FrameworkCalls::callMethod($codebase, $name, $method, self::TEST_RUNNER);
                }

                foreach ($storage->attributes as $attribute) {
                    if ($test && $attribute->fq_class_name === DataProvider::class) {
                        $provider = $attribute->args[0]->type ?? null;
                        if ($provider instanceof Union && $provider->isSingleStringLiteral()) {
                            $methodName = $provider->getSingleStringLiteral()->value;
                            FrameworkCalls::callMethod($codebase, $name, $methodName, self::TEST_RUNNER);
                        }
                    }
                    $caller = match ($attribute->fq_class_name) {
                        Route::class, AdminRoute::class => FrameworkCalls::KERNEL,
                        PreUpdate::class => FrameworkCalls::DOCTRINE_LISTENERS,
                        Callback::class => FrameworkCalls::VALIDATOR,
                        default => null,
                    };
                    if ($caller !== null) {
                        FrameworkCalls::useClass($codebase, $name, $caller);
                        FrameworkCalls::callMethod($codebase, $name, $method, $caller);
                    }
                }
            }
        }
    }
}
