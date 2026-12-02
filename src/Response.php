<?php

declare(strict_types=1);

namespace DemoApi;

final readonly class Response
{
    /**
     * @param  ?array<string, mixed>  $body
     */
    public function __construct(
        public int $status,
        public ?array $body = null,
    ) {}

    /**
     * @param  array<string, mixed>  $body
     */
    public static function json(array $body, int $status = 200): self
    {
        return new self($status, $body);
    }

    public static function noContent(): self
    {
        return new self(204);
    }
}
