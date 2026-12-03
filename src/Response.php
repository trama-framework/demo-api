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
        public string $contentType = 'application/json',
    ) {}

    /**
     * @param  array<string, mixed>  $body
     */
    public static function json(array $body, int $status = 200): self
    {
        return new self($status, $body);
    }

    /**
     * An error, in the format of RFC 9457.
     *
     * @param  array<string, mixed>  $body
     */
    public static function problem(array $body, int $status): self
    {
        return new self($status, $body, 'application/problem+json');
    }

    public static function noContent(): self
    {
        return new self(204);
    }
}
