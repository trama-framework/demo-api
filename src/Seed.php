<?php

declare(strict_types=1);

namespace DemoApi;

/**
 * The starting data. Nothing here is random: the same records, with the same
 * ids, are written every time, so a test can count on them.
 */
final readonly class Seed
{
    /** The password of both people. It is a demo: the data is public and so is this. */
    public const string PASSWORD = 'trama-demo';

    private const array FIRST_NAMES = [
        'Ada', 'Alan', 'Grace', 'Margaret', 'Edsger', 'Barbara', 'Donald', 'Katherine', 'Dennis', 'Radia',
        'Linus', 'Frances', 'Tim', 'Hedy', 'Claude', 'Joan',
    ];

    private const array LAST_NAMES = ['Lovelace', 'Turing', 'Hopper', 'Hamilton', 'Dijkstra', 'Liskov', 'Knuth', 'Johnson'];

    private const array CITIES = ['Lisbon', 'Porto', 'London', 'Manchester', 'New York', 'Boston', 'Berlin', 'Madrid'];

    private const array STREETS = ['Market Street', 'Station Road', 'Mill Lane', 'Harbour Avenue', 'Garden Row'];

    private const array PRODUCTS = [
        ['Cotton thread, 500 m', 450],
        ['Wool yarn, 100 g', 890],
        ['Linen fabric, 1 m', 1590],
        ['Shuttle, wood', 2400],
        ['Bobbin, pack of 10', 720],
        ['Table loom', 18900],
        ['Weaving comb', 1150],
    ];

    private const array STATUSES = ['pending', 'paid', 'shipped', 'delivered', 'cancelled'];

    /** What can happen to a customer, and how the log tells it. */
    private const array EVENTS = [
        ['customer.updated', 'The email address of %s was changed.'],
        ['customer.blocked', '%s was blocked.'],
        ['customer.updated', 'The billing address of %s was changed.'],
        ['customer.unblocked', '%s was unblocked.'],
        ['customer.updated', '%s was moved to another group.'],
    ];

    public function __construct(private Database $database) {}

    public function write(): void
    {
        $this->users();
        $this->groups();
        $this->customers();
        $this->orders();
        $this->events();
    }

    private function users(): void
    {
        $people = [
            ['Ana Souza', 'ana@example.com', ['*']],
            ['Rui Lima', 'rui@example.com', ['customers.read', 'orders.read', 'groups.read', 'events.read']],
        ];

        foreach ($people as [$name, $email, $scopes]) {
            $this->database->write(
                'INSERT INTO users (name, email, password_hash, scopes) VALUES (:name, :email, :hash, :scopes)',
                [
                    'name' => $name,
                    'email' => $email,
                    'hash' => password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
                    'scopes' => json_encode($scopes, JSON_THROW_ON_ERROR),
                ],
            );
        }
    }

    private function groups(): void
    {
        foreach (['Retail', 'Wholesale', 'Workshop'] as $label) {
            $this->database->write('INSERT INTO groups (label) VALUES (:label)', ['label' => $label]);
        }
    }

    private function customers(): void
    {
        for ($index = 0; $index < 64; $index++) {
            $first = self::FIRST_NAMES[$index % 16];
            $last = self::LAST_NAMES[intdiv($index, 16) * 2 + $index % 2];
            $group = $index % 4 === 3 ? null : $index % 3 + 1;

            $this->database->write(
                'INSERT INTO customers (name, email, blocked, zip_code, street, city, group_id, created_at)
                 VALUES (:name, :email, :blocked, :zip_code, :street, :city, :group_id, :created_at)',
                [
                    'name' => "{$first} {$last}",
                    'email' => strtolower("{$first}.{$last}").'@example.com',
                    'blocked' => $index % 9 === 8 ? 1 : 0,
                    'zip_code' => sprintf('%04d-%03d', 1000 + $index * 37, 100 + $index * 7),
                    'street' => (10 + $index * 3).' '.self::STREETS[$index % 5],
                    'city' => self::CITIES[$index % 8],
                    'group_id' => $group,
                    'created_at' => $this->moment($index * 5, $index),
                ],
            );
        }
    }

    private function orders(): void
    {
        for ($index = 0; $index < 150; $index++) {
            $lines = [];
            $total = 0;

            for ($line = 0; $line <= $index % 3; $line++) {
                [$product, $price] = self::PRODUCTS[($index + $line * 2) % 7];
                $quantity = ($index + $line) % 4 + 1;
                $lines[] = [$product, $quantity, $price];
                $total += $quantity * $price;
            }

            $order = $this->database->write(
                'INSERT INTO orders (number, customer_id, status, total_cents, placed_at)
                 VALUES (:number, :customer_id, :status, :total_cents, :placed_at)',
                [
                    'number' => sprintf('2026-%04d', $index + 1),
                    'customer_id' => $index * 7 % 64 + 1,
                    'status' => self::STATUSES[$index % 5],
                    'total_cents' => $total,
                    'placed_at' => $this->moment(30 + $index * 2, $index * 3),
                ],
            );

            foreach ($lines as [$product, $quantity, $price]) {
                $this->database->write(
                    'INSERT INTO order_items (order_id, product, quantity, unit_price_cents)
                     VALUES (:order_id, :product, :quantity, :price)',
                    ['order_id' => $order, 'product' => $product, 'quantity' => $quantity, 'price' => $price],
                );
            }
        }
    }

    /** The log starts with every customer being created, and goes on with what happened to them. */
    private function events(): void
    {
        $names = [];

        foreach ($this->database->all('SELECT id, name FROM customers ORDER BY id') as $customer) {
            $names[$customer->integer('id')] = $customer->string('name');
        }

        for ($index = 0; $index < 180; $index++) {
            $customer = $index < 64 ? $index + 1 : $index * 11 % 64 + 1;
            [$kind, $sentence] = $index < 64 ? ['customer.created', '%s was created.'] : self::EVENTS[$index % 5];

            $this->database->write(
                'INSERT INTO events (kind, description, customer_id, happened_at) VALUES (:kind, :description, :customer_id, :happened_at)',
                [
                    'kind' => $kind,
                    'description' => sprintf($sentence, $names[$customer] ?? ''),
                    'customer_id' => $customer,
                    'happened_at' => $index < 64 ? $this->moment($index * 5, $index) : $this->moment(320 + intdiv($index - 64, 3), ($index - 64) % 3 * 3),
                ],
            );
        }
    }

    /** A fixed moment of 2026, so many days and hours after its first day. */
    private function moment(int $days, int $hours): string
    {
        return gmdate('Y-m-d\TH:i:s\Z', 1767258000 + $days * 86400 + ($hours % 9) * 3600);
    }
}
