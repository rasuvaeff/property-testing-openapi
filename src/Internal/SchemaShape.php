<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

/**
 * Whether a Schema Object describes an array or an object, by declared type
 * or by the keyword that implies it. Three classes carried this pair
 * verbatim; one place decides it now.
 *
 * It is also where the shape of a Schema Object is named, once, for every
 * compiler section to import (#165): `Schema` is a decoded JSON object,
 * `Subschema` the boolean-or-object form JSON Schema allows wherever a
 * subschema stands (`additionalProperties`, `items`, `not`, `if`, …).
 *
 * @psalm-type Schema = array<string, mixed>
 * @psalm-type Subschema = bool|Schema
 *
 * @internal
 */
final readonly class SchemaShape
{
    /** @param Schema $schema */
    public static function isArray(array $schema): bool
    {
        return self::declares($schema, 'array') || array_key_exists('items', $schema)
            || array_key_exists('prefixItems', $schema) || array_key_exists('contains', $schema);
    }

    /** @param Schema $schema */
    public static function isObject(array $schema): bool
    {
        return self::declares($schema, 'object') || array_key_exists('properties', $schema);
    }

    /**
     * RFC 6570 treats an empty list or map as undefined, so the materializer
     * omits it, and a multipart entity with no parts is not one: a required
     * container has to be generated non-empty.
     *
     * @param Schema $schema
     * @return Schema
     */
    public static function nonEmpty(array $schema): array
    {
        if (self::isArray($schema)) {
            /** @var int|null $minItems */
            $minItems = $schema['minItems'] ?? null;
            $min = is_int($minItems) ? $minItems : 0;

            return array_merge($schema, ['minItems' => max(1, $min)]);
        }
        if (self::isObject($schema)) {
            /** @var int|null $minProperties */
            $minProperties = $schema['minProperties'] ?? null;
            $min = is_int($minProperties) ? $minProperties : 0;

            return array_merge($schema, ['minProperties' => max(1, $min)]);
        }

        return $schema;
    }

    /**
     * At least one member, met by the declared properties where there are
     * any: the floor alone would let the compiler add undeclared members to
     * every draw, which a form body reads back as untyped text.
     *
     * @param Schema $schema
     * @return Schema
     */
    public static function nonEmptyPayload(array $schema): array
    {
        // A required body is never `null` either: an OAS 3.0 `nullable` or
        // a 3.1 `null` member would draw no payload at all.
        unset($schema['nullable']);
        if (isset($schema['type']) && is_array($schema['type'])) {
            /** @var array<array-key, mixed> $types */
            $types = $schema['type'];
            $schema['type'] = array_values(array_filter($types, static fn(mixed $type): bool => $type !== 'null'));
        }
        if (isset($schema['minProperties']) && is_int($schema['minProperties']) && $schema['minProperties'] > 0) {
            return $schema;
        }
        $nonEmpty = self::nonEmpty($schema);
        if (is_array($schema['properties'] ?? null) && $schema['properties'] !== []) {
            $nonEmpty['additionalProperties'] = false;
        }

        return $nonEmpty;
    }

    /**
     * OAS 3.1 spells a type as a union, so membership decides and not
     * identity. Reading only the scalar form made a free-form
     * `type: ['object', 'null']` look like neither an object nor an array: the
     * generator produced a map and the wire conversion then rejected it as a
     * non-scalar.
     *
     * @param array<array-key, mixed> $schema
     */
    public static function declares(array $schema, string $type): bool
    {
        // Read in place rather than through a local: the value is `mixed`, and
        // the annotation that would tell psalm so is one rector removes.
        if (!array_key_exists('type', $schema)) {
            return false;
        }
        if ($schema['type'] === $type) {
            return true;
        }

        return is_array($schema['type']) && in_array($type, $schema['type'], strict: true);
    }
}
