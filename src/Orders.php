<?php

declare(strict_types=1);

namespace DemoApi;

/** Orders are read, and their status is changed. They are not created here. */
final readonly class Orders
{
    public const array STATUSES = ['pending', 'paid', 'shipped', 'delivered', 'cancelled'];

    private const string SELECT = 'orders.*, customers.name AS customer_name';

    private const string FROM = 'orders JOIN customers ON customers.id = orders.customer_id';

    public function __construct(private Database $database) {}

    public function list(Request $request, Session $session): Response
    {
        $conditions = [];
        $parameters = [];

        if (($number = $request->query('number')) !== null && $number !== '') {
            $conditions[] = 'orders.number LIKE :number';
            $parameters['number'] = '%'.$number.'%';
        }

        foreach (['status' => 'orders.status = :status', 'customer' => 'orders.customer_id = :customer'] as $filter => $condition) {
            if (($value = $request->query($filter)) !== null && $value !== '') {
                $conditions[] = $condition;
                $parameters[$filter] = $value;
            }
        }

        // The day is the first ten characters of the moment: 2026-03-01.
        foreach (['placed_from' => '>=', 'placed_to' => '<='] as $filter => $operator) {
            if (($value = $request->query($filter)) !== null && $value !== '') {
                $conditions[] = "substr(orders.placed_at, 1, 10) {$operator} :{$filter}";
                $parameters[$filter] = $value;
            }
        }

        $page = (new Listing($this->database))->page(
            select: self::SELECT,
            from: self::FROM,
            conditions: $conditions,
            parameters: $parameters,
            sortable: ['number' => 'orders.number', 'status' => 'orders.status', 'total' => 'orders.total_cents', 'placed_at' => 'orders.placed_at'],
            defaultOrder: 'orders.id ASC',
            request: $request,
        );

        return Response::json([
            'items' => array_map(fn (Row $row): array => $this->record($row, $session), $page['rows']),
            '_meta' => [
                'pagination' => $page['pagination'],
                'can' => ['create' => false],
            ],
        ]);
    }

    public function show(string $id, Session $session): Response
    {
        return Response::json($this->record($this->find($id), $session));
    }

    public function update(string $id, Request $request, Session $session): Response
    {
        $current = $this->find($id);
        $sent = $request->header('If-Match');

        if ($sent !== null && trim($sent, '" ') !== $current->string('version')) {
            throw ApiError::conflict('order');
        }

        $status = $request->body->string('status') ?? $current->string('status');

        if (! in_array($status, self::STATUSES, true)) {
            throw ApiError::invalid(['status' => ['Choose one of: '.implode(', ', self::STATUSES).'.']]);
        }

        if ($current->string('status') === 'cancelled' && $status !== 'cancelled') {
            throw ApiError::invalid(['status' => ['A cancelled order cannot be opened again.']]);
        }

        $this->database->write(
            'UPDATE orders SET status = :status, version = version + 1 WHERE id = :id',
            ['id' => $id, 'status' => $status],
        );

        return Response::json($this->record($this->find($id), $session));
    }

    /** GET /orders/12/items: a small list, so it has no pages. */
    public function items(string $id): Response
    {
        $this->find($id);

        $rows = $this->database->all('SELECT * FROM order_items WHERE order_id = :id ORDER BY id', ['id' => $id]);

        return Response::json(['items' => array_map($this->item(...), $rows)]);
    }

    public function showItem(string $id, string $itemId): Response
    {
        $row = $this->database->one(
            'SELECT * FROM order_items WHERE order_id = :order AND id = :id',
            ['order' => $id, 'id' => $itemId],
        );

        return Response::json($this->item($row ?? throw ApiError::notFound('item')));
    }

    private function find(string $id): Row
    {
        return $this->database->one('SELECT '.self::SELECT.' FROM '.self::FROM.' WHERE orders.id = :id', ['id' => $id])
            ?? throw ApiError::notFound('order');
    }

    /**
     * @return array<string, mixed>
     */
    private function record(Row $row, Session $session): array
    {
        return [
            'id' => $row->string('id'),
            'number' => $row->string('number'),
            'status' => $row->string('status'),
            'total' => Money::fromCents($row->integer('total_cents')),
            'placed_at' => $row->string('placed_at'),
            'customer' => ['id' => $row->string('customer_id'), 'label' => $row->string('customer_name')],
            '_meta' => [
                'version' => $row->string('version'),
                'can' => ['update' => $session->allows('orders.write'), 'delete' => false],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Row $row): array
    {
        return [
            'id' => $row->string('id'),
            'product' => $row->string('product'),
            'quantity' => $row->integer('quantity'),
            'unit_price' => Money::fromCents($row->integer('unit_price_cents')),
            'total' => Money::fromCents($row->integer('quantity') * $row->integer('unit_price_cents')),
        ];
    }
}
