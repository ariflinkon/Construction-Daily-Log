<?php

namespace Tests\Support;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Yaml\Yaml;

/** Holds every API answer of every test against docs/openapi.yaml, and the fields that the code accepts against the documented ones. */
final class Contract
{
    private const ID = 'https://geckox.net/construction-management/openapi';

    /** @var array<string, mixed>|null */
    private static ?array $document = null;

    private static ?Validator $validator = null;

    /** @return array<string, mixed> */
    public static function document(): array
    {
        return self::$document ??= Yaml::parseFile(dirname(__DIR__, 2).'/docs/openapi.yaml');
    }

    /**
     * @param  string  $path  as in the route, for example "logs/{log}"
     * @param  list<string>  $accepted  the fields the code looked at
     */
    public static function check(string $method, string $path, Response $response, array $accepted): void
    {
        $operation = self::document()['paths']["/$path"][$method] ?? null;
        $name = strtoupper($method)." /$path";
        Assert::assertNotNull($operation, "$name is not in docs/openapi.yaml.");
        $status = (string) $response->getStatusCode();
        $error = $response->getStatusCode() >= 400;
        Assert::assertTrue($error || isset($operation['responses'][$status]), "$name answered $status, which docs/openapi.yaml does not have.");
        $body = array_keys($operation['requestBody']['content']['application/json']['schema']['properties'] ?? $operation['requestBody']['content']['multipart/form-data']['schema']['properties'] ?? []);
        $query = array_column(array_filter($operation['parameters'] ?? [], fn (array $one): bool => ($one['in'] ?? '') === 'query'), 'name');
        Assert::assertSame([], array_values(array_diff($accepted, $body, $query)), "$name accepts fields that docs/openapi.yaml does not have.");
        // An answer that is repeated for the same key was not worked out again.
        if (! $error && ! $response->headers->has('Idempotency-Replayed')) {
            Assert::assertSame([], array_values(array_diff($body, $accepted)), "$name does not know fields that docs/openapi.yaml has.");
        }
        $content = $error ? null : $operation['responses'][$status]['content'];
        if ($content !== null && ! isset($content['application/json'])) {
            Assert::assertArrayHasKey(explode(';', (string) $response->headers->get('Content-Type'))[0], $content, "$name sent another kind of file.");

            return;
        }
        $pointer = $error ? '/components/schemas/Error' : '/paths/'.str_replace(['~', '/', '{', '}'], ['~0', '~1', '%7B', '%7D'], "/$path")."/$method/responses/$status/content/application~1json/schema";
        $result = self::validator()->validate(json_decode((string) $response->getContent()), self::ID.'#'.$pointer);
        Assert::assertTrue($result->isValid(), "$name differs from docs/openapi.yaml: ".($result->isValid() ? '' : json_encode((new ErrorFormatter)->format($result->error()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
        if ($error) {
            $code = json_decode((string) $response->getContent())->error->code;
            Assert::assertSame(self::document()['components']['schemas']['Error']['x-status'][$code], $response->getStatusCode(), "$name gave $code with another status.");
        }
    }

    private static function validator(): Validator
    {
        if (self::$validator === null) {
            self::$validator = new Validator;
            self::$validator->resolver()->registerRaw(json_decode((string) json_encode(self::document())), self::ID);
        }

        return self::$validator;
    }
}
