<?php

declare(strict_types=1);

namespace DemoApi;

/** Who is signed in, and what the person may do. */
final readonly class Session
{
    /**
     * @param  list<string>  $scopes
     */
    public function __construct(
        public string $token,
        public int $expiresAt,
        public string $userId,
        public string $userName,
        public string $userEmail,
        public array $scopes,
    ) {}

    /** "customers.*" and "*" cover "customers.delete". */
    public function allows(string $scope): bool
    {
        [$resource] = explode('.', $scope);

        return array_intersect([$scope, "{$resource}.*", '*'], $this->scopes) !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'token' => $this->token,
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $this->expiresAt),
            'user' => ['id' => $this->userId, 'name' => $this->userName, 'email' => $this->userEmail],
            'scopes' => $this->scopes,
        ];
    }
}
