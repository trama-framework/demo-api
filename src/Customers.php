<?php

declare(strict_types=1);

namespace DemoApi;

final readonly class Customers
{
    private const string SELECT = 'customers.*, groups.label AS group_label';

    private const string FROM = 'customers LEFT JOIN groups ON groups.id = customers.group_id';

    public function __construct(private Database $database) {}

    public function list(Request $request, Session $session): Response
    {
        $conditions = [];
        $parameters = [];

        foreach (['name', 'email', 'city'] as $text) {
            if (($value = $request->query($text)) !== null && $value !== '') {
                $conditions[] = "customers.{$text} LIKE :{$text}";
                $parameters[$text] = '%'.$value.'%';
            }
        }

        if (in_array($request->query('blocked'), ['true', 'false'], true)) {
            $conditions[] = 'customers.blocked = :blocked';
            $parameters['blocked'] = $request->query('blocked') === 'true' ? 1 : 0;
        }

        if (($group = $request->query('group')) !== null && $group !== '') {
            $conditions[] = 'customers.group_id = :group';
            $parameters['group'] = $group;
        }

        $page = (new Listing($this->database))->page(
            select: self::SELECT,
            from: self::FROM,
            conditions: $conditions,
            parameters: $parameters,
            sortable: ['name' => 'customers.name', 'email' => 'customers.email', 'city' => 'customers.city', 'created_at' => 'customers.created_at'],
            defaultOrder: 'customers.id ASC',
            request: $request,
        );

        return Response::json([
            'items' => array_map(fn (Row $row): array => $this->record($row, $session), $page['rows']),
            '_meta' => [
                'pagination' => $page['pagination'],
                'can' => ['create' => $session->allows('customers.write')],
            ],
        ]);
    }

    public function show(string $id, Session $session): Response
    {
        return Response::json($this->record($this->find($id), $session));
    }

    public function create(Request $request, Session $session): Response
    {
        $this->validate($request->body, null);

        $address = $request->body->nested('billing_address');

        $id = $this->database->write(
            'INSERT INTO customers (name, email, blocked, zip_code, street, city, group_id, created_at)
             VALUES (:name, :email, :blocked, :zip_code, :street, :city, :group_id, :created_at)',
            [
                'name' => $request->body->string('name'),
                'email' => strtolower($request->body->string('email') ?? ''),
                'blocked' => $request->body->boolean('blocked') === true ? 1 : 0,
                'zip_code' => $address->string('zip_code') ?? '',
                'street' => $address->string('street') ?? '',
                'city' => $address->string('city') ?? '',
                'group_id' => $request->body->string('group'),
                'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ],
        );

        return Response::json($this->record($this->find($id), $session), 201);
    }

    /** Changes what the body carries and leaves the rest as it is. */
    public function update(string $id, Request $request, Session $session): Response
    {
        $current = $this->find($id);

        $this->sameVersion($current, $request);
        $this->validate($request->body, $current);

        $body = $request->body;
        $address = $body->nested('billing_address');

        $this->database->write(
            'UPDATE customers SET name = :name, email = :email, blocked = :blocked, zip_code = :zip_code,
                street = :street, city = :city, group_id = :group_id, version = version + 1
             WHERE id = :id',
            [
                'id' => $id,
                'name' => $body->string('name') ?? $current->string('name'),
                'email' => strtolower($body->string('email') ?? $current->string('email')),
                'blocked' => ($body->boolean('blocked') ?? $current->boolean('blocked')) ? 1 : 0,
                'zip_code' => $address->string('zip_code') ?? $current->string('zip_code'),
                'street' => $address->string('street') ?? $current->string('street'),
                'city' => $address->string('city') ?? $current->string('city'),
                'group_id' => $body->has('group') ? $body->string('group') : $current->nullableString('group_id'),
            ],
        );

        return Response::json($this->record($this->find($id), $session));
    }

    public function delete(string $id, Request $request): Response
    {
        $current = $this->find($id);

        $this->sameVersion($current, $request);

        $orders = $this->database->one('SELECT COUNT(*) AS total FROM orders WHERE customer_id = :id', ['id' => $id])?->integer('total') ?? 0;

        if ($orders > 0) {
            throw new ApiError(422, "This customer has {$orders} orders and cannot be deleted. Block the customer instead.");
        }

        $this->database->write('DELETE FROM customers WHERE id = :id', ['id' => $id]);

        return Response::noContent();
    }

    /** The business operations: POST /customers/15/block and /unblock. */
    public function block(string $id, bool $blocked, Session $session): Response
    {
        $current = $this->find($id);

        if ($current->boolean('blocked') === $blocked) {
            throw new ApiError(422, $blocked ? 'This customer is already blocked.' : 'This customer is not blocked.');
        }

        $this->database->write(
            'UPDATE customers SET blocked = :blocked, version = version + 1 WHERE id = :id',
            ['id' => $id, 'blocked' => $blocked ? 1 : 0],
        );

        return Response::json($this->record($this->find($id), $session));
    }

    private function find(string $id): Row
    {
        return $this->database->one('SELECT '.self::SELECT.' FROM '.self::FROM.' WHERE customers.id = :id', ['id' => $id])
            ?? throw ApiError::notFound('customer');
    }

    private function sameVersion(Row $current, Request $request): void
    {
        $sent = $request->header('If-Match');

        if ($sent !== null && trim($sent, '" ') !== $current->string('version')) {
            throw ApiError::conflict('customer');
        }
    }

    /**
     * A creation needs the name and the email. A change checks only what was sent.
     */
    private function validate(Input $body, ?Row $current): void
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];

        if ($current === null || $body->has('name')) {
            $name = $body->string('name') ?? '';

            if ($name === '') {
                $errors['name'][] = 'Enter the name of the customer.';
            } elseif (mb_strlen($name) > 120) {
                $errors['name'][] = 'The name can have 120 characters at most.';
            }
        }

        if ($current === null || $body->has('email')) {
            $email = strtolower($body->string('email') ?? '');

            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors['email'][] = 'Enter a valid email address.';
            } elseif ($this->emailIsTaken($email, $current)) {
                $errors['email'][] = 'Another customer already uses this email address.';
            }
        }

        $zipCode = $body->nested('billing_address')->string('zip_code');

        if ($zipCode !== null && $zipCode !== '' && preg_match('/^\d{4}-\d{3}$/', $zipCode) !== 1) {
            $errors['billing_address.zip_code'][] = 'Write the zip code as 1234-567.';
        }

        if ($body->has('group') && ! $body->isNull('group')) {
            $group = $this->database->one('SELECT id FROM groups WHERE id = :id', ['id' => $body->string('group')]);

            if ($group === null) {
                $errors['group'][] = 'Choose one of the existing groups.';
            }
        }

        if ($errors !== []) {
            throw ApiError::invalid($errors);
        }
    }

    private function emailIsTaken(string $email, ?Row $current): bool
    {
        return $this->database->one(
            'SELECT id FROM customers WHERE email = :email AND id != :id',
            ['email' => $email, 'id' => $current?->integer('id') ?? 0],
        ) !== null;
    }

    /**
     * @return array<string, mixed>
     */
    private function record(Row $row, Session $session): array
    {
        return [
            'id' => $row->string('id'),
            'name' => $row->string('name'),
            'email' => $row->string('email'),
            'blocked' => $row->boolean('blocked'),
            'billing_address' => [
                'zip_code' => $row->string('zip_code'),
                'street' => $row->string('street'),
                'city' => $row->string('city'),
            ],
            'group' => $row->nullableString('group_id') === null
                ? null
                : ['id' => $row->string('group_id'), 'label' => $row->string('group_label')],
            'created_at' => $row->string('created_at'),
            '_meta' => [
                'version' => $row->string('version'),
                'can' => [
                    'update' => $session->allows('customers.write'),
                    'delete' => $session->allows('customers.delete'),
                ],
            ],
        ];
    }
}
