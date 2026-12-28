<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * The items of a `text/event-stream` body: what the schema of an event has to
 * look like for every value of it to survive the wire, and the block an event
 * is written as.
 *
 * An event has four fields and nothing else. `data` is always there, because
 * a block without it dispatches no event; no field carries a CR, and only
 * `data` may span lines.
 *
 * @internal
 *
 * @psalm-import-type Schema from SchemaShape
 */
final readonly class ServerSentEvents
{
    /** The type each field is read back as. */
    private const array FIELDS = ['event' => 'string', 'id' => 'string', 'retry' => 'integer', 'data' => 'string'];

    private const array BRANCHES = ['allOf', 'anyOf', 'oneOf'];

    /**
     * The schema of an event narrowed to what an event can carry.
     *
     * @param Schema $schema
     * @return Schema
     */
    public static function writable(array $schema): array
    {
        if (isset($schema['type']) && !SchemaShape::declares($schema, 'object')) {
            throw UnsupportedGeneration::forSchema('an item of an event stream is an object');
        }
        $schema['type'] = 'object';
        $properties = CaseMaps::memberMap($schema['properties'] ?? [], 'Schema properties must be an object');
        /** @var bool|array<array-key, mixed> $additional */
        $additional = $schema['additionalProperties'] ?? true;
        if (is_array($additional)) {
            // The other fields are the only additional members an event can
            // have, so each is declared under that schema.
            foreach (array_keys(array_diff_key(self::FIELDS, $properties)) as $field) {
                if (self::reads($field, $additional)) {
                    $properties[$field] = $additional;
                }
            }
            $schema['additionalProperties'] = $additional = false;
        }
        if (!array_key_exists('data', $properties)) {
            if ($additional === false) {
                throw UnsupportedGeneration::forSchema('an event always has "data", which the schema of the item does not admit');
            }
            $properties['data'] = [];
        }
        if ($additional !== false) {
            // The compiler draws a required member from its declaration, and
            // the wire already says what an undeclared field is.
            foreach (array_keys(self::FIELDS) as $field) {
                if (!array_key_exists($field, $properties) && self::requires($schema, $field)) {
                    $properties[$field] = [];
                }
            }
        }
        $schema['properties'] = $properties;
        $schema['required'] = array_values(array_unique([...CaseMaps::arrayOf($schema['required'] ?? null), 'data'], SORT_REGULAR));

        return self::distributed(self::lifted(self::narrowed($schema)));
    }

    /** @param Schema $schema */
    private static function requires(array $schema, string $field): bool
    {
        /** @var mixed $member */
        foreach ([$schema, ...array_values(CaseMaps::arrayOf($schema['allOf'] ?? null))] as $member) {
            if (in_array($field, CaseMaps::arrayOf(CaseMaps::arrayOf($member)['required'] ?? null), strict: true)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the value is read back from the wire as it is. */
    public static function isWritable(mixed $event): bool
    {
        if (!is_array($event) || !is_string($event['data'] ?? null) || array_diff_key($event, self::FIELDS) !== []) {
            return false;
        }
        /** @var mixed $value */
        foreach ($event as $field => $value) {
            $written = match ($field) {
                'retry' => is_int($value) && $value >= 0,
                'data' => is_string($value) && !str_contains($value, "\r"),
                default => is_string($value) && strpbrk($value, "\r\n\0") === false,
            };
            if (!$written) {
                return false;
            }
        }

        return true;
    }

    /** @param array<array-key, mixed> $event an event {@see isWritable()} accepts */
    public static function write(array $event): string
    {
        $block = '';
        foreach (array_keys(self::FIELDS) as $field) {
            if (!array_key_exists($field, $event)) {
                continue;
            }
            foreach (explode("\n", WireValue::of($event[$field]) ?? '') as $line) {
                $block .= $field . ': ' . $line . "\n";
            }
        }

        return $block . "\n";
    }

    /**
     * The one union of an `allOf` member, moved beside the `allOf`, which
     * means the same: a `$ref` with a union next to it arrives in this shape.
     *
     * @param Schema $schema
     * @return Schema
     */
    private static function lifted(array $schema): array
    {
        if (isset($schema['oneOf']) || isset($schema['anyOf'])) {
            return $schema;
        }
        $members = CaseMaps::arrayOf($schema['allOf'] ?? null);
        foreach (array_keys($members) as $index) {
            $member = CaseMaps::arrayOf($members[$index]);
            foreach (['oneOf', 'anyOf'] as $keyword) {
                if (isset($member[$keyword])) {
                    $schema[$keyword] = CaseMaps::arrayOf($member[$keyword]);
                    unset($member[$keyword]);
                    $schema['allOf'] = array_replace($members, [$index => $member]);

                    return $schema;
                }
            }
        }

        return $schema;
    }

    /**
     * What stands beside a union joins every branch of it, which is the shape
     * the compiler reads. `oneOf` becomes `anyOf`: the caller keeps only the
     * events the schema itself accepts.
     *
     * @param Schema $schema
     * @return Schema
     */
    private static function distributed(array $schema): array
    {
        $keyword = isset($schema['oneOf']) ? 'oneOf' : 'anyOf';
        $branches = $schema[$keyword] ?? null;
        if (!is_array($branches) || isset($schema['oneOf'], $schema['anyOf'])) {
            return $schema;
        }
        unset($schema[$keyword]);

        return ['anyOf' => array_map(
            static fn(mixed $branch): array => ['allOf' => [$schema, $branch === true ? [] : $branch]],
            array_values(array_filter($branches, static fn(mixed $branch): bool => $branch !== false)),
        )];
    }

    /**
     * @param Schema $schema
     * @return Schema
     */
    private static function narrowed(array $schema): array
    {
        /** @var mixed $name */
        foreach (CaseMaps::arrayOf($schema['required'] ?? null) as $name) {
            if (is_string($name) && !array_key_exists($name, self::FIELDS)) {
                throw UnsupportedGeneration::forSchema(sprintf('an event has no field "%s", which the schema of the item requires', $name));
            }
        }
        if (isset($schema['properties'])) {
            $declared = CaseMaps::arrayOf($schema['properties']);
            $properties = [];
            foreach (self::FIELDS as $field => $_) {
                if (array_key_exists($field, $declared)) {
                    /** @psalm-var mixed */
                    $properties[$field] = self::field($field, $declared[$field]);
                }
            }
            $schema['properties'] = $properties;
        }
        foreach (self::BRANCHES as $keyword) {
            if (!is_array($schema[$keyword] ?? null)) {
                continue;
            }
            $branches = [];
            /** @var mixed $branch */
            foreach ($schema[$keyword] as $branch) {
                /** @psalm-var mixed */
                $branches[] = is_array($branch) ? self::narrowed(CaseMaps::schemaObject($branch, 'Applicator branch must be a schema object')) : $branch;
            }
            $schema[$keyword] = $branches;
        }

        return $schema;
    }

    /** @param key-of<self::FIELDS> $field */
    private static function field(string $field, mixed $property): mixed
    {
        if ($property === false) {
            return false;
        }
        $schema = is_array($property) ? $property : [];
        $wanted = self::FIELDS[$field];
        if (!self::reads($field, $schema)) {
            throw UnsupportedGeneration::forSchema(sprintf('the field "%s" of an event is read as %s', $field, $wanted === 'integer' ? 'an integer' : 'a string'));
        }
        $schema['type'] = $wanted;
        if ($wanted === 'integer' && max($schema['minimum'] ?? -1, $schema['exclusiveMinimum'] ?? -1) < 0) {
            unset($schema['exclusiveMinimum']);
            $schema['minimum'] = 0;
        }

        return $schema;
    }

    /**
     * Whether the schema admits the type the field is read back as.
     *
     * @param key-of<self::FIELDS> $field
     * @param array<array-key, mixed> $schema
     */
    private static function reads(string $field, array $schema): bool
    {
        $wanted = self::FIELDS[$field];

        return !isset($schema['type']) || SchemaShape::declares($schema, $wanted) || ($wanted === 'integer' && SchemaShape::declares($schema, 'number'));
    }
}
