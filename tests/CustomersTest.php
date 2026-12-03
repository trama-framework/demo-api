<?php

declare(strict_types=1);

it('lists customers in pages of 25', function (): void {
    $list = api()->as('ana@example.com')->get('/customers');

    expect($list->status)->toBe(200)
        ->and($list->body['items'])->toHaveCount(25)
        ->and($list->body['_meta']['pagination'])->toBe(['total' => 64, 'page' => 1, 'page_size' => 25, 'total_pages' => 3])
        ->and($list->body['_meta']['can'])->toBe(['create' => true]);
});

it('gives the page and the size that are asked for', function (): void {
    $list = api()->as('ana@example.com')->get('/customers', ['page' => '7', 'page_size' => '10']);

    expect($list->body['items'])->toHaveCount(4)
        ->and($list->body['items'][0]['id'])->toBe('61')
        ->and($list->body['_meta']['pagination'])->toBe(['total' => 64, 'page' => 7, 'page_size' => 10, 'total_pages' => 7]);
});

it('never gives more than 100 in a page', function (): void {
    $list = api()->as('ana@example.com')->get('/orders', ['page_size' => '5000']);

    expect($list->body['items'])->toHaveCount(100);
});

it('filters by each parameter with its own name', function (): void {
    $api = api()->as('ana@example.com');

    $byName = $api->get('/customers', ['name' => 'lovel']);
    $blocked = $api->get('/customers', ['blocked' => 'true']);
    $both = $api->get('/customers', ['group' => '2', 'city' => 'lis']);

    expect($byName->body['_meta']['pagination']['total'])->toBe(8)
        ->and(array_column($byName->body['items'], 'name'))->each->toContain('Lovelace')
        ->and($blocked->body['_meta']['pagination']['total'])->toBe(7)
        ->and(array_column($blocked->body['items'], 'blocked'))->each->toBeTrue();

    foreach ($both->body['items'] as $customer) {
        expect($customer['group']['id'])->toBe('2')->and($customer['billing_address']['city'])->toBe('Lisbon');
    }
});

it('ignores a filter it does not know', function (): void {
    $list = api()->as('ana@example.com')->get('/customers', ['shoe_size' => '42']);

    expect($list->body['_meta']['pagination']['total'])->toBe(64);
});

it('sorts by what is asked, in the direction asked', function (): void {
    $api = api()->as('ana@example.com');

    $ascending = array_column($api->get('/customers', ['order_by' => 'name'])->body['items'], 'name');
    $descending = array_column($api->get('/customers', ['order_by' => 'name', 'order_dir' => 'desc'])->body['items'], 'name');

    $sorted = $ascending;
    sort($sorted);

    expect($ascending)->toBe($sorted)
        ->and($ascending[0])->toBe('Ada Dijkstra')
        ->and($descending[0])->toBe('Tim Lovelace');
});

it('says what a list can be sorted by when asked for something else', function (): void {
    $answer = api()->as('ana@example.com')->get('/customers', ['order_by' => 'shoe_size']);

    expect($answer->status)->toBe(400)
        ->and($answer->body['detail'])->toContain('name, email, city, created_at');
});

it('shows one customer as a flat record', function (): void {
    $customer = api()->as('ana@example.com')->get('/customers/1');

    expect($customer->body)->toBe([
        'id' => '1',
        'name' => 'Ada Lovelace',
        'email' => 'ada.lovelace@example.com',
        'blocked' => false,
        'billing_address' => ['zip_code' => '1000-100', 'street' => '10 Market Street', 'city' => 'Lisbon'],
        'group' => ['id' => '1', 'label' => 'Retail'],
        'created_at' => '2026-01-01T09:00:00Z',
        '_meta' => ['version' => '1', 'can' => ['update' => true, 'delete' => true]],
    ]);
});

it('has customers without a group', function (): void {
    expect(api()->as('ana@example.com')->get('/customers/4')->body['group'])->toBeNull();
});

it('answers 404 for a customer that does not exist', function (): void {
    $answer = api()->as('ana@example.com')->get('/customers/9999');

    expect($answer->status)->toBe(404)->and($answer->body)->toBe(['type' => 'about:blank', 'title' => 'Not Found', 'status' => 404, 'detail' => 'This customer does not exist.']);
});

