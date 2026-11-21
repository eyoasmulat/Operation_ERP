<?php

namespace Tests;

use App\Models\Status;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Status::flushCache();
    }
}
