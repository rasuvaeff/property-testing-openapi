<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\OpenApiContract\SchemaCheck;
use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * Bodies of a sequential media type (OAS 3.2), as the list of their items.
 *
 * @internal
 *
 * @psalm-import-type Schema from SchemaShape
 */
final readonly class SequenceBodies
{
    private SchemaArbitraryCompiler $values;

    /** A CR ends a line of an event stream, so no plain string of one has it. */
    private SchemaArbitraryCompiler $events;

    private SchemaCheck $check;

    public function __construct(private SchemaDirection $direction)
    {
        $this->values = new SchemaArbitraryCompiler(direction: $direction);
        $this->events = new SchemaArbitraryCompiler("\r", $direction);
        $this->check = new SchemaCheck();
    }

    /**
     * A request never carries the empty sequence: it is an empty payload,
     * which the contract reads as no body. A response does.
     *
     * @param array<array-key, mixed> $definition the Media Type Object
     * @return ArbitraryInterface<mixed> a `BodyData` of `encoding: 'sequence'`
     */
    public function arbitrary(string $mediaType, array $definition): ArbitraryInterface
    {
        $schema = $this->check->effective(ListBodies::schema($definition), $this->direction);
        $isRequest = $this->direction === SchemaDirection::Request;
        if (SequenceWriter::isEventStream($mediaType)) {
            $items = AnyValue::of(ItemLists::arbitrary(
                'an event stream',
                $schema,
                floor: $isRequest ? 1 : 0,
                special: 0,
                item: fn(int $position, mixed $event): ArbitraryInterface => $this->event($event, $schema['$defs'] ?? null),
            ));
        } else {
            $items = $this->values->compile($isRequest ? SchemaShape::nonEmpty($schema) : $schema);
        }

        return AnyValue::of(Gen::map($items, static fn(mixed $value): array => ['mediaType' => $mediaType, 'encoding' => 'sequence', 'value' => $value]));
    }

    /**
     * One event. The filter keeps what the wire carries and, because the
     * branches of a union are drawn without regard to each other, what the
     * contract accepts.
     *
     * @return ArbitraryInterface<mixed>
     */
    private function event(mixed $schema, mixed $defs): ArbitraryInterface
    {
        if ($schema === false) {
            throw UnsupportedGeneration::forSchema('the false schema admits no event');
        }
        $schema = $schema === true ? [] : CaseMaps::schemaObject($schema, 'Array items must be a schema object');
        $writable = ServerSentEvents::writable($schema);
        if (is_array($defs)) {
            $schema['$defs'] = $defs;
            $writable['$defs'] = $defs;
        }
        $events = Gen::filter($this->events->compile($writable), fn(mixed $event): bool => ServerSentEvents::isWritable($event)
            && $this->check->accepts((object) $event, $schema, SchemaDialect::OpenApi32, $this->direction));
        if (!Probe::yields($events)) {
            throw UnsupportedGeneration::forSchema('no event its schema admits can be written to an event stream');
        }

        return $events;
    }
}
