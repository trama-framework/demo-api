<?php

declare(strict_types=1);

namespace DemoApi\Tests;

use DemoApi\App;
use DemoApi\Database;
use DemoApi\Input;
use DemoApi\Request;
use DemoApi\Response;
use DemoApi\Seed;
use League\OpenAPIValidation\PSR7\OperationAddress;
use League\OpenAPIValidation\PSR7\ResponseValidator;
use League\OpenAPIValidation\PSR7\ValidatorBuilder;
use Nyholm\Psr7\Response as PsrResponse;

/**
 * The API as a test uses it. Every answer is checked against openapi.yaml, so
 * the description cannot say one thing while the code does another.
 */
final class Api
{
    private App $app;

    private ?string $token = null;

    private static ?ResponseValidator $validator = null;

    public function __construct(int $sessionLifetime)
    {
        $this->app = new App(Database::open(':memory:'), $sessionLifetime);
    }

    public function as(string $email): self
    {
        $session = $this->post('/auth/login', ['email' => $email, 'password' => Seed::PASSWORD]);

        /** @var string $token */
        $token = $session->body['token'] ?? '';

        return $this->withToken($token);
    }

    public function withToken(?string $token): self
    {
        $this->token = $token;

        return $this;
    }

    /**
     * @param  array<string, string>  $query
     */
    public function get(string $path, array $query = []): Response
    {
        return $this->send('GET', $path, query: $query);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function post(string $path, array $body = []): Response
    {
        return $this->send('POST', $path, body: $body);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public function put(string $path, array $body, ?string $version = null): Response
    {
        return $this->send('PUT', $path, body: $body, version: $version);
    }

    public function delete(string $path, ?string $version = null): Response
    {
        return $this->send('DELETE', $path, version: $version);
    }

    /** A call to an address that the description does not have, so nothing is checked. */
    public function undescribed(string $method, string $path): Response
    {
        return $this->app->handle(new Request($method, $path, [], $this->authorization()));
    }

    /**
     * A call with exactly these headers, names in lower case. Nothing is checked.
     *
     * @param  array<string, string>  $headers
     */
    public function withHeaders(string $method, string $path, array $headers): Response
    {
        return $this->app->handle(new Request($method, $path, [], $headers));
    }

    /**
     * @param  array<string, string>  $query
     * @param  array<string, mixed>  $body
     */
    private function send(string $method, string $path, array $query = [], array $body = [], ?string $version = null): Response
    {
        $headers = array_filter([...$this->authorization(), 'if-match' => $version === null ? null : "\"{$version}\""]);

        $response = $this->app->handle(new Request($method, $path, $query, $headers, new Input($body)));

        $this->matchesTheDescription($method, $path, $response);

        return $response;
    }

    /**
     * @return array<string, string>
     */
    private function authorization(): array
    {
        return $this->token === null ? [] : ['authorization' => "Bearer {$this->token}"];
    }

    private function matchesTheDescription(string $method, string $path, Response $response): void
    {
        self::$validator ??= (new ValidatorBuilder)->fromYamlFile(__DIR__.'/../openapi.yaml')->getResponseValidator();

        $template = (string) preg_replace(['#^(/orders/\d+/items)/\d+$#', '#/\d+#'], ['$1/{item}', '/{id}'], $path);

        self::$validator->validate(
            new OperationAddress($template, strtolower($method)),
            new PsrResponse(
                $response->status,
                $response->body === null ? [] : ['Content-Type' => $response->contentType],
                $response->body === null ? null : json_encode($response->body, JSON_THROW_ON_ERROR),
            ),
        );
    }
}
