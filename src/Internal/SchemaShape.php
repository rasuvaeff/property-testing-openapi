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
    /** What may stand beside a union without saying anything about the value. */
    private const array BESIDE_A_UNION = ['title', 'description', 'default', 'example', 'examples', 'deprecated', '$comment', '$defs', 'nullable'];

    /**
     * `anyOf: [X, {type: "null"}]` as `X`: the 3.1 spelling of "may be left
     * out", which says nothing about the shape until the `null` is gone. A
     * union of several other branches only loses the `null` one. An object is
     * left as it is: the contract reads one behind a union as a single value.
     *
     * @param Schema $schema
     * @return Schema
     */
    public static function withoutNullBranch(array $schema): array
    {
        foreach (['anyOf', 'oneOf'] as $keyword) {
            /** @var array<array-key, mixed>|null $branches */
            $branches = $schema[$keyword] ?? null;
            if (!is_array($branches) || !array_is_list($branches)) {
                continue;
            }
            $kept = array_values(array_filter($branches, static fn(mixed $branch): bool => !self::isNull($branch)));
            if ($kept === [] || count($kept) === count($branches)) {
                continue;
            }
            $beside = array_diff_key($schema, [$keyword => true]);
            if (count($kept) > 1 || !is_array($kept[0]) || array_diff_key($beside, array_flip(self::BESIDE_A_UNION)) !== []) {
                $schema[$keyword] = $kept;

                continue;
            }
            /** @var Schema $only */
            $only = $kept[0];
            $merged = self::withoutNullBranch(array_merge($beside, $only));

            return self::isObject($merged) ? $schema : $merged;
        }

        return $schema;
    }

    /**
     * A list or an object that may be `null`, without the `null`: a form and
     * a multipart body write its members, and have no way to write a `null`
     * in their place. Any other schema is returned as it is.
     *
     * @param Schema $schema
     * @return Schema
     */
    public static function container(array $schema): array
    {
        $container = self::withoutNullBranch($schema);
        if (!self::isArray($container) && !self::isObject($container)) {
            return $schema;
        }
        unset($container['nullable']);
        if (is_array($container['type'] ?? null)) {
            /** @var array<array-key, mixed> $types */
            $types = $container['type'];
            $container['type'] = array_values(array_filter($types, static fn(mixed $type): bool => $type !== 'null'));
        }

        return $container;
    }

    /**
     * The schema without the lists and the objects of its union, where the
     * wire form is chosen by the schema and would not fit them; `null` when
     * the union has nothing else.
     *
     * @param Schema $schema
     * @return null|Schema
     */
    public static function scalarBranches(array $schema): ?array
    {
        foreach (['anyOf', 'oneOf'] as $keyword) {
            $branches = CaseMaps::arrayOf($schema[$keyword] ?? null);
            $scalar = array_values(array_filter(
                $branches,
                static fn(mixed $branch): bool => !SchemaBranches::isSchema($branch) || (!self::isArray($branch) && !self::isObject($branch)),
            ));
            if (count($scalar) === count($branches)) {
                continue;
            }
            if ($scalar === []) {
                return null;
            }
            $schema[$keyword] = $scalar;
        }

        return $schema;
    }

    private static function isNull(mixed $branch): bool
    {
        return is_array($branch) && (
            in_array($branch['type'] ?? null, ['null', ['null']], strict: true)
            || (array_key_exists('const', $branch) && $branch['const'] === null)
            || ($branch['enum'] ?? null) === [null]
        );
    }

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
