<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.uploads_root' => storage_path('framework/testing/uploads')]);
        File::deleteDirectory(storage_path('framework/testing/uploads'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('framework/testing/uploads'));

        parent::tearDown();
    }
}
