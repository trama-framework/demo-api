<?php

declare(strict_types=1);

it('lists what happened to customers, newest first, with no total', function (): void {
    $list = api()->as('ana@example.com')->get('/events');

    expect($list->status)->toBe(200)
        ->and($list->body['items'])->toHaveCount(25)
        ->and($list->body['items'][0])->toBe([
            'id' => '180',
            'kind' => 'customer.updated',
            'description' => 'Alan Johnson was moved to another group.',
            'customer' => ['id' => '50', 'label' => 'Alan Johnson'],
            'happened_at' => '2026-12-25T12:00:00Z',
        ])
        ->and(array_keys($list->body['_meta']))->toBe(['pagination'])
        ->and(array_keys($list->body['_meta']['pagination']))->toBe(['next_cursor', 'previous_cursor', 'page_size'])
        ->and($list->body['_meta']['pagination']['next_cursor'])->toBeString()
        ->and($list->body['_meta']['pagination']['previous_cursor'])->toBeNull()
        ->and($list->body['_meta']['pagination']['page_size'])->toBe(25);
});

it('walks to the last page by the next cursor, and never shows an event twice', function (): void {
    $api = api()->as('ana@example.com');
    $seen = [];
    $pages = 0;
    $cursor = null;

    do {
        $list = $api->get('/events', array_filter(['page_size' => '50', 'cursor' => $cursor]));
        $seen = [...$seen, ...array_column($list->body['items'], 'id')];
        $cursor = $list->body['_meta']['pagination']['next_cursor'];
        $pages++;
    } while ($cursor !== null && $pages < 10);

    expect($pages)->toBe(4)
        ->and($seen)->toHaveCount(180)
        ->and(array_unique($seen))->toHaveCount(180)
        ->and($seen[0])->toBe('180')
        ->and($seen[179])->toBe('1');
});

it('goes back by the previous cursor to the page it came from', function (): void {
    $api = api()->as('ana@example.com');

    $first = $api->get('/events', ['page_size' => '10']);
    $second = $api->get('/events', ['page_size' => '10', 'cursor' => $first->body['_meta']['pagination']['next_cursor']]);
    $third = $api->get('/events', ['page_size' => '10', 'cursor' => $second->body['_meta']['pagination']['next_cursor']]);
    $back = $api->get('/events', ['page_size' => '10', 'cursor' => $third->body['_meta']['pagination']['previous_cursor']]);
    $start = $api->get('/events', ['page_size' => '10', 'cursor' => $back->body['_meta']['pagination']['previous_cursor']]);

    expect($second->body['items'][0]['id'])->toBe('170')
        ->and($second->body['_meta']['pagination']['previous_cursor'])->toBeString()
        ->and($back->body['items'])->toBe($second->body['items'])
        ->and($start->body['items'])->toBe($first->body['items'])
        ->and($start->body['_meta']['pagination']['previous_cursor'])->toBeNull();
});

it('has no next cursor on the last page', function (): void {
    $api = api()->as('ana@example.com');

    $first = $api->get('/events', ['page_size' => '100']);
    $last = $api->get('/events', ['page_size' => '100', 'cursor' => $first->body['_meta']['pagination']['next_cursor']]);

    expect($last->body['items'])->toHaveCount(80)
        ->and($last->body['items'][79]['kind'])->toBe('customer.created')
        ->and($last->body['_meta']['pagination']['next_cursor'])->toBeNull()
        ->and($last->body['_meta']['pagination']['previous_cursor'])->toBeString();
});

it('ignores a page number, which this list does not have', function (): void {
    $list = api()->as('ana@example.com')->get('/events', ['page' => '3']);

    expect($list->body['items'][0]['id'])->toBe('180');
});

it('refuses a cursor it did not give', function (string $cursor): void {
    $answer = api()->as('ana@example.com')->get('/events', ['cursor' => $cursor]);

    expect($answer->status)->toBe(400)
        ->and($answer->body['detail'])->toContain('This cursor is not one this list gave.');
})->with([
    'text' => ['not-a-cursor'],
    'a number' => ['25'],
    'something else, encoded' => [base64_encode('{"side":"sideways","id":3}')],
    'an id that is not a number' => [base64_encode('{"side":"older","id":"3 OR 1=1"}')],
]);

it('says it cannot be sorted when asked to', function (): void {
    $answer = api()->as('ana@example.com')->get('/events', ['order_by' => 'kind']);

    expect($answer->status)->toBe(400)
        ->and($answer->body['detail'])->toContain('cannot be sorted');
});

it('needs a session, and the scope of the events', function (): void {
    expect(api()->get('/events')->status)->toBe(401)
        ->and(api()->as('rui@example.com')->get('/events')->status)->toBe(200);
});
