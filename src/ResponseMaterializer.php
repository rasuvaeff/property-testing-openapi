<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\JsonBodyEncoder;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartWriter;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSerializer;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ResponseCaseShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SequenceWriter;

/**
 * Materializes a data-only response case as a PSR-7 response immediately
 * before it is handed to the client under test: status, headers serialized
 * with the `simple` style like request headers (read as sent, a list
 * value joined with commas), and a JSON body encoded against the declared
 * schema with its `Content-Type`.
 *
 * @api
 *
 * @psalm-import-type ResponseCaseData from ResponseCaseArbitrary
 */
final readonly class ResponseMaterializer
{
    private JsonBodyEncoder $json;

    private SequenceWriter $sequences;

    private ParameterSerializer $parameters;

    public function __construct(
        private ResponseFactoryInterface $responses,
        private StreamFactoryInterface $streams,
    ) {
        $this->json = new JsonBodyEncoder();
        $this->sequences = new SequenceWriter();
        $this->parameters = new ParameterSerializer();
    }

    /** @param ResponseCaseData $case */
    public function materialize(Operation $operation, array $case): ResponseInterface
    {
        ResponseCaseShape::assert($case);
        if ($case['operationKey'] !== $operation->key) {
            throw new InvalidCase(sprintf('Response case targets "%s", not "%s"', $case['operationKey'], $operation->key));
        }
        $response = $this->responses->createResponse($case['status']);
        foreach ($case['headers'] as $name => $value) {
            if ($operation->dialect === SchemaDialect::OpenApi32 && is_array($value) && strcasecmp($name, 'set-cookie') === 0) {
                // OAS 3.2: one field line per value, never joined with commas.
                foreach ($value as $line) {
                    ParameterSerializer::assertTransmittableHeader($name, $line);
                    $response = $response->withAddedHeader($name, $line);
                }

                continue;
            }
            // A header field value is not percent-encoded, and the validator
            // reads it as sent (openapi-contract#66) — on this side of the
            // exchange for exactly the same reason as on the request side.
            $wire = $this->parameters->serialize(
                name: $name,
                value: $value,
                style: 'simple',
                explode: false,
                percentEncoded: false,
            );
            ParameterSerializer::assertTransmittableHeader($name, $wire);
            $response = $response->withHeader($name, $wire);
        }
        $body = $case['body'];
        if ($body === null) {
            return $response;
        }
        if ($body['encoding'] === 'raw') {
            $raw = $body['value'] ?? null;
            if (!is_string($raw)) {
                throw new InvalidCase('Raw response body value must be a string');
            }
            $payload = $raw;
        } elseif ($body['encoding'] === 'multipart') {
            $boundary = $body['boundary'] ?? '';
            $payload = MultipartWriter::write($body['parts'] ?? [], $boundary, ($body['positional'] ?? false) === true);
            $body['mediaType'] .= '; boundary=' . $boundary;
        } elseif ($body['encoding'] === 'sequence') {
            $payload = $this->sequences->write($body['value'] ?? null, $body['mediaType'], $this->sequenceDefinition($operation, $case['status'], $body['mediaType'], $case['misuse']));
        } else {
            $payload = $this->json->encode($body['value'] ?? null, $this->bodySchema($operation, $case['status'], $body['mediaType'], $case['misuse']));
        }

        return $response
            ->withHeader('Content-Type', $body['mediaType'])
            ->withBody($this->streams->createStream($payload));
    }

    /**
     * A media-type misuse deliberately carries an undeclared Content-Type; the
     * body is still encoded with the declared JSON schema so the media type is
     * the only deviation.
     *
     * @param null|array{kind: non-empty-string, location: 'status'|'header'|'body', name: string} $misuse
     * @return array<string, mixed>
     */
    private function bodySchema(Operation $operation, int $status, string $mediaType, ?array $misuse): array
    {
        $content = $this->content($operation, $status);
        $definition = $this->declared($operation, $status, $mediaType);
        if ($definition === null && $misuse !== null && in_array($misuse['kind'], ['media-type', 'undeclared-status'], strict: true)) {
            $definition = $this->firstJsonDefinition($content) ?? $this->firstJsonDefinition($this->anyContent($operation));
        }
        if ($definition === null) {
            return [];
        }

        return CaseMaps::schemaObject($definition['schema'] ?? [], 'Response JSON schema must be an object');
    }

    /**
     * An undeclared status has no media type of its own; the body still is the
     * one the operation declares for another status.
     *
     * @param null|array{kind: non-empty-string, location: 'status'|'header'|'body', name: string} $misuse
     * @return array<array-key, mixed>
     */
    private function sequenceDefinition(Operation $operation, int $status, string $mediaType, ?array $misuse): array
    {
        $definition = $this->declared($operation, $status, $mediaType);
        if ($definition === null && $misuse !== null && $misuse['kind'] === 'undeclared-status') {
            /** @var mixed $response */
            foreach ($operation->responses as $response) {
                $content = is_array($response) ? CaseMaps::arrayOf($response['content'] ?? null) : [];
                if (isset($content[$mediaType])) {
                    return CaseMaps::arrayOf($content[$mediaType]);
                }
            }
        }

        return $definition ?? throw new InvalidCase(sprintf('Response body media type "%s" is not declared', $mediaType));
    }

    /** @return array<array-key, mixed> */
    private function content(Operation $operation, int $status): array
    {
        $selected = $operation->responseFor($status)['definition'] ?? [];

        return isset($selected['content']) && is_array($selected['content']) ? $selected['content'] : [];
    }

    /** @return array<array-key, mixed>|null */
    private function declared(Operation $operation, int $status, string $mediaType): ?array
    {
        $content = $this->content($operation, $status);

        return isset($content[$mediaType]) && is_array($content[$mediaType]) ? $content[$mediaType] : null;
    }

    /**
     * @param array<array-key, mixed> $content
     * @return array<array-key, mixed>|null
     */
    private function firstJsonDefinition(array $content): ?array
    {
        foreach ($content as $mediaType => $definition) {
            if (!is_string($mediaType) || !is_array($definition)) {
                continue;
            }
            if (MediaType::isJson($mediaType)) {
                return $definition;
            }
        }

        return null;
    }

    /** @return array<array-key, mixed> */
    private function anyContent(Operation $operation): array
    {
        /** @var mixed $definition */
        foreach ($operation->responses as $definition) {
            if (is_array($definition) && is_array($definition['content'] ?? null)) {
                /** @var array<array-key, mixed> $content */
                $content = $definition['content'];

                return $content;
            }
        }

        return [];
    }
}
