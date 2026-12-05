<?php

declare(strict_types=1);

namespace DemoApi;

final readonly class Schema
{
    /**
     * @return list<string>
     */
    public static function statements(): array
    {
        return [
            'DROP TABLE IF EXISTS events',
            'DROP TABLE IF EXISTS order_items',
            'DROP TABLE IF EXISTS orders',
            'DROP TABLE IF EXISTS customers',
            'DROP TABLE IF EXISTS groups',
            'DROP TABLE IF EXISTS sessions',
            'DROP TABLE IF EXISTS users',

            'CREATE TABLE users (
                id INTEGER PRIMARY KEY,
                name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                scopes TEXT NOT NULL
            )',

            'CREATE TABLE sessions (
                token TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users (id),
                expires_at INTEGER NOT NULL
            )',

            'CREATE TABLE groups (
                id INTEGER PRIMARY KEY,
                label TEXT NOT NULL
            )',

            'CREATE TABLE customers (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                blocked INTEGER NOT NULL DEFAULT 0,
                zip_code TEXT NOT NULL DEFAULT \'\',
                street TEXT NOT NULL DEFAULT \'\',
                city TEXT NOT NULL DEFAULT \'\',
                group_id INTEGER REFERENCES groups (id),
                version INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL
            )',

            'CREATE TABLE orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                number TEXT NOT NULL UNIQUE,
                customer_id INTEGER NOT NULL REFERENCES customers (id),
                status TEXT NOT NULL,
                total_cents INTEGER NOT NULL,
                placed_at TEXT NOT NULL,
                version INTEGER NOT NULL DEFAULT 1
            )',

            'CREATE TABLE order_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL REFERENCES orders (id) ON DELETE CASCADE,
                product TEXT NOT NULL,
                quantity INTEGER NOT NULL,
                unit_price_cents INTEGER NOT NULL
            )',

            'CREATE TABLE events (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kind TEXT NOT NULL,
                description TEXT NOT NULL,
                customer_id INTEGER NOT NULL REFERENCES customers (id),
                happened_at TEXT NOT NULL
            )',
        ];
    }
}
