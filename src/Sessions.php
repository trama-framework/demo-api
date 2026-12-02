<?php

declare(strict_types=1);

namespace DemoApi;

/** The four calls of authentication: sign in, who am I, renew, sign out. */
final readonly class Sessions
{
    /**
     * @param  int  $lifetime  How many seconds a token is good for.
     */
    public function __construct(
        private Database $database,
        private int $lifetime,
    ) {}

    public function login(Input $body): Session
    {
        $user = $this->database->one('SELECT * FROM users WHERE email = :email', [
            'email' => strtolower($body->string('email') ?? ''),
        ]);

        if ($user === null || ! password_verify($body->string('password') ?? '', $user->string('password_hash'))) {
            throw new ApiError(401, 'The email or the password is not correct.');
        }

        return $this->start($user->integer('id'));
    }

    /** The session of a token, or a 401 when it is missing, unknown or expired. */
    public function current(?string $token): Session
    {
        $row = $this->database->one(
            'SELECT sessions.token, sessions.expires_at, users.id, users.name, users.email, users.scopes
             FROM sessions JOIN users ON users.id = sessions.user_id
             WHERE sessions.token = :token AND sessions.expires_at > :now',
            ['token' => $token ?? '', 'now' => time()],
        );

        if ($row === null) {
            throw ApiError::unauthenticated();
        }

        /** @var list<string> $scopes */
        $scopes = json_decode($row->string('scopes'), true, flags: JSON_THROW_ON_ERROR);

        return new Session(
            token: $row->string('token'),
            expiresAt: $row->integer('expires_at'),
            userId: $row->string('id'),
            userName: $row->string('name'),
            userEmail: $row->string('email'),
            scopes: $scopes,
        );
    }

    /** A new token for the same person. The old one stops working. */
    public function refresh(Session $session): Session
    {
        $this->logout($session);

        return $this->start((int) $session->userId);
    }

    public function logout(Session $session): void
    {
        $this->database->write('DELETE FROM sessions WHERE token = :token', ['token' => $session->token]);
    }

    private function start(int $userId): Session
    {
        $token = bin2hex(random_bytes(32));

        $this->database->write(
            'INSERT INTO sessions (token, user_id, expires_at) VALUES (:token, :user_id, :expires_at)',
            ['token' => $token, 'user_id' => $userId, 'expires_at' => time() + $this->lifetime],
        );

        return $this->current($token);
    }
}
