<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Compat;

use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use Rovexo\CbxCore\Framework\Autoloader;

/**
 * Keeps a store's `system_overrides/` copy of a static helper in charge after the helper became a
 * service.
 *
 * Such a copy takes the helper's name before the component's file is loaded, so every old static
 * call reaches it. New code asks the container for the service instead and would pass the copy by.
 * So for a service whose old static class turns out to be a store's copy, the container makes a
 * class that extends the service and forwards each method to the static method it replaced, where
 * the copy has it. The class is written once to the cache folder; a store without such a copy
 * never gets here.
 *
 * The component's own forwarding classes say so with a `CBX_FACADE` constant; a class of that
 * name without the constant is a store's.
 */
class LegacyOverrideProxy
{
    /** @var (callable(): string)|null Says where generated classes can be written; the platform's cache folder without one */
    protected static $cacheDirResolver = null;

    /**
     * @param (callable(): string)|null $resolver
     */
    public static function setCacheDirResolver(?callable $resolver): void
    {
        self::$cacheDirResolver = $resolver;
    }

    /**
     * The store's copies for a service. A method is forwarded to a copy when it takes and gives plain
     * values (numbers, texts, arrays): a method whose new shape has a class in it - a Currency where
     * the copy gives a record - stays the component's, and the customization check names it.
     *
     * @param class-string $service
     * @return array<class-string, array<string, string>> old class => [service method => old static method]
     */
    public static function getOverridesFor(string $service): array
    {
        $overrides = [];
        $reflection = new ReflectionClass($service);

        foreach (Autoloader::getMap()['facades'][$service] ?? [] as $legacyClass => $methods) {
            if (!class_exists($legacyClass, false) || defined($legacyClass . '::CBX_FACADE')) {
                continue;
            }
            // Only the methods the copy has: the others stay the component's
            $methods = array_filter(
                $methods,
                static fn (string $legacyMethod, string $serviceMethod): bool => method_exists($legacyClass, $legacyMethod)
                    && $reflection->hasMethod($serviceMethod)
                    && self::canForward($reflection->getMethod($serviceMethod)),
                ARRAY_FILTER_USE_BOTH
            );
            if ($methods !== []) {
                $overrides[$legacyClass] = $methods;
            }
        }

        return $overrides;
    }

    /**
     * Whether a service method can be handed to an old static method as it is: public, and nothing
     * but plain types in what it takes and gives.
     */
    public static function canForward(ReflectionMethod $method): bool
    {
        if (!$method->isPublic() || $method->isStatic() || $method->isFinal()) {
            return false;
        }

        $types = [$method->getReturnType()];

        foreach ($method->getParameters() as $parameter) {
            $types[] = $parameter->getType();
        }

        foreach ($types as $type) {
            if ($type !== null && !($type instanceof ReflectionNamedType && $type->isBuiltin())) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<class-string> The services a store's copy stands in for, as far as the copies are loaded
     */
    public static function getOverriddenServices(): array
    {
        $services = [];

        foreach (array_keys(Autoloader::getMap()['facades']) as $service) {
            if (class_exists($service) && self::getOverridesFor($service) !== []) {
                $services[] = $service;
            }
        }

        return $services;
    }

    /**
     * @param class-string $service
     * @return class-string|null The forwarding class for a service, null when no store copy stands in for it
     */
    public static function getProxyClassFor(string $service): ?string
    {
        $overrides = self::getOverridesFor($service);

        if ($overrides === []) {
            return null;
        }

        $reflection = new ReflectionClass($service);
        $stamp = (string) @filemtime((string) $reflection->getFileName());

        foreach (array_keys($overrides) as $legacyClass) {
            $stamp .= '|' . $legacyClass . '|' . @filemtime((string) (new ReflectionClass($legacyClass))->getFileName());
        }

        $proxyClass = 'CbxCompatProxy_' . md5($service . '|' . $stamp);

        if (class_exists($proxyClass, false)) {
            return $proxyClass;
        }

        $cacheDir = (self::$cacheDirResolver !== null) ? (string) (self::$cacheDirResolver)() : (string) \KenedoPlatform::p()->getDirCache();
        $dir = ($cacheDir !== '') ? rtrim($cacheDir, '/') . '/cbx-compat' : '';
        $file = $dir . '/' . $proxyClass . '.php';

        if ($dir === '') {
            return null;
        }

        if (!is_file($file)) {
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                return null;
            }
            $temporary = $file . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($temporary, self::getSource($proxyClass, $reflection, $overrides)) === false || !@rename($temporary, $file)) {
                @unlink($temporary);
                return null;
            }
        }

        require_once $file;

        /** @var class-string $proxyClass */
        return $proxyClass;
    }

    /**
     * @param ReflectionClass<object> $service
     * @param array<class-string, array<string, string>> $overrides
     */
    public static function getSource(string $proxyClass, ReflectionClass $service, array $overrides): string
    {
        $methods = [];

        foreach ($overrides as $legacyClass => $map) {
            foreach ($map as $serviceMethod => $legacyMethod) {
                if (isset($methods[$serviceMethod]) || !$service->hasMethod($serviceMethod) || !method_exists($legacyClass, $legacyMethod)) {
                    continue;
                }
                $methods[$serviceMethod] = self::getMethodSource($service->getMethod($serviceMethod), $legacyClass, $legacyMethod);
            }
        }

        return "<?php\n\n// Written by " . self::class . ": forwards a service to a store's system_overrides copy.\n\n"
            . 'class ' . $proxyClass . ' extends \\' . $service->getName() . "\n{\n" . implode("\n", $methods) . "}\n";
    }

    protected static function getMethodSource(ReflectionMethod $method, string $legacyClass, string $legacyMethod): string
    {
        $declarations = [];
        $arguments = [];

        foreach ($method->getParameters() as $parameter) {
            $declarations[] = self::getParameterSource($parameter);
            $arguments[] = ($parameter->isVariadic() ? '...' : '') . '$' . $parameter->getName();
        }

        $returnType = $method->getReturnType();
        $returns = !($returnType instanceof ReflectionNamedType && in_array($returnType->getName(), ['void', 'never'], true));
        $call = '\\' . $legacyClass . '::' . $legacyMethod . '(' . implode(', ', $arguments) . ')';

        return '    public function ' . ($method->returnsReference() ? '&' : '') . $method->getName()
            . '(' . implode(', ', $declarations) . ')' . ($returnType !== null ? ': ' . $returnType : '') . "\n    {\n"
            . ($method->returnsReference() ? '        $result = &' . $call . ";\n        return \$result;\n" : '        ' . ($returns ? 'return ' : '') . $call . ";\n")
            . "    }\n";
    }

    protected static function getParameterSource(ReflectionParameter $parameter): string
    {
        $source = ($parameter->getType() !== null) ? $parameter->getType() . ' ' : '';
        $source .= ($parameter->isPassedByReference() ? '&' : '') . ($parameter->isVariadic() ? '...' : '') . '$' . $parameter->getName();

        if ($parameter->isDefaultValueAvailable()) {
            $source .= ' = ' . ($parameter->isDefaultValueConstant()
                ? '\\' . ltrim((string) $parameter->getDefaultValueConstantName(), '\\')
                : var_export($parameter->getDefaultValue(), true));
        }

        return $source;
    }
}
