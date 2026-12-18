<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function apiUrl(string $path = ''): string
    {
        return 'http://api.'.config('app.domain').'/'.ltrim($path, '/');
    }
}
