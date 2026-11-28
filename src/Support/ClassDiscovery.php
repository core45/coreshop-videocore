<?php

declare(strict_types=1);

namespace Core45\VideoCore\Support;

use ReflectionClass;

/**
 * Finds the classes of one package directory, so a new command, doctor check or scheduled task is
 * picked up by dropping a file in its directory (see docs/architecture.md).
 *
 * @internal
 */
final class ClassDiscovery
{
    /**
     * Instantiable classes of `$directory` (one level, no recursion) whose file name matches
     * `$pattern` and that are `$type`, sorted by class name. Interfaces, abstract classes and files
     * that do not declare the class their name promises are skipped.
     *
     * @template T of object
     *
     * @param  class-string<T>  $type
     * @return list<class-string<T>>
     */
    public static function in(string $directory, string $namespace, string $type, string $pattern = '*.php'): array
    {
        $files = glob(rtrim($directory, '/').'/'.$pattern) ?: [];
        sort($files);

        $classes = [];

        foreach ($files as $file) {
            $class = rtrim($namespace, '\\').'\\'.basename($file, '.php');

            if (! class_exists($class)) {
                continue;
            }

            $reflection = new ReflectionClass($class);

            if ($reflection->isInstantiable() && $reflection->isSubclassOf($type)) {
                $classes[] = $class;
            }
        }

        /** @var list<class-string<T>> $classes */
        return $classes;
    }
}
