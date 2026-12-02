<?php

declare(strict_types=1);

namespace DemoApi;

use PDO;

/** The SQLite database of the API. It is created again, with its data, by reset(). */
final readonly class Database
{
    private function __construct(private PDO $pdo) {}

    /**
     * Opens the database at a path, creating it with its data when it is new.
     * ":memory:" gives a database that lives as long as this object.
     */
    public static function open(string $path): self
    {
        $isNew = $path === ':memory:' || ! is_file($path);

        $pdo = new PDO('sqlite:'.$path);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');

        $database = new self($pdo);

        if ($isNew) {
            $database->reset();
        }

        return $database;
    }

    /** Throws everything away and writes the starting data again. */
    public function reset(): void
    {
        $this->pdo->beginTransaction();

        foreach (Schema::statements() as $statement) {
            $this->pdo->exec($statement);
        }

        (new Seed($this))->write();

        $this->pdo->commit();
    }

    /**
     * @param  array<string, scalar|null>  $parameters
     * @return list<Row>
     */
    public function all(string $sql, array $parameters = []): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->execute($parameters);

        $rows = [];

        /** @var array<string, mixed> $columns */
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $columns) {
            $rows[] = new Row($columns);
        }

        return $rows;
    }

    /**
     * @param  array<string, scalar|null>  $parameters
     */
    public function one(string $sql, array $parameters = []): ?Row
    {
        return $this->all($sql, $parameters)[0] ?? null;
    }

    /**
     * Runs a statement that writes, and answers the id of the row it inserted.
     *
     * @param  array<string, scalar|null>  $parameters
     */
    public function write(string $sql, array $parameters = []): string
    {
        $this->pdo->prepare($sql)->execute($parameters);

        return (string) $this->pdo->lastInsertId();
    }
}
