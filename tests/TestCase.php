<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        if ($app['config']->get('database.default') !== 'sqlite' ||
            $app['config']->get('database.connections.sqlite.database') !== ':memory:' ||
            $app['config']->get('database.connections.sqlite.url')) {
            throw new RuntimeException('Testing aborted: database harus SQLite :memory:. Jalankan php artisan config:clear dan cek phpunit.xml.');
        }

        return $app;
    }
}
