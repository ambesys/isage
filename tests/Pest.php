<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/Helpers.php';

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->seed()) // essential reference data (roles, types, staff permissions)
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit', 'Arch');

// MySQL-only; commits real data, so no RefreshDatabase (see tests/Concurrency).
pest()->extend(TestCase::class)->in('Concurrency');
