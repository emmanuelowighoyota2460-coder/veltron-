<?php
declare(strict_types=1);

namespace App\Core;

use Closure;
use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

/**
 * Tiny dependency-injection container with constructor autowiring.
 */
final class Container
{
    /** @var array<string,Closure> */
    private array $bindings = [];
    /** @var array<string,mixed> */
    private array $instances = [];

    public function instance(string $id, mixed $instance): void
    {
        $this->instances[$id] = $instance;
    }

    public function bind(string $id, Closure $factory): void
    {
        $this->bindings[$id] = $factory;
    }

    public function has(string $id): bool
    {
        return isset($this->instances[$id]) || isset($this->bindings[$id]) || class_exists($id);
    }

    public function get(string $id): mixed
    {
        if (array_key_exists($id, $this->instances)) {
            return $this->instances[$id];
        }
        if (isset($this->bindings[$id])) {
            return $this->instances[$id] = ($this->bindings[$id])($this);
        }
        if (!class_exists($id)) {
            throw new RuntimeException("Cannot resolve [{$id}] from the container.");
        }
        $reflection = new ReflectionClass($id);
        $constructor = $reflection->getConstructor();
        if ($constructor === null) {
            return $this->instances[$id] = $reflection->newInstance();
        }
        $arguments = [];
        foreach ($constructor->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && !$type->isBuiltin()) {
                $arguments[] = $this->get($type->getName());
                continue;
            }
            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();
                continue;
            }
            if ($parameter->allowsNull()) {
                $arguments[] = null;
                continue;
            }
            throw new RuntimeException(sprintf(
                'Unable to resolve parameter $%s for [%s].',
                $parameter->getName(),
                $id
            ));
        }
        return $this->instances[$id] = $reflection->newInstanceArgs($arguments);
    }
}
