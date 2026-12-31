<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative;

use Rasuvaeff\OpenApiContract\SchemaCheck;
use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ListBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SequenceBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SequenceWriter;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ServerSentEvents;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * The values a misuse writes into the first item of a sequence body (OAS
 * 3.2), and the cases that have such an item.
 *
 * @internal
 *
 * @psalm-import-type Kind from JsonBodyWitness
 * @psalm-import-type Witness from JsonBodyWitness
 */
final readonly class ItemTargets
{
    private SchemaCheck $check;

    public function __construct(private JsonBodyWitness $witnesses = new JsonBodyWitness())
    {
        $this->check = new SchemaCheck();
    }

    /**
     * The first declared sequence the contract reads item by item, among the
     * ones a valid case carries: a refused one is skipped beside another
     * media type, and no case would have an item to break.
     *
     * @return array{mediaType: non-empty-string, definition: array<array-key, mixed>}|null
     */
    public function sequence(mixed $content, SchemaDialect $dialect, SchemaDirection $direction): ?array
    {
        /** @var mixed $definition */
        foreach (is_array($content) ? $content : [] as $mediaType => $definition) {
            if (is_string($mediaType) && $mediaType !== '' && is_array($definition)
                && ListBodies::isSequence($mediaType, $definition, $dialect) && ListBodies::isConstrained($definition)
                && $this->isGenerated($mediaType, $definition, $direction)) {
                return ['mediaType' => $mediaType, 'definition' => $definition];
            }
        }

        return null;
    }

    /**
     * An item that has a schema of its own position is left alone: the
     * others are not known to be there. A value an event cannot carry would
     * be read back as another one, so it is no witness for an event stream.
     *
     * @param array<array-key, mixed> $definition the Media Type Object
     * @param Kind $kind
     * @return list<array{name: string, invalid: Witness}>
     */
    public function targets(string $mediaType, array $definition, string $kind, SchemaDialect $dialect, SchemaDirection $direction): array
    {
        $list = $this->check->effective(ListBodies::schema($definition), $direction);
        $item = $list['items'] ?? null;
        if (!is_array($item) || $item === [] || isset($list['prefixItems']) || ($list['maxItems'] ?? null) === 0) {
            return [];
        }
        /** @var array<string, mixed> $item */
        if (is_array($list['$defs'] ?? null)) {
            $item['$defs'] = CaseMaps::arrayOf($list['$defs']);
        }
        $targets = $this->witnesses->findAll($item, $kind, $dialect, $direction);
        if (!SequenceWriter::isEventStream($mediaType)) {
            return $targets;
        }

        return array_values(array_filter(
            $targets,
            static fn(array $target): bool => ServerSentEvents::isWritable([$target['name'] => $target['invalid']] + ['data' => '']),
        ));
    }

    /**
     * The first item when it is an object that admits no undeclared member.
     * An event has fields of its own and drops any other, so an event stream
     * cannot carry one.
     *
     * @param array<array-key, mixed> $definition the Media Type Object
     * @return array<array-key, mixed>|null its declared properties
     */
    public function closedItem(string $mediaType, array $definition, SchemaDirection $direction): ?array
    {
        $list = $this->check->effective(ListBodies::schema($definition), $direction);
        $item = $list['items'] ?? null;
        if (SequenceWriter::isEventStream($mediaType) || !is_array($item) || array_is_list($item) || isset($list['prefixItems']) || ($list['maxItems'] ?? null) === 0) {
            return null;
        }
        /** @var array<string, mixed> $item */

        return SchemaShape::isObject($item) && ($item['additionalProperties'] ?? null) === false && ($item['patternProperties'] ?? []) === []
            ? CaseMaps::arrayOf($item['properties'] ?? null)
            : null;
    }

    /** @param array<array-key, mixed> $definition the Media Type Object */
    private function isGenerated(string $mediaType, array $definition, SchemaDirection $direction): bool
    {
        try {
            (new SequenceBodies($direction))->arbitrary($mediaType, $definition);
        } catch (UnsupportedGeneration) {
            return false;
        }

        return true;
    }

    /** Whether a drawn body has a first item the target can be written into. */
    public static function admits(mixed $body, string $mediaType, string $name): bool
    {
        $body = CaseMaps::arrayOf($body);
        $items = CaseMaps::arrayOf($body['value'] ?? null);
        if (($body['encoding'] ?? null) !== 'sequence' || ($body['mediaType'] ?? null) !== $mediaType || $items === []) {
            return false;
        }
        if ($name === JsonBodyWitness::ROOT) {
            return true;
        }
        $item = CaseMaps::arrayOf($items[0] ?? null);

        return is_array($items[0] ?? null) && ($item === [] || !array_is_list($item));
    }

    /**
     * @param array<array-key, mixed> $items
     * @param Witness $invalid
     * @return array<array-key, mixed>
     */
    public static function written(array $items, string $name, mixed $invalid): array
    {
        $item = CaseMaps::arrayOf($items[0] ?? null);

        return array_replace($items, [$name === JsonBodyWitness::ROOT ? $invalid : array_replace($item, [$name => $invalid])]);
    }
}
