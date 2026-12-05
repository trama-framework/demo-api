<?php

declare(strict_types=1);

namespace DemoApi;

/**
 * What happened to customers, newest first. A log grows at its head and is
 * never counted, so this list is paginated by cursor: it says where the next
 * and the previous pages are, and nothing about how many there are.
 */
final readonly class Events
{
    private const int DEFAULT_PAGE_SIZE = 25;

    private const int LARGEST_PAGE_SIZE = 100;

    private const string SELECT = 'SELECT events.*, customers.name AS customer_name FROM events JOIN customers ON customers.id = events.customer_id';

    public function __construct(private Database $database) {}

    public function list(Request $request): Response
    {
        $by = $request->query('order_by');

        if ($by !== null && $by !== '') {
            throw new ApiError(400, "This list cannot be sorted by [{$by}]. It is always in the order things happened, newest first.");
        }

        $size = min(self::LARGEST_PAGE_SIZE, max(1, (int) ($request->query('page_size') ?? self::DEFAULT_PAGE_SIZE)));
        $rows = $this->rows($this->position($request->query('cursor')), $size);

        return Response::json([
            'items' => array_map($this->record(...), $rows),
            '_meta' => [
                'pagination' => [
                    'next_cursor' => $rows !== [] && $this->exists('<', $rows[count($rows) - 1]) ? $this->cursor('older', $rows[count($rows) - 1]) : null,
                    'previous_cursor' => $rows !== [] && $this->exists('>', $rows[0]) ? $this->cursor('newer', $rows[0]) : null,
                    'page_size' => $size,
                ],
            ],
        ]);
    }

    /**
     * The page a position points to, newest first. The page of what is newer
     * than an event is read from that event upwards, and then turned.
     *
     * @param  ?array{side: 'older'|'newer', id: int}  $position
     * @return list<Row>
     */
    private function rows(?array $position, int $size): array
    {
        if ($position === null) {
            return $this->database->all(self::SELECT.' ORDER BY events.id DESC LIMIT :limit', ['limit' => $size]);
        }

        if ($position['side'] === 'older') {
            return $this->database->all(
                self::SELECT.' WHERE events.id < :id ORDER BY events.id DESC LIMIT :limit',
                ['id' => $position['id'], 'limit' => $size],
            );
        }

        return array_reverse($this->database->all(
            self::SELECT.' WHERE events.id > :id ORDER BY events.id ASC LIMIT :limit',
            ['id' => $position['id'], 'limit' => $size],
        ));
    }

    /**
     * What a cursor says: the events older, or newer, than one event. A cursor
     * is text only this API understands, and one it did not give is refused.
     *
     * @return ?array{side: 'older'|'newer', id: int}
     */
    private function position(?string $cursor): ?array
    {
        if ($cursor === null || $cursor === '') {
            return null;
        }

        $decoded = base64_decode(strtr($cursor, '-_', '+/'), true);
        $position = $decoded === false ? null : json_decode($decoded, true);

        if (! is_array($position) || ! in_array($position['side'] ?? null, ['older', 'newer'], true) || ! is_int($position['id'] ?? null)) {
            throw new ApiError(400, 'This cursor is not one this list gave. Ask for the list without a cursor to start from its first page.');
        }

        return ['side' => $position['side'], 'id' => $position['id']];
    }

    /**
     * @param  'older'|'newer'  $side
     */
    private function cursor(string $side, Row $event): string
    {
        return rtrim(strtr(base64_encode(json_encode(['side' => $side, 'id' => $event->integer('id')], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /**
     * Whether there is an event before or after this one.
     *
     * @param  '<'|'>'  $operator
     */
    private function exists(string $operator, Row $event): bool
    {
        return $this->database->one("SELECT id FROM events WHERE id {$operator} :id LIMIT 1", ['id' => $event->integer('id')]) !== null;
    }

    /**
     * @return array<string, mixed>
     */
    private function record(Row $row): array
    {
        return [
            'id' => $row->string('id'),
            'kind' => $row->string('kind'),
            'description' => $row->string('description'),
            'customer' => ['id' => $row->string('customer_id'), 'label' => $row->string('customer_name')],
            'happened_at' => $row->string('happened_at'),
        ];
    }
}
