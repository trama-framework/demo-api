# One command per task. Everything runs in Docker.
.PHONY: install check format api down

PHP = docker compose run --rm php

install:
	docker compose build php
	$(PHP) composer install --no-interaction

# Formatting, static analysis and tests.
check:
	$(PHP) composer check

format:
	$(PHP) composer format

# The API, on http://127.0.0.1:4324, with its starting data.
api:
	docker compose up --build api

down:
	docker compose down
