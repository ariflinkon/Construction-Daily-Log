<?php

namespace Tests;

use App\Modules\Ai\Drivers\Fake;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // No test may reach geckox.net or an AI provider.
        Http::preventStrayRequests();
        Storage::fake('local');
        Fake::$next = Fake::$calls = [];
    }

    /** Every request starts clean, as on the host: no company, settings or controller left from the one before. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app->forgetScopedInstances();
        foreach (Route::getRoutes() as $route) {
            $route->flushController();
        }

        return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
    }
}
