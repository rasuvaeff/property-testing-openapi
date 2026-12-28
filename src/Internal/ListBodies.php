<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * Which bodies OAS 3.2 reads as a list of items, and the one schema of that
 * list: `schema` describes it whole, `itemSchema` every item of it.
 *
 * @internal
 *
 * @psalm-import-type Schema from SchemaShape
 */
final readonly class ListBodies
{
    /**
     * Whether the media type is a sequence of values written one after
     * another. A string schema alone describes the text of such a body, which
     * then is a {@see RawBodies} one.
     *
     * @param array<array-key, mixed> $definition the Media Type Object
     */
    public static function isSequence(string $mediaType, array $definition, SchemaDialect $dialect): bool
    {
        return self::isSequential($mediaType, $dialect) && !self::isText($definition);
    }

    /** @param array<array-key, mixed> $definition the Media Type Object */
    public static function isSequenceText(string $mediaType, array $definition, SchemaDialect $dialect): bool
    {
        return self::isSequential($mediaType, $dialect) && self::isText($definition);
    }

    /**
     * Whether the parts of a multipart body are items by position; otherwise
     * they are the members of an object by name.
     *
     * @param array<array-key, mixed> $definition the Media Type Object
     */
    public static function isPositional(string $mediaType, array $definition, SchemaDialect $dialect): bool
    {
        $normalized = MediaType::normalize($mediaType);
        if ($dialect !== SchemaDialect::OpenApi32 || !str_starts_with($normalized, 'multipart/') || in_array($normalized, ['multipart/form-data', 'multipart/*'], strict: true)) {
            return false;
        }
        if (isset($definition['itemSchema'])) {
            return true;
        }
        $schema = $definition['schema'] ?? null;
        if (!is_array($schema) || $schema === []) {
            return isset($definition['prefixEncoding']) || isset($definition['itemEncoding']);
        }
        /** @var Schema $schema */

        return isset($schema['type']) ? SchemaShape::declares($schema, 'array') : isset($schema['items']) || isset($schema['prefixItems']);
    }

    /** Whether the contract reads the items of the body at all. */
    public static function isConstrained(array $definition): bool
    {
        return isset($definition['itemSchema']) || (is_array($definition['schema'] ?? null) && $definition['schema'] !== []);
    }

    /**
     * The schema of the whole list.
     *
     * @param array<array-key, mixed> $definition the Media Type Object
     * @return Schema
     */
    public static function schema(array $definition): array
    {
        /** @var bool|array<array-key, mixed> $declared */
        $declared = $definition['schema'] ?? true;
        /** @var bool|array<array-key, mixed> $item */
        $item = $definition['itemSchema'] ?? true;
        if ($declared === false) {
            throw UnsupportedGeneration::forSchema('the false schema admits no value');
        }
        $list = $declared === true ? [] : CaseMaps::schemaObject($declared, 'Media type schema must be an object');
        if (isset($list['type']) && !SchemaShape::declares($list, 'array')) {
            throw UnsupportedGeneration::forSchema('a body read item by item is a list, which its schema does not admit');
        }
        $list['type'] = 'array';
        if ($item === true || $item === []) {
            if (($list['items'] ?? true) === true) {
                $list['items'] = [];
            }

            return $list;
        }
        if (is_array($item)) {
            $item = CaseMaps::schemaObject($item, 'itemSchema must be an object');
            if (isset($item['$defs'])) {
                $list['$defs'] = self::definitions($list['$defs'] ?? [], $item['$defs']);
                unset($item['$defs']);
            }
            unset($item['$schema']);
        }
        if (isset($list['prefixItems'])) {
            $list['prefixItems'] = array_map(static fn(mixed $prefix): mixed => self::both($prefix, $item), CaseMaps::arrayOf($list['prefixItems']));
        }
        /** @psalm-var mixed */
        $list['items'] = self::both($list['items'] ?? true, $item);

        return $list;
    }

    /** @param array<array-key, mixed> $definition */
    private static function isText(array $definition): bool
    {
        return !isset($definition['itemSchema']) && is_array($definition['schema'] ?? null) && ($definition['schema']['type'] ?? null) === 'string';
    }

    private static function isSequential(string $mediaType, SchemaDialect $dialect): bool
    {
        return $dialect === SchemaDialect::OpenApi32 && (SequenceWriter::isJson($mediaType) || SequenceWriter::isEventStream($mediaType));
    }

    private static function both(mixed $one, mixed $other): mixed
    {
        return match (true) {
            $one === false || $other === false => false,
            $one === true || $one === [] => $other,
            default => ['allOf' => [$one, $other]],
        };
    }

    /** @return array<array-key, mixed> */
    private static function definitions(mixed $list, mixed $item): array
    {
        $list = CaseMaps::schemaObject($list, 'Schema $defs must be an object');
        $item = CaseMaps::schemaObject($item, 'Schema $defs must be an object');
        /** @var mixed $schema */
        foreach (array_intersect_key($list, $item) as $name => $schema) {
            if ($schema !== $item[$name]) {
                throw UnsupportedGeneration::forSchema(sprintf('"schema" and "itemSchema" define "%s" differently', $name));
            }
        }

        return $list + $item;
    }
}
