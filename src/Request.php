<?php

declare(strict_types=1);

namespace DemoApi;

final readonly class Request
{
    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $headers  Names in lower case.
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $query = [],
        public array $headers = [],
        public Input $body = new Input([]),
    ) {}

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function query(string $name): ?string
    {
        return $this->query[$name] ?? null;
    }
}
