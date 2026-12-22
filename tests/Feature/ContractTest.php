<?php

use App\Support\ApiException;
use Illuminate\Support\Facades\Route;
use Tests\Support\Contract;

/* Every answer in every other test is also held against docs/openapi.yaml: see tests/TestCase.php. */

test('docs/openapi.yaml has exactly the addresses of the API', function () {
    $routes = [];
    foreach (Route::getRoutes() as $route) {
        if (str_contains($route->uri(), 'api/v1/')) {
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes[] = $method.' /'.Str::after($route->uri(), 'api/v1/');
            }
        }
    }
    $documented = [];
    $ids = [];
    foreach (Contract::document()['paths'] as $path => $operations) {
        foreach ($operations as $method => $operation) {
            $documented[] = strtoupper($method).' '.$path;
            $ids[] = $operation['operationId'];
        }
    }
    sort($routes);
    sort($documented);
    expect($documented)->toBe($routes)->and($ids)->toBe(array_values(array_unique($ids)));
});

test('docs/openapi.yaml has exactly the error codes, and each has a text in both languages', function () {
    $error = Contract::document()['components']['schemas']['Error'];
    expect($error['x-status'])->toBe(ApiException::CODES)->and($error['properties']['error']['properties']['code']['enum'])->toBe(array_keys(ApiException::CODES));
    foreach (['bn', 'en'] as $locale) {
        expect(array_keys(__('errors', [], $locale)))->toEqualCanonicalizing(array_keys(ApiException::CODES));
    }
});

test('a create request needs an idempotency key exactly where the document says so', function () {
    foreach (Route::getRoutes() as $route) {
        if (str_contains($route->uri(), 'api/v1/')) {
            $method = strtolower($route->methods()[0]);
            $path = '/'.Str::after($route->uri(), 'api/v1/');
            $documented = in_array(['$ref' => '#/components/parameters/IdempotencyKey'], Contract::document()['paths'][$path][$method]['parameters'] ?? [], true);
            expect(in_array('idempotent', $route->gatherMiddleware(), true))->toBe($documented, "$method $path");
        }
    }
});
