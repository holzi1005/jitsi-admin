<?php

namespace App\Tests\API\V2;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Compares every response of the tests with docs/api/v2/openapi.json. Fields that are not described are an error.
 */
final class OpenApiContract
{
    public const string FILE = __DIR__ . '/../../../docs/api/v2/openapi.json';
    private const string ID  = 'https://example.org/openapi.json';

    private static ?object $document     = null;
    private static ?Validator $validator = null;

    public static function assertDescribed(Request $request, Response $response): void
    {
        $status = (string)$response->getStatusCode();
        $body   = (string)$response->getContent();
        if ($status === '204') {
            Assert::assertSame('', $body);
            return;
        }

        $schema = 'ProblemView';
        if ((int)$status < 400) {
            $path      = self::getPath((string)$request->attributes->get('_route'), $request->getPathInfo());
            $operation = self::getDocument()->paths->{$path}->{strtolower($request->getMethod())};
            Assert::assertObjectHasProperty($status, $operation->responses, "$path does not describe the status $status");
            $schema = basename($operation->responses->{$status}->content->{'application/json'}->schema->{'$ref'});
        }

        $result = self::getValidator()->validate(json_decode($body), self::ID . '#/components/schemas/' . $schema);
        $error  = $result->error();
        Assert::assertNull($error, $error === null ? '' : $schema . ': ' . json_encode((new ErrorFormatter())->format($error)));
    }

    private static function getPath(string $route, string $address): string
    {
        foreach (array_keys(get_object_vars(self::getDocument()->paths)) as $path) {
            if (preg_match('#^' . preg_replace('#\\\\\{\w+\\\\\}#', '[^/]+', preg_quote($path, '#')) . '$#', $address)) {
                return $path;
            }
        }
        Assert::fail(sprintf('The route %s is not described.', $route));
    }

    private static function getDocument(): object
    {
        if (self::$document === null) {
            self::$document = json_decode((string)file_get_contents(self::FILE), false, 512, JSON_THROW_ON_ERROR);
            foreach (get_object_vars(self::$document->components->schemas) as $schema) {
                if (($schema->type ?? null) === 'object') {
                    $schema->additionalProperties = false;
                }
            }
        }

        return self::$document;
    }

    private static function getValidator(): Validator
    {
        if (self::$validator === null) {
            self::$validator = new Validator();
            self::$validator->resolver()?->registerRaw(self::getDocument(), self::ID);
        }

        return self::$validator;
    }
}