it('creates a customer and answers the whole record', function (): void {
    $api = api()->as('ana@example.com');

    $created = $api->post('/customers', [
        'name' => 'Maria Souza',
        'email' => 'Maria@Example.com',
        'billing_address' => ['zip_code' => '1310-100', 'city' => 'Lisbon'],
        'group' => '2',
    ]);

    expect($created->status)->toBe(201)
        ->and($created->body['id'])->toBe('65')
        ->and($created->body['email'])->toBe('maria@example.com')
        ->and($created->body['group'])->toBe(['id' => '2', 'label' => 'Wholesale'])
        ->and($created->body['billing_address'])->toBe(['zip_code' => '1310-100', 'street' => '', 'city' => 'Lisbon'])
        ->and($api->get('/customers/65')->body['name'])->toBe('Maria Souza');
});

it('says what is wrong with each field, nested ones with a dot', function (): void {
    $answer = api()->as('ana@example.com')->post('/customers', [
        'name' => '',
        'email' => 'ada.lovelace@example.com',
        'billing_address' => ['zip_code' => 'abc'],
        'group' => '99',
    ]);

    expect($answer->status)->toBe(422)
        ->and($answer->body)->toBe([
            'type' => 'about:blank',
            'title' => 'Unprocessable Content',
            'status' => 422,
            'detail' => 'The submitted data is invalid.',
            'errors' => [
                'name' => ['Enter the name of the customer.'],
                'email' => ['Another customer already uses this email address.'],
                'billing_address.zip_code' => ['Write the zip code as 1234-567.'],
                'group' => ['Choose one of the existing groups.'],
            ],
        ]);
});

it('changes only what the body carries', function (): void {
    $api = api()->as('ana@example.com');

    $updated = $api->put('/customers/1', ['name' => 'Ada King', 'billing_address' => ['city' => 'London']]);

    expect($updated->status)->toBe(200)
        ->and($updated->body['name'])->toBe('Ada King')
        ->and($updated->body['email'])->toBe('ada.lovelace@example.com')
        ->and($updated->body['billing_address'])->toBe(['zip_code' => '1000-100', 'street' => '10 Market Street', 'city' => 'London'])
        ->and($updated->body['group'])->toBe(['id' => '1', 'label' => 'Retail'])
        ->and($updated->body['_meta']['version'])->toBe('2');
});

it('takes a customer out of its group with a null', function (): void {
    $updated = api()->as('ana@example.com')->put('/customers/1', ['group' => null]);

    expect($updated->body['group'])->toBeNull();
});

it('lets a customer keep its own email address', function (): void {
    $updated = api()->as('ana@example.com')->put('/customers/1', ['email' => 'ada.lovelace@example.com']);

    expect($updated->status)->toBe(200);
});

it('answers 409 when the record changed since it was read', function (): void {
    $api = api()->as('ana@example.com');

    $api->put('/customers/1', ['name' => 'Ada King'], version: '1');
    $late = $api->put('/customers/1', ['name' => 'Ada Byron'], version: '1');

    expect($late->status)->toBe(409)
        ->and($api->get('/customers/1')->body['name'])->toBe('Ada King')
        ->and($api->put('/customers/1', ['name' => 'Ada Byron'], version: '2')->status)->toBe(200);
});

it('lets the last write win when no version is sent', function (): void {
    $api = api()->as('ana@example.com');

    $api->put('/customers/1', ['name' => 'Ada King']);

    expect($api->put('/customers/1', ['name' => 'Ada Byron'])->status)->toBe(200);
});

it('deletes a customer that has no orders', function (): void {
    $api = api()->as('ana@example.com');
    $id = $api->post('/customers', ['name' => 'Maria Souza', 'email' => 'maria@example.com'])->body['id'];

    expect($api->delete("/customers/{$id}")->status)->toBe(204)
        ->and($api->get("/customers/{$id}")->status)->toBe(404);
});

it('refuses to delete a customer with orders, and says why', function (): void {
    $answer = api()->as('ana@example.com')->delete('/customers/1');

    expect($answer->status)->toBe(422)->and($answer->body['detail'])->toContain('cannot be deleted');
});

it('blocks and unblocks a customer as business operations', function (): void {
    $api = api()->as('ana@example.com');

    expect($api->post('/customers/1/block')->body['blocked'])->toBeTrue()
        ->and($api->post('/customers/1/block')->status)->toBe(422)
        ->and($api->post('/customers/1/unblock')->body['blocked'])->toBeFalse();
});

it('goes back to the starting data when asked', function (): void {
    $api = api()->as('ana@example.com');
    $api->put('/customers/1', ['name' => 'Ada King']);

    expect($api->post('/_demo/reset')->status)->toBe(204)
        ->and($api->get('/auth/me')->status)->toBe(401)
        ->and($api->as('ana@example.com')->get('/customers/1')->body['name'])->toBe('Ada Lovelace');
});
