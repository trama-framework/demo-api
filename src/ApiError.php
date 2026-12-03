<?php

declare(strict_types=1);

namespace DemoApi;

use RuntimeException;

/**
 * An answer that is an error, in the format of RFC 9457. The message is
 * written for the person in front of the screen, and is shown as it is: it
 * travels as "detail".
 */
final class ApiError extends RuntimeException
{
    /** With the type "about:blank", the title is the name of the status. */
    private const array TITLES = [
        400 => 'Bad Request',
        401 => 'Unauthorized',
        403 => 'Forbidden',
        404 => 'Not Found',
        409 => 'Conflict',
        422 => 'Unprocessable Content',
    ];

    /**
     * @param  array<string, list<string>>  $fields
     */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $fields = [],
    ) {
        parent::__construct($message);
    }

    public static function unauthenticated(): self
    {
        return new self(401, 'Your session has expired. Sign in again.');
    }

    public static function forbidden(string $message): self
    {
        return new self(403, $message);
    }

    public static function notFound(string $what): self
    {
        return new self(404, "This {$what} does not exist.");
    }

    public static function conflict(string $what): self
    {
        return new self(409, "This {$what} was changed by someone else. Reload it and try again.");
    }

    /**
     * @param  array<string, list<string>>  $fields
     */
    public static function invalid(array $fields): self
    {
        return new self(422, 'The submitted data is invalid.', $fields);
    }

    public function response(): Response
    {
        $body = [
            'type' => 'about:blank',
            'title' => self::TITLES[$this->status] ?? 'Error',
            'status' => $this->status,
            'detail' => $this->getMessage(),
        ];

        if ($this->fields !== []) {
            $body['errors'] = $this->fields;
        }

        return Response::problem($body, $this->status);
    }
}
