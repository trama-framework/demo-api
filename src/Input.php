<?php

declare(strict_types=1);

namespace DemoApi;

/**
 * The body of a request, read by name and by type. A value of the wrong type
 * reads as absent, and the validation of each resource says what is missing.
 */
final readonly class Input
{
    /**
     * @param  array<array-key, mixed>  $values
     */
    public function __construct(private array $values) {}

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->values);
    }

    public function string(string $name): ?string
    {
        $value = $this->values[$name] ?? null;

        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value) ? trim($value) : null;
    }

    public function boolean(string $name): ?bool
    {
        $value = $this->values[$name] ?? null;

        return is_bool($value) ? $value : null;
    }

    public function isNull(string $name): bool
    {
        return $this->has($name) && $this->values[$name] === null;
    }

    public function nested(string $name): self
    {
        $value = $this->values[$name] ?? null;

        return new self(is_array($value) ? $value : []);
    }
}
