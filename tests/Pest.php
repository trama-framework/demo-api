<?php

declare(strict_types=1);

use DemoApi\Tests\Api;

/*
 * Every test talks to a new API with the starting data, in memory. Every
 * answer it gets is checked against openapi.yaml before the test sees it.
 */

function api(int $sessionLifetime = 3600): Api
{
    return new Api($sessionLifetime);
}
