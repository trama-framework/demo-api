<?php

declare(strict_types=1);

namespace DemoApi;

/**
 * A list as the protocol asks for it: filtered, sorted and cut in pages by
 * order_by, order_dir, page and page_size.
 */
final readonly class Listing
{
    private const int DEFAULT_PAGE_SIZE = 25;

    private const int LARGEST_PAGE_SIZE = 100;

    public function __construct(private Database $database) {}

    /**
     * @param  string  $from  The tables, with their joins.
     * @param  list<string>  $conditions  Each one a piece of SQL, joined by AND.
     * @param  array<string, scalar|null>  $parameters
     * @param  array<string, string>  $sortable  The name in the address => the column.
     * @param  string  $defaultOrder  The order when the request names none.
     * @return array{rows: list<Row>, pagination: array{total: int, page: int, page_size: int, total_pages: int}}
     */
    public function page(
        string $select,
        string $from,
        array $conditions,
        array $parameters,
        array $sortable,
        string $defaultOrder,
        Request $request,
    ): array {
        $where = $conditions === [] ? '' : 'WHERE '.implode(' AND ', $conditions);

        $total = $this->database->one("SELECT COUNT(*) AS total FROM {$from} {$where}", $parameters)?->integer('total') ?? 0;

        $size = min(self::LARGEST_PAGE_SIZE, max(1, (int) ($request->query('page_size') ?? self::DEFAULT_PAGE_SIZE)));
        $page = max(1, (int) ($request->query('page') ?? 1));

        $rows = $this->database->all(
            "SELECT {$select} FROM {$from} {$where} ORDER BY {$this->order($sortable, $defaultOrder, $request)} LIMIT :limit OFFSET :offset",
            [...$parameters, 'limit' => $size, 'offset' => ($page - 1) * $size],
        );

        return [
            'rows' => $rows,
            'pagination' => [
                'total' => $total,
                'page' => $page,
                'page_size' => $size,
                'total_pages' => (int) ceil($total / $size),
            ],
        ];
    }

    /**
     * @param  array<string, string>  $sortable
     */
    private function order(array $sortable, string $defaultOrder, Request $request): string
    {
        $by = $request->query('order_by');

        if ($by === null || $by === '') {
            return $defaultOrder;
        }

        if (! isset($sortable[$by])) {
            throw new ApiError(400, "This list cannot be sorted by [{$by}]. It can be sorted by: ".implode(', ', array_keys($sortable)).'.');
        }

        $direction = strtolower($request->query('order_dir') ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

        // The id breaks a tie, so two pages never show the same record.
        return "{$sortable[$by]} {$direction}, {$defaultOrder}";
    }
}
