<?php

namespace Tests\Support;

use cebe\openapi\spec\Operation;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

/**
 * The contract's responses, read strictly. Most of its schemas name no required
 * field, so read literally they accept an empty object. Here an object must have
 * every field the contract lists, unless its schema has a `required` list of its
 * own, and may have no other field.
 */
final class StrictContract
{
    /**
     * Any route may answer with these, so the contract names them only here and
     * there. It has no code for a 503: ApiExceptionRenderer calls it `server_error`.
     */
    private const array CODES_OF_EVERY_ROUTE = [426 => 'app_update_required', 429 => 'too_many_requests', 503 => 'server_error'];

    private const array METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    /** @var array<string, mixed>|null */
    private static ?array $contract = null;

    /** @var array<string, array<string, mixed>> */
    private static array $operations = [];

    /** @var array<string, array<string, mixed>|null> */
    private static array $responses = [];

    /**
     * The contract's name of an operation, such as `GET /users/{}`: a route may
     * call its parameters differently.
     */
    public static function operationName(string $method, string $path): string
    {
        return Str::upper($method).' '.preg_replace('/\{[^}]*\}/', '{}', $path);
    }

    /**
     * @return list<string>
     */
    public static function operationNames(): array
    {
        return array_keys(self::operations());
    }

    /**
     * What Spectator checks a response against. A status the contract does not
     * name gives an operation without responses, which refuses everything.
     *
     * @param  list<string>  $optionalFields  Paths such as `data.contract` or `data.*.location_id`.
     */
    public static function operation(string $operationName, int $status, array $optionalFields = []): Operation
    {
        $key = "{$operationName} {$status}";

        if (! array_key_exists($key, self::$responses)) {
            self::$responses[$key] = self::strictResponse($operationName, $status);
        }

        $response = self::$responses[$key];

        if ($response === null) {
            return new Operation(['responses' => []]);
        }

        foreach ($optionalFields as $field) {
            foreach (array_keys($response['content'] ?? []) as $type) {
                $response['content'][$type]['schema'] = self::withOptional($response['content'][$type]['schema'], explode('.', $field));
            }
        }

        return new Operation(['responses' => [(string) $status => $response]]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function strictResponse(string $operationName, int $status): ?array
    {
        $response = self::operations()[$operationName]['responses'][$status] ?? null;

        if ($response === null) {
            $code = self::CODES_OF_EVERY_ROUTE[$status] ?? null;

            return $code === null ? null : ['description' => '', 'content' => ['application/json' => ['schema' => self::strict([
                'type' => 'object',
                'properties' => ['message' => ['type' => 'string'], 'code' => ['type' => 'string', 'enum' => [$code]]],
            ])]]];
        }

        $response = self::resolve($response);
        $strict = ['description' => $response['description'] ?? ''];

        foreach ($response['content'] ?? [] as $type => $media) {
            $strict['content'][$type]['schema'] = self::strict($media['schema']);
        }

        return $strict;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $parents  The references being read, to stop at a schema that contains itself.
     * @return array<string, mixed>
     */
    private static function strict(array $schema, array $parents = []): array
    {
        if (isset($schema['$ref'])) {
            return in_array($schema['$ref'], $parents, true)
                ? []
                : self::strict(self::resolve($schema), [...$parents, $schema['$ref']]);
        }

        // They say nothing about validity, and a field may carry a name like these.
        $schema = array_diff_key($schema, array_flip(['example', 'description', 'discriminator', 'title', 'default']));

        if (isset($schema['allOf'])) {
            $schema = self::merge($schema, $parents);
        } else {
            if (isset($schema['properties'])) {
                $schema['properties'] = array_filter($schema['properties'], fn (array $property): bool => ! ($property['writeOnly'] ?? false));
                $schema['required'] ??= array_map(strval(...), array_keys($schema['properties']));
                $schema['properties'] = array_map(fn (array $property): array => self::strict($property, $parents), $schema['properties']);
                $schema['additionalProperties'] ??= false;
            }

            foreach (['items', 'additionalProperties'] as $key) {
                if (is_array($schema[$key] ?? null)) {
                    $schema[$key] = self::strict($schema[$key], $parents);
                }
            }

            foreach (['oneOf', 'anyOf'] as $key) {
                if (isset($schema[$key])) {
                    $schema[$key] = array_map(fn (array $option): array => self::strict($option, $parents), $schema[$key]);
                }
            }
        }

        if (! ($schema['nullable'] ?? false)) {
            return $schema;
        }

        // Spectator adds "null" to the type only, which an enum still refuses.
        unset($schema['nullable']);

        return ['nullable' => true, 'anyOf' => [$schema]];
    }

    /**
     * Joins the parts of an `allOf`: each part would refuse the fields of the others.
     *
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $parents
     * @return array<string, mixed>
     */
    private static function merge(array $schema, array $parents): array
    {
        $own = array_diff_key($schema, ['allOf' => true, 'nullable' => true]);
        $merged = [];

        foreach ([...$schema['allOf'], $own] as $part) {
            $part = self::strict($part, $parents);
            $part = isset($part['nullable']) ? $part['anyOf'][0] : $part;

            $merged = [
                ...$merged,
                ...$part,
                'properties' => [...$merged['properties'] ?? [], ...$part['properties'] ?? []],
                'required' => array_values(array_unique([...$merged['required'] ?? [], ...$part['required'] ?? []])),
            ];
        }

        if ($merged['properties'] === []) {
            unset($merged['properties'], $merged['required']);
        }

        return isset($schema['nullable']) ? [...$merged, 'nullable' => $schema['nullable']] : $merged;
    }

    /**
     * @param  array<string, mixed>  $schema
     * @param  list<string>  $path
     * @return array<string, mixed>
     */
    private static function withOptional(array $schema, array $path): array
    {
        foreach (['anyOf', 'oneOf'] as $key) {
            if (isset($schema[$key])) {
                $schema[$key] = array_map(fn (array $option): array => self::withOptional($option, $path), $schema[$key]);
            }
        }

        $field = array_shift($path);

        if ($field === '*' && isset($schema['items'])) {
            $schema['items'] = self::withOptional($schema['items'], $path);
        } elseif ($path === [] && isset($schema['required'])) {
            $schema['required'] = array_values(array_diff($schema['required'], [$field]));

            // An empty list is not valid in OpenAPI.
            if ($schema['required'] === []) {
                unset($schema['required']);
            }
        } elseif (isset($schema['properties'][$field])) {
            $schema['properties'][$field] = self::withOptional($schema['properties'][$field], $path);
        }

        return $schema;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<string, mixed>
     */
    private static function resolve(array $node): array
    {
        while (isset($node['$ref'])) {
            $target = self::contract();

            foreach (explode('/', Str::after($node['$ref'], '#/')) as $key) {
                $target = $target[$key];
            }

            $node = $target;
        }

        return $node;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function operations(): array
    {
        if (self::$operations === []) {
            foreach (self::contract()['paths'] as $path => $item) {
                foreach (array_intersect_key($item, array_flip(self::METHODS)) as $method => $operation) {
                    self::$operations[self::operationName($method, $path)] = $operation;
                }
            }
        }

        return self::$operations;
    }

    /**
     * @return array<string, mixed>
     */
    private static function contract(): array
    {
        return self::$contract ??= Yaml::parseFile(dirname(__DIR__, 2).'/docs/openapi.yml');
    }
}
