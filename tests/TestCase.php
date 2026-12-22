<?php

namespace Tests;

use App\Modules\Ai\Drivers\Fake;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use Tests\Support\Contract;

abstract class TestCase extends BaseTestCase
{
    /** @var list<string> */
    private array $accepted = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        // No test may reach geckox.net or an AI provider.
        Http::preventStrayRequests();
        Storage::fake('local');
        $this->watchRules();
        Fake::$next = Fake::$calls = [];
    }

    /** Every request starts clean, as on the host: no company, settings or controller left from the one before. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $this->app->forgetScopedInstances();
        foreach (Route::getRoutes() as $route) {
            $route->flushController();
        }

        $this->accepted = [];
        $response = parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        $route = $this->app['router']->current();
        if ($route !== null && str_contains($route->uri(), 'api/v1/') && ! $response->baseResponse->isRedirection()) {
            Contract::check(strtolower($method), Str::after($route->uri(), 'api/v1/'), $response->baseResponse, array_values(array_unique($this->accepted)));
        }

        return $response;
    }

    /** Remembers the names of the fields that a request was checked for. */
    private function watchRules(): void
    {
        $this->app['validator']->resolver(function ($translator, $data, $rules, $messages, $attributes): Validator {
            if ($data === request()->all()) {
                array_push($this->accepted, ...array_map(fn (string $name): string => Str::before($name, '.'), array_keys($rules)));
            }

            return new Validator($translator, $data, $rules, $messages, $attributes);
        });
    }
}
