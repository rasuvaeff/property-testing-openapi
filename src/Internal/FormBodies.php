<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * Valid `application/x-www-form-urlencoded` request bodies: an object schema
 * whose properties travel in `form` or `deepObject` style, every required
 * container non-empty, and every exploded object property of the `form` style
 * without members its wire form cannot carry.
 *
 * @internal
 *
 * @psalm-import-type Schema from SchemaShape
 */
final readonly class FormBodies
{
    /** The body compiler: a request never carries a `readOnly` member. */
    private SchemaArbitraryCompiler $bodySchemas;

    private DeepObjects $deepObjects;

    public function __construct()
    {
        $this->deepObjects = new DeepObjects();
        $this->bodySchemas = new SchemaArbitraryCompiler(direction: SchemaDirection::Request);
    }

    /**
     * @param Schema $schema the media type's schema, already narrowed to the request
     * @param array<string, mixed> $definition the Media Type Object
     * @return ArbitraryInterface<mixed> a `BodyData` of `encoding: 'form'`
     */
    public function arbitrary(string $mediaType, array $schema, array $definition): ArbitraryInterface
    {
        if (!SchemaShape::isObject($schema)) {
            throw UnsupportedGeneration::forSchema('Form request body schema must be an object');
        }
        $this->assertEncoding($definition['encoding'] ?? []);
        $schema = $this->nonEmptyRequiredProperties($this->explodedObjectsWithoutExtras($this->extrasOnlyWhenNeeded($this->writableProperties($schema, $definition['encoding'] ?? [])), $definition['encoding'] ?? []));
        $deep = $this->deepProperties($schema, $definition['encoding'] ?? []);
        /** @var ArbitraryInterface<mixed> $form */
        $form = Gen::map($deep === [] ? $this->bodySchemas->compile($schema) : $this->withDeepObjects($schema, $deep), static fn(mixed $value): array => [
            'mediaType' => $mediaType,
            'encoding' => 'form',
            'value' => $value,
        ]);

        return $form;
    }

    /**
     * The style of a property is chosen by its schema, not by each value, so
     * a list or an object that may be `null` is one that is there, and a
     * union of a scalar and a container is written by its scalar branches.
     *
     * @param Schema $schema
     * @return Schema
     */
    private function writableProperties(array $schema, mixed $encoding): array
    {
        $properties = CaseMaps::arrayOf($schema['properties'] ?? null);
        $configurations = CaseMaps::arrayOf($encoding);
        foreach (array_keys($properties) as $name) {
            if (!SchemaBranches::isSchema($properties[$name]) || (CaseMaps::arrayOf($configurations[$name] ?? null)['style'] ?? 'form') === 'deepObject') {
                continue;
            }
            $property = SchemaShape::container($properties[$name]);
            $properties[$name] = SchemaShape::isArray($property) || SchemaShape::isObject($property)
                ? $property
                : SchemaShape::scalarBranches($property)
                    ?? throw UnsupportedGeneration::forSchema(sprintf('form property "%s" is a union of lists or objects, which no single style writes', (string) $name));
        }

        return $properties === [] ? $schema : array_merge($schema, ['properties' => $properties]);
    }

    /**
     * The properties written as `deepObject` pairs, narrowed to what the pairs
     * carry.
     *
     * @param Schema $schema
     * @return array<string, Schema>
     */
    private function deepProperties(array $schema, mixed $encoding): array
    {
        $properties = CaseMaps::arrayOf($schema['properties'] ?? null);
        $deep = [];
        $configurations = CaseMaps::arrayOf($encoding);
        foreach (array_keys($properties) as $name) {
            $configuration = CaseMaps::arrayOf($configurations[$name] ?? null);
            if (is_string($name) && ($configuration['style'] ?? 'form') === 'deepObject' && SchemaBranches::isSchema($properties[$name])) {
                $deep[$name] = $this->deepObjects->wireSchema($properties[$name], $schema);
            }
        }

        return $deep;
    }

    /**
     * `$defs` is shared, so narrowing it for the pairs narrows it for every
     * property of the body; what a `form` property loses there is an empty
     * container, which has no wire form in that style either.
     *
     * @param Schema $schema
     * @param non-empty-array<string, Schema> $deep
     * @return ArbitraryInterface<mixed>
     */
    private function withDeepObjects(array $schema, array $deep): ArbitraryInterface
    {
        $schema['properties'] = array_replace(CaseMaps::arrayOf($schema['properties'] ?? null), $deep);
        if (isset($schema['$defs'])) {
            $schema = array_merge($schema, $this->deepObjects->wireSchema(['$defs' => $schema['$defs']]));
        }
        $form = Gen::filter($this->bodySchemas->compile($schema), function (mixed $value) use ($deep, $schema): bool {
            $members = CaseMaps::arrayOf($value);
            foreach (array_keys($deep) as $name) {
                // An empty value of the property itself is one left out.
                if (($members[$name] ?? []) !== [] && !$this->deepObjects->isCarried($members[$name], $deep[$name], $schema)) {
                    return false;
                }
            }

            return true;
        });
        if (!Probe::yields($form)) {
            throw UnsupportedGeneration::forSchema('no value of the form can be written as deepObject pairs');
        }

        return $form;
    }

    /**
     * A form property with an object schema and `explode: true` (the form
     * default) is written as flat `member=value` pairs, so its wire form can
     * carry only the members the document declares: an undeclared member the
     * generator added would land as a top-level member of the body, where it
     * collides with a declared property or violates `additionalProperties:
     * false`. Such an object is generated without extras, and one whose
     * `minProperties` its declared properties cannot meet fails closed here
     * rather than as a run-time exhaustion (#120).
     *
     * @param Schema $schema
     * @return Schema
     */
    private function explodedObjectsWithoutExtras(array $schema, mixed $encoding): array
    {
        /** @var array<array-key, mixed> $properties */
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        foreach (array_keys($properties) as $name) {
            $property = $properties[$name];
            if (!is_array($property) || array_is_list($property)) {
                continue;
            }
            /** @var array<string, mixed> $property */
            if (!SchemaShape::isObject($property)) {
                continue;
            }
            /** @var array<array-key, mixed> $configuration */
            $configuration = is_array($encoding) && is_array($encoding[$name] ?? null) ? $encoding[$name] : [];
            if (($configuration['explode'] ?? true) !== true || ($configuration['style'] ?? 'form') === 'deepObject') {
                continue;
            }
            /** @var array<array-key, mixed> $declaredProperties */
            $declaredProperties = is_array($property['properties'] ?? null) ? $property['properties'] : [];
            $declared = count($declaredProperties);
            /** @var int|null $minProperties */
            $minProperties = $property['minProperties'] ?? null;
            $minimum = is_int($minProperties) ? $minProperties : 0;
            if ($minimum > $declared) {
                throw UnsupportedGeneration::forSchema(sprintf('form property "%s" is an exploded object whose minProperties %d cannot be met by its %d declared properties, and its wire form carries no undeclared member', (string) $name, $minimum, $declared));
            }
            $property['additionalProperties'] = false;
            $properties[$name] = $property;
        }

        return array_merge($schema, ['properties' => $properties]);
    }

    /**
     * A JSON body draws undeclared members beside declared ones when
     * `additionalProperties` is a schema (#185). A form body does not: its
     * members arrive as text, and only declared properties are read back by
     * their schema. The rewrite loses the schema of an extra, so it is made
     * only where none is drawn: not beside `minProperties`, a required member
     * that is not declared, or an object that declares nothing.
     *
     * @param Schema $schema
     * @return Schema
     */
    private function extrasOnlyWhenNeeded(array $schema): array
    {
        /** @var array<array-key, mixed> $properties */
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        if (!is_array($schema['additionalProperties'] ?? null) || $properties === [] || ($schema['minProperties'] ?? 0) !== 0) {
            return $schema;
        }
        /** @var array<array-key, mixed> $required */
        $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];
        if (array_diff(array_filter($required, is_string(...)), array_keys($properties)) !== []) {
            return $schema;
        }

        return array_merge($schema, ['additionalProperties' => true]);
    }

    /**
     * @param Schema $schema
     * @return Schema
     */
    private function nonEmptyRequiredProperties(array $schema): array
    {
        /** @var array<array-key, mixed> $required */
        $required = is_array($schema['required'] ?? null) ? $schema['required'] : [];
        /** @var array<array-key, mixed> $properties */
        $properties = is_array($schema['properties'] ?? null) ? $schema['properties'] : [];
        foreach ($required as $name) {
            if (!is_string($name)) {
                continue;
            }
            $property = $properties[$name] ?? null;
            if (!is_array($property) || array_is_list($property)) {
                continue;
            }
            /** @var array<string, mixed> $property */
            $properties[$name] = SchemaShape::nonEmpty($property);
        }

        return array_merge($schema, ['properties' => $properties]);
    }

    private function assertEncoding(mixed $encoding): void
    {
        if ($encoding === null || $encoding === []) {
            return;
        }
        if (!is_array($encoding) || array_is_list($encoding)) {
            throw UnsupportedGeneration::forSchema('Form encoding must be an object');
        }
        foreach ($encoding as $name => $configuration) {
            if (!is_string($name) || !is_array($configuration) || array_is_list($configuration)) {
                throw UnsupportedGeneration::forSchema('Form encoding entries must be objects');
            }
            if (!in_array($configuration['style'] ?? 'form', ['form', 'deepObject'], strict: true) || (isset($configuration['explode']) && !is_bool($configuration['explode']))) {
                throw UnsupportedGeneration::forSchema('Form encoding supports only form and deepObject styles and boolean explode');
            }
        }
    }
}
