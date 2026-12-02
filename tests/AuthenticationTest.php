<?php

declare(strict_types=1);

use DemoApi\Seed;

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
        ->and($answer->body)->toBe(['error' => 'The email or the password is not correct.']);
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
        ->and($api->put('/customers/1', ['name' => 'Someone'])->body['error'])->toContain('customers.write');
});
