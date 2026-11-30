<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function postJson(
        $uri,
        array $data = [],
        array $headers = [],
        $options = 0
    ): TestResponse {
        $headers += [
            'Idempotency-Key' => (string) Str::uuid(),
        ];

        return parent::postJson($uri, $data, $headers, $options);
    }
}
