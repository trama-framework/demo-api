<?php

declare(strict_types=1);

namespace DemoApi;

/** One row of the database, read by column and by type. */
final readonly class Row
{
    /**
     * @param  array<string, mixed>  $columns
     */
    public function __construct(private array $columns) {}

    public function string(string $column): string
    {
        $value = $this->columns[$column] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    public function nullableString(string $column): ?string
    {
        return ($this->columns[$column] ?? null) === null ? null : $this->string($column);
    }

    public function integer(string $column): int
    {
        $value = $this->columns[$column] ?? 0;

        return is_numeric($value) ? (int) $value : 0;
    }

    public function boolean(string $column): bool
    {
        return $this->integer($column) === 1;
    }
}
