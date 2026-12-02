<?php

declare(strict_types=1);

it('lists orders with a reference to their customer', function (): void {
    $list = api()->as('ana@example.com')->get('/orders');

    expect($list->body['_meta']['pagination']['total'])->toBe(150)
        ->and($list->body['_meta']['can'])->toBe(['create' => false])
        ->and($list->body['items'][0])->toBe([
            'id' => '1',
            'number' => '2026-0001',
            'status' => 'pending',
            'total' => '4.50',
            'placed_at' => '2026-01-31T09:00:00Z',
            'customer' => ['id' => '1', 'label' => 'Ada Lovelace'],
            '_meta' => ['version' => '1', 'can' => ['update' => true, 'delete' => false]],
        ]);
});

it('filters orders by status, by customer and by day', function (): void {
    $api = api()->as('ana@example.com');

    $paid = $api->get('/orders', ['status' => 'paid']);
    $ofOne = $api->get('/orders', ['customer' => '1']);
    $inFebruary = $api->get('/orders', ['placed_from' => '2026-02-01', 'placed_to' => '2026-02-28', 'page_size' => '100']);

    expect($paid->body['_meta']['pagination']['total'])->toBe(30)
        ->and(array_column($ofOne->body['items'], 'customer'))->each->toBe(['id' => '1', 'label' => 'Ada Lovelace'])
        ->and($inFebruary->body['_meta']['pagination']['total'])->toBe(14);

    foreach ($inFebruary->body['items'] as $order) {
        expect($order['placed_at'])->toStartWith('2026-02-');
    }
});

it('sorts orders by their total as a number', function (): void {
    $list = api()->as('ana@example.com')->get('/orders', ['order_by' => 'total', 'order_dir' => 'desc', 'page_size' => '100']);

    $totals = array_map(floatval(...), array_column($list->body['items'], 'total'));
    $sorted = $totals;
    rsort($sorted);

    expect($totals)->toBe($sorted);
});

it('changes the status of an order, and not of a cancelled one', function (): void {
    $api = api()->as('ana@example.com');

    expect($api->put('/orders/1', ['status' => 'paid'])->body['status'])->toBe('paid')
        ->and($api->put('/orders/1', ['status' => 'lost'])->status)->toBe(422)
        ->and($api->put('/orders/5', ['status' => 'paid'])->body['fields'])->toBe(['status' => ['A cancelled order cannot be opened again.']]);
});

it('lists the items of an order without pages, and shows one', function (): void {
    $api = api()->as('ana@example.com');

    $items = $api->get('/orders/3/items');

    expect($items->body)->toHaveKey('items')->not->toHaveKey('_meta')
        ->and($items->body['items'])->toHaveCount(3)
        ->and($api->get('/orders/3/items/'.$items->body['items'][0]['id'])->body)->toBe($items->body['items'][0])
        ->and($api->get('/orders/3/items/1')->status)->toBe(404)
        ->and($api->get('/orders/999/items')->status)->toBe(404);
});

it('adds the items up to the total of the order', function (): void {
    $api = api()->as('ana@example.com');

    $sum = array_sum(array_map(floatval(...), array_column($api->get('/orders/3/items')->body['items'], 'total')));

    expect(number_format($sum, 2, '.', ''))->toBe($api->get('/orders/3')->body['total']);
});

it('lists every group without pages', function (): void {
    expect(api()->as('rui@example.com')->get('/groups')->body)->toBe(['items' => [
        ['id' => '1', 'label' => 'Retail'],
        ['id' => '2', 'label' => 'Wholesale'],
        ['id' => '3', 'label' => 'Workshop'],
    ]]);
});

it('answers 404 for an address that does not exist', function (): void {
    $answer = api()->as('ana@example.com')->undescribed('GET', '/nothing');

    expect($answer->status)->toBe(404)->and($answer->body)->toBe(['error' => 'There is nothing at GET /nothing.']);
});
