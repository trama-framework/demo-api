<?php

declare(strict_types=1);

use DemoApi\Seed;

it('answers an error as a problem, with its own content type', function (): void {
    $answer = api()->get('/auth/me');

    expect($answer->status)->toBe(401)
        ->and($answer->contentType)->toBe('application/problem+json')
        ->and($answer->body)->toBe([
            'type' => 'about:blank',
            'title' => 'Unauthorized',
            'status' => 401,
            'detail' => 'Your session has expired. Sign in again.',
        ]);
});

it('does not read a token that is not a bearer token', function (): void {
    $api = api()->as('ana@example.com');
    $token = (string) $api->get('/auth/me')->body['token'];

    expect($api->withHeaders('GET', '/auth/me', ['token' => $token])->status)->toBe(401)
        ->and($api->withHeaders('GET', '/auth/me', ['authorization' => $token])->status)->toBe(401)
        ->and($api->withHeaders('GET', '/auth/me', ['authorization' => "Bearer {$token}"])->status)->toBe(200);
});

it('signs a person in and says who they are', function (): void {
    $api = api();

    $session = $api->post('/auth/login', ['email' => 'ana@example.com', 'password' => Seed::PASSWORD]);

    expect($session->status)->toBe(200)
        ->and($session->body['user'])->toBe(['id' => '1', 'name' => 'Ana Souza', 'email' => 'ana@example.com'])
        ->and($session->body['scopes'])->toBe(['*']);

    $me = $api->withToken($session->body['token'])->get('/auth/me');

    expect($me->status)->toBe(200)->and($me->body['user']['name'])->toBe('Ana Souza');
});

it('refuses a wrong password with a message to show', function (): void {
    $answer = api()->post('/auth/login', ['email' => 'ana@example.com', 'password' => 'wrong']);

    expect($answer->status)->toBe(401)
        ->and($answer->body['detail'])->toBe('The email or the password is not correct.');
});

it('answers 401 without a token, with an unknown one and with an expired one', function (): void {
    expect(api()->get('/customers')->status)->toBe(401)
        ->and(api()->withToken('nothing')->get('/customers')->status)->toBe(401)
        ->and(api(sessionLifetime: 0)->as('ana@example.com')->get('/customers')->status)->toBe(401);
});

it('exchanges a token for a new one, and the old one stops working', function (): void {
    $api = api()->as('ana@example.com');
    $old = $api->get('/auth/me')->body['token'];

    $new = $api->post('/auth/refresh')->body['token'];

    expect($new)->not->toBe($old)
        ->and($api->withToken($old)->get('/auth/me')->status)->toBe(401)
        ->and($api->withToken($new)->get('/auth/me')->status)->toBe(200);
});

it('ends a session', function (): void {
    $api = api()->as('ana@example.com');

    expect($api->post('/auth/logout')->status)->toBe(204)
        ->and($api->get('/auth/me')->status)->toBe(401);
});

it('denies what the scopes of a person do not cover', function (): void {
    $api = api()->as('rui@example.com');

    expect($api->get('/customers')->status)->toBe(200)
        ->and($api->get('/customers')->body['_meta']['can'])->toBe(['create' => false])
        ->and($api->get('/customers/1')->body['_meta']['can'])->toBe(['update' => false, 'delete' => false])
        ->and($api->put('/customers/1', ['name' => 'Someone'])->status)->toBe(403)
        ->and($api->delete('/customers/1')->status)->toBe(403)
        ->and($api->put('/customers/1', ['name' => 'Someone'])->body['detail'])->toContain('customers.write');
});
