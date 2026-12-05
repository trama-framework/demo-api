<?php

declare(strict_types=1);

namespace DemoApi;

/**
 * The whole API: one request in, one response out. It knows nothing about the
 * web server, so the tests call it directly.
 */
final readonly class App
{
    private Sessions $sessions;

    public function __construct(
        private Database $database,
        int $sessionLifetime = 3600,
    ) {
        $this->sessions = new Sessions($database, $sessionLifetime);
    }

    public function handle(Request $request): Response
    {
        try {
            return $this->route($request);
        } catch (ApiError $error) {
            return $error->response();
        }
    }

    /** The token of "Authorization: Bearer <token>", or null when it is not there. */
    private function bearerToken(Request $request): ?string
    {
        $header = $request->header('Authorization') ?? '';

        return preg_match('/^Bearer +(\S+)$/i', $header, $found) === 1 ? $found[1] : null;
    }

    private function route(Request $request): Response
    {
        $method = $request->method;
        $path = '/'.trim($request->path, '/');

        if ($path === '/') {
            return Response::json(['name' => 'Trama demo API', 'description' => '/openapi.yaml']);
        }

        // For tests: every record back to the starting data, every session ended.
        if ($method === 'POST' && $path === '/_demo/reset') {
            $this->database->reset();

            return Response::noContent();
        }

        if ($method === 'POST' && $path === '/auth/login') {
            return Response::json($this->sessions->login($request->body)->toArray());
        }

        $session = $this->sessions->current($this->bearerToken($request));

        return match (true) {
            $method === 'GET' && $path === '/auth/me' => Response::json($session->toArray()),
            $method === 'POST' && $path === '/auth/refresh' => Response::json($this->sessions->refresh($session)->toArray()),
            $method === 'POST' && $path === '/auth/logout' => $this->logout($session),
            default => $this->resource($method, $path, $request, $session),
        };
    }

    private function resource(string $method, string $path, Request $request, Session $session): Response
    {
        $customers = new Customers($this->database);
        $orders = new Orders($this->database);
        $events = new Events($this->database);

        $segments = explode('/', trim($path, '/'));
        $shape = $method.' /'.implode('/', array_map(
            static fn (string $segment): string => ctype_digit($segment) ? '{id}' : $segment,
            $segments,
        ));
        $id = $segments[1] ?? '';

        $route = match ($shape) {
            'GET /customers' => ['customers.read', fn () => $customers->list($request, $session)],
            'POST /customers' => ['customers.write', fn () => $customers->create($request, $session)],
            'GET /customers/{id}' => ['customers.read', fn () => $customers->show($id, $session)],
            'PUT /customers/{id}' => ['customers.write', fn () => $customers->update($id, $request, $session)],
            'DELETE /customers/{id}' => ['customers.delete', fn () => $customers->delete($id, $request)],
            'POST /customers/{id}/block' => ['customers.write', fn () => $customers->block($id, true, $session)],
            'POST /customers/{id}/unblock' => ['customers.write', fn () => $customers->block($id, false, $session)],
            'GET /orders' => ['orders.read', fn () => $orders->list($request, $session)],
            'GET /orders/{id}' => ['orders.read', fn () => $orders->show($id, $session)],
            'PUT /orders/{id}' => ['orders.write', fn () => $orders->update($id, $request, $session)],
            'GET /orders/{id}/items' => ['orders.read', fn () => $orders->items($id)],
            'GET /orders/{id}/items/{id}' => ['orders.read', fn () => $orders->showItem($id, $segments[3])],
            'GET /groups' => ['groups.read', fn () => $this->groups()],
            'GET /events' => ['events.read', fn () => $events->list($request)],
            default => throw new ApiError(404, "There is nothing at {$method} {$path}."),
        };

        [$scope, $answer] = $route;

        if (! $session->allows($scope)) {
            throw ApiError::forbidden("You are not allowed to do this. It needs the scope {$scope}.");
        }

        return $answer();
    }

    /** A small list that is never cut in pages: what a select shows. */
    private function groups(): Response
    {
        $rows = $this->database->all('SELECT * FROM groups ORDER BY label');

        return Response::json([
            'items' => array_map(
                static fn (Row $row): array => ['id' => $row->string('id'), 'label' => $row->string('label')],
                $rows,
            ),
        ]);
    }

    private function logout(Session $session): Response
    {
        $this->sessions->logout($session);

        return Response::noContent();
    }
}
