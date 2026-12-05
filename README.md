# Trama demo API

A small API that follows the data protocol of [Trama](https://trama-framework.github.io). It exists so that a panel has something real to talk to: the demo application of the framework runs against it, and so can a new project on its first day.

It is plain PHP over SQLite, with no framework. It filters, sorts, paginates, writes, validates and denies for real, and it starts from the same data every time.

## Run it

```sh
docker run --rm -p 4324:4324 ghcr.io/trama-framework/demo-api
```

The API answers on http://127.0.0.1:4324 and its description is at http://127.0.0.1:4324/openapi.yaml.

To work on it instead, clone this repository and run `make api`.

## Who can sign in

| Email | Password | Scopes | For |
|---|---|---|---|
| `ana@example.com` | `trama-demo` | `*` | Everything |
| `rui@example.com` | `trama-demo` | `customers.read`, `orders.read`, `groups.read`, `events.read` | Seeing what a `403` looks like |

```sh
curl -X POST http://127.0.0.1:4324/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email": "ana@example.com", "password": "trama-demo"}'
```

The answer has a `token`. It goes in the `Authorization` header of every other call:

```sh
curl 'http://127.0.0.1:4324/customers?name=ada&order_by=name&page_size=5' -H 'Authorization: Bearer <token>'
```

## What it has

| Call | Does | Scope |
|---|---|---|
| `POST /auth/login` | Signs in with email and password | None |
| `GET /auth/me` | Confirms the token and says who the person is | Signed in |
| `POST /auth/refresh` | Gives a new token. The old one stops working | Signed in |
| `POST /auth/logout` | Ends the session | Signed in |
| `GET /customers` | 64 customers. Filters: `name`, `email`, `city`, `blocked`, `group`. Sorts by `name`, `email`, `city`, `created_at` | `customers.read` |
| `POST /customers` | Creates a customer | `customers.write` |
| `GET /customers/{id}` | One customer | `customers.read` |
| `PUT /customers/{id}` | Changes what the body carries | `customers.write` |
| `DELETE /customers/{id}` | Deletes a customer that has no orders | `customers.delete` |
| `POST /customers/{id}/block`, `/unblock` | Business operations | `customers.write` |
| `GET /orders` | 150 orders. Filters: `number`, `status`, `customer`, `placed_from`, `placed_to`. Sorts by `number`, `status`, `total`, `placed_at` | `orders.read` |
| `GET /orders/{id}` | One order | `orders.read` |
| `PUT /orders/{id}` | Changes the status. A cancelled order cannot be opened again | `orders.write` |
| `GET /orders/{id}/items`, `/items/{item}` | The items of an order, never cut in pages | `orders.read` |
| `GET /groups` | The three groups of customers, never cut in pages | `groups.read` |
| `GET /events` | 180 events: what happened to customers, newest first. Paginated by cursor, with `page_size` and `cursor`. No filters and no sorting | `events.read` |
| `POST /_demo/reset` | Puts every record back to the starting data and ends every session. For tests | None |

## The protocol, in short

| Subject | Rule |
|---|---|
| A record | A flat object. `id` is a string. `_meta` is the only reserved key: `version`, and `can` with what the person may do |
| A reference | Read as `{"id", "label"}`, written as the id: `"group": "3"` |
| A list | `items`, and `_meta.pagination` with `total`, `page`, `page_size`, `total_pages` when it has pages |
| List parameters | `order_by`, `order_dir`, `page`, `page_size`. Any other name is a filter. An unknown filter is ignored |
| A list by cursor | `_meta.pagination` with `next_cursor`, `previous_cursor` and `page_size`, and no total. A request with no `cursor` answers the first page, whatever else it sends: a `page` is ignored. Any other page is asked for with the `cursor` the list gave, as it came. `next_cursor` is null on the last page, `previous_cursor` on the first |
| A write | `POST` answers `201`, `PUT` answers `200`, both with the whole record. `DELETE` answers `204` |
| Conflict | Send `If-Match` with the `_meta.version` that was read. If the record changed, the answer is `409` |
| An error | A problem of RFC 9457, as `application/problem+json`: `type`, `title`, `status`, and `detail` with a message ready to be shown. A `422` adds `errors`, a list of messages for each name, nested names with a dot |
| Status codes | `401` no valid session, `403` not allowed, `404` not found, `409` conflict, `422` not valid |
| Money | Text with two decimals, `"129.90"` |

Permissions are enforced here. `_meta.can` and the scopes of a session are only information for a screen to decide what to show.

## Settings

| Variable | Default | Meaning |
|---|---|---|
| `SESSION_LIFETIME` | `3600` | How many seconds a token is good for. A small number is the way to see a session expire |
| `DATABASE_PATH` | `/tmp/demo.sqlite` | Where the SQLite file is written. It is created again when the container starts |

```sh
docker run --rm -p 4324:4324 -e SESSION_LIFETIME=30 ghcr.io/trama-framework/demo-api
```

## Working on it

Everything runs in Docker.

| Command | Does |
|---|---|
| `make install` | Builds the image and installs the dependencies |
| `make check` | Formatting, static analysis and tests |
| `make api` | The API on http://127.0.0.1:4324 |

| File | Content |
|---|---|
| `openapi.yaml` | The description of the API. Every answer in the tests is checked against it |
| `src/App.php` | The addresses and the scope each one needs |
| `src/Customers.php`, `src/Orders.php`, `src/Events.php` | The resources |
| `src/Seed.php` | The starting data. Nothing in it is random |
| `src/Schema.php` | The tables |

## Versions

A version is a tag like `v0.1.0` on `main`. Pushing the tag runs the check and publishes the image `ghcr.io/trama-framework/demo-api` with that version and as `latest`.

The number follows the framework this API serves: the middle one is the version of the framework being worked on, and the last one counts the publications made while it is. While the framework works on `0.2.0`, this API is `0.2.1`, `0.2.2` and so on.

## License

MIT. See [LICENSE.md](LICENSE.md).
