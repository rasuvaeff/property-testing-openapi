<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;

/**
 * Writes a list of items as the body of a sequential media type (OAS 3.2):
 * JSON lines, a JSON text sequence, or server-sent events.
 *
 * @internal
 */
final readonly class SequenceWriter
{
    private const array LINES = ['application/jsonl', 'application/x-ndjson', 'application/ndjson'];

    private JsonBodyEncoder $json;

    public function __construct()
    {
        $this->json = new JsonBodyEncoder();
    }

    public static function isJson(string $mediaType): bool
    {
        return in_array(MediaType::normalize($mediaType), self::LINES, strict: true) || self::isTextSequence($mediaType);
    }

    public static function isEventStream(string $mediaType): bool
    {
        return MediaType::normalize($mediaType) === 'text/event-stream';
    }

    /**
     * @param array<array-key, mixed> $definition the Media Type Object the
     *        items are written by: it tells an empty object from an empty list
     */
    public function write(mixed $items, string $mediaType, array $definition): string
    {
        if (!is_array($items) || !array_is_list($items)) {
            throw new InvalidCase('A sequence body value must be a list of items');
        }
        if (self::isEventStream($mediaType)) {
            return implode('', array_map(static function (mixed $event): string {
                if (!is_array($event) || !ServerSentEvents::isWritable($event)) {
                    throw new InvalidCase('An item of an event stream must be an object of "data" and optional "event", "id" and "retry" that an event can carry');
                }

                return ServerSentEvents::write($event);
            }, $items));
        }
        $prefix = self::isTextSequence($mediaType) ? "\x1E" : '';
        /** @var list<mixed> $values */
        $values = $this->json->jsonValue($items, ListBodies::schema($definition));

        return implode('', array_map(
            static fn(mixed $item): string => $prefix . json_encode($item, JSON_THROW_ON_ERROR) . "\n",
            $values,
        ));
    }

    private static function isTextSequence(string $mediaType): bool
    {
        $normalized = MediaType::normalize($mediaType);

        return $normalized === 'application/json-seq' || str_ends_with($normalized, '+json-seq');
    }
}
