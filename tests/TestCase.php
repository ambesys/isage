<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Certificates, evidence and exports never touch the real private disk in tests.
        Storage::fake('private_documents');

        // Nor do they overwrite the running site's copy of the brand name.
        Storage::fake('offline_brand');
        config(['platform.offline_brand_file' => Storage::disk('offline_brand')->path('brand-name.txt')]);
    }
}
