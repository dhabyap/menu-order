<?php

namespace Tests;

use App\Models\Admin;
use App\Models\Store;
use App\Support\CurrentStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    /**
     * The migrations create store 1 ("toko"). Fixtures belong to it unless a
     * test says otherwise.
     */
    protected function setUp(): void
    {
        parent::setUp();

        if (in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            CurrentStore::set(Store::find(1));
        }
    }

    protected function admin(int $storeId = 1, string $email = 'pengelola@example.test'): Admin
    {
        return Admin::firstOrCreate(['email' => $email], ['store_id' => $storeId, 'password' => 'rahasia-sekali']);
    }

    protected function platformAdmin(): Admin
    {
        return Admin::firstOrCreate(['email' => 'platform@example.test'], ['is_platform' => true, 'password' => 'rahasia-sekali']);
    }
}
