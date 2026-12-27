<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi;

use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\JsonBodyEncoder;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSerializer;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\QueryStrings;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\WireValue;

/**
 * Materializes a data-only case as a PSR-7 request immediately before transport.
 *
 * The request target is built against the operation's first effective server:
 * a relative server yields a path-only URI (host-agnostic, so in-process
 * transports keep working), an absolute server yields an absolute URI. An
 * explicit base URI replaces the declared server for a consumer environment;
 * the contract still has the last word, so an absolute override that
 * contradicts every declared server fails closed before transport.
 *
 * @api
 *
 * @psalm-import-type CompiledMediaType from Operation
 * @psalm-import-type CaseData from ContractSuite
 * @psalm-import-type PartData from ContractSuite
 * @psalm-import-type QueryStringData from ContractSuite
 * @psalm-import-type MisuseData from ContractSuite
 */
final readonly class RequestMaterializer
{
    private ParameterSerializer $parameters;

    private JsonBodyEncoder $json;

    public function __construct(
        private RequestFactoryInterface $requests,
        private StreamFactoryInterface $streams,
        private ?string $baseUri = null,
    ) {
        if ($baseUri !== null) {
            $this->assertBaseUri($baseUri);
        }
        $this->parameters = new ParameterSerializer();
        $this->json = new JsonBodyEncoder();
    }

    /**
     * Base URI used instead of the declared server: either an absolute
     * `scheme://host[:port][/base]` or a root-relative `/base` path, without
     * userinfo, query, or fragment.
     */
    public function withBaseUri(string $baseUri): self
    {
        return new self($this->requests, $this->streams, $baseUri);
    }

    /** @param CaseData $case */
    public function materialize(Operation $operation, array $case, ?Credentials $credentials = null): RequestInterface
    {
        CaseShape::assert($case);
        if ($case['operationKey'] !== $operation->key) {
            throw new InvalidCase(sprintf('Request case targets "%s", not "%s"', $case['operationKey'], $operation->key));
        }
        $path = $operation->path;
        $query = [];
        $headers = [];
        $cookies = [];
        if (isset($case['querystring'])) {
            $wire = $this->queryString($operation, $case['querystring']);
            if ($wire !== '') {
                $query[] = $wire;
            }
        }
        foreach ($operation->parameters as $parameter) {
            if ($parameter['in'] === 'querystring') {
                continue;
            }
            $values = match ($parameter['in']) {
                'path' => $case['path'],
                'query' => $case['query'],
                'header' => $case['headers'],
                'cookie' => $case['cookies'],
            };
            if (!array_key_exists($parameter['name'], $values) || $values[$parameter['name']] === []) {
                continue;
            }
            $wire = $this->parameters->serialize(
                name: $parameter['name'],
                value: $values[$parameter['name']],
                style: $parameter['style'],
                explode: $parameter['explode'],
                // The specification defines `allowReserved` for `in: query`
                // only; honouring it on a header or a cookie applied a rule
                // the document never stated there.
                allowReserved: $parameter['in'] === 'query' && $parameter['allowReserved'],
                // A header field value is not percent-encoded, and the
                // validator reads it as sent (openapi-contract#66). Encoding
                // one here would put a value on the wire that no client sends
                // and that the server reads as a different string.
                percentEncoded: $parameter['in'] !== 'header',
                pairSeparator: $parameter['in'] === 'cookie' ? '; ' : '&',
            );
            match ($parameter['in']) {
                'path' => $path = str_replace('{' . $parameter['name'] . '}', $wire, $path),
                'query' => $query[] = $wire,
                'header' => $headers[$parameter['name']] = $wire,
                'cookie' => $cookies[] = $wire,
            };
        }
        if ($query !== []) {
            $path .= '?' . implode('&', $query);
        }

        $request = $this->requests->createRequest($operation->method, $this->requestTarget($operation, $path));
        foreach ($headers as $name => $value) {
            ParameterSerializer::assertTransmittableHeader($name, $value);
            $request = $request->withHeader($name, $value);
        }
        if ($cookies !== []) {
            $request = $request->withHeader('Cookie', implode('; ', $cookies));
        }
        if ($credentials instanceof Credentials) {
            $this->assertCredentialsAreDistinguishable($operation, $credentials);
        }
        if ($case['body'] === null) {
            return $credentials?->apply($request) ?? $request;
        }
        $body = $case['body'];
        if ($body['encoding'] === 'raw') {
            $rawValue = $body['value'] ?? null;
            if (!is_string($rawValue)) {
                throw new InvalidCase('Raw request body value must be a string');
            }
            $payload = $rawValue;
        } elseif ($body['encoding'] === 'form') {
            $schema = $this->bodySchema($operation, $body['mediaType'], $case['misuse']);
            $payload = $this->formBody($body['value'] ?? null, $schema, $this->bodyEncoding($operation, $body['mediaType']));
        } elseif ($body['encoding'] === 'multipart') {
            $parts = $body['parts'] ?? null;
            $boundary = $body['boundary'] ?? null;
            if (!is_array($parts) || !is_string($boundary)) {
                throw new InvalidCase('Multipart request body has an invalid shape');
            }
            $payload = $this->multipartBody($parts, $boundary);
            $body['mediaType'] .= '; boundary=' . $boundary;
        } else {
            $schema = $this->bodySchema($operation, $body['mediaType'], $case['misuse']);
            $payload = $this->json->encode($body['value'] ?? null, $schema);
        }

        $request = $request
            ->withHeader('Content-Type', $body['mediaType'])
            ->withBody($this->streams->createStream($payload));

        return $credentials?->apply($request) ?? $request;
    }

    /**
     * A query credential and an exploded object query parameter that admits
     * undeclared members cannot share a query string: the parameter's style
     * claims every pair a sibling parameter does not, so the credential
     * becomes one of its members. The operation is then exercised with a value
     * other than the one the case recorded — and where the object is
     * constrained, the case this package called valid is reported invalid.
     *
     * A `querystring` parameter leaves no room at all: whatever is appended to
     * it becomes a part of its one value.
     *
     * OpenAPI itself leaves that ambiguity to the style, so there is nothing to
     * resolve here and the honest answer is to say so rather than send a
     * request that means something else.
     */
    private function assertCredentialsAreDistinguishable(Operation $operation, Credentials $credentials): void
    {
        if ($credentials->query === []) {
            return;
        }
        $queryString = QueryStrings::declaredBy($operation);
        if ($queryString !== null) {
            throw new UnsupportedGeneration(sprintf(
                'Query credentials (%s) cannot be sent beside the querystring parameter "%s", which is the whole query string',
                implode(', ', array_keys($credentials->query)),
                $queryString['name'],
            ));
        }
        foreach ($operation->parameters as $parameter) {
            if ($parameter['in'] !== 'query' || !$parameter['explode'] || $parameter['style'] !== 'form') {
                continue;
            }
            if (($parameter['schema']['type'] ?? null) !== 'object' && !array_key_exists('properties', $parameter['schema'])) {
                continue;
            }
            if (($parameter['schema']['additionalProperties'] ?? true) === false) {
                continue;
            }

            throw new UnsupportedGeneration(sprintf(
                'Query credentials (%s) cannot be told apart from the exploded object query parameter "%s", which admits undeclared members',
                implode(', ', array_keys($credentials->query)),
                $parameter['name'],
            ));
        }
    }

    /**
     * The whole query string, written as its media type spells it. JSON and
     * text are percent-encoded in full: neither has a character of its own
     * that a URI could carry in its place. A form is already in the form a
     * query takes.
     *
     * @param QueryStringData $data
     */
    private function queryString(Operation $operation, array $data): string
    {
        $parameter = QueryStrings::declaredBy($operation);
        if ($parameter === null || $parameter['name'] !== $data['name']) {
            throw new InvalidCase(sprintf('Operation "%s" declares no querystring parameter "%s"', $operation->key, $data['name']));
        }
        if (QueryStrings::mediaType($parameter) !== $data['mediaType']) {
            throw new InvalidCase(sprintf('Querystring media type "%s" is not declared', $data['mediaType']));
        }
        if ($data['encoding'] === 'raw') {
            if (!is_string($data['value'])) {
                throw new InvalidCase('Raw querystring value must be a string');
            }

            return rawurlencode($data['value']);
        }
        if ($data['encoding'] === 'form') {
            if (!is_array($data['value']) || ($data['value'] !== [] && array_is_list($data['value']))) {
                throw new InvalidCase('Form querystring value must be an object');
            }
            /** @var array<array-key, mixed> $encoding the contract has checked the shape */
            $encoding = QueryStrings::definition($parameter)['encoding'] ?? [];

            return $this->formBody($data['value'], $parameter['schema'], $encoding);
        }

        return rawurlencode($this->json->encode($data['value'], $parameter['schema']));
    }

    private function requestTarget(Operation $operation, string $path): string
    {
        if ($this->baseUri !== null) {
            return $this->joinBase($this->baseUri, $path);
        }
        $server = $operation->servers[0] ?? null;
        if ($server === null) {
            return $this->joinBase('/', $path);
        }
        $authority = $server['host'] === null
            ? ''
            : sprintf('%s://%s%s', $server['scheme'] ?? '', $server['host'], $server['port'] === null ? '' : ':' . $server['port']);

        return $authority . $this->joinBase($server['base'], $path);
    }

    private function joinBase(string $base, string $path): string
    {
        $base = rtrim($base, '/');

        return $base === '' ? $path : $base . $path;
    }

    private function assertBaseUri(string $baseUri): void
    {
        if ($baseUri === '' || ($baseUri !== '/' && str_ends_with($baseUri, '/')) || preg_match('/[?#@\\s]/', $baseUri) === 1) {
            throw new InvalidConfiguration(sprintf('Base URI "%s" must be an absolute URI or a root-relative path without a trailing slash, userinfo, query, or fragment', $baseUri));
        }
        if (str_starts_with($baseUri, '/')) {
            if (str_starts_with($baseUri, '//')) {
                throw new InvalidConfiguration(sprintf('Base URI "%s" must not be protocol-relative', $baseUri));
            }

            return;
        }
        if (preg_match('~^(?:https?)://[A-Za-z0-9.\-]+(?::[1-9][0-9]{0,4})?(?:/[^/?#][^?#]*)?\z~', $baseUri) !== 1) {
            throw new InvalidConfiguration(sprintf('Base URI "%s" must be http(s)://host[:port][/base] or a root-relative path', $baseUri));
        }
    }

    /**
     * @param array<string, mixed> $schema
     * @param array<array-key, mixed> $encoding
     */
    private function formBody(mixed $value, array $schema, array $encoding): string
    {
        if (!is_array($value) || !SchemaShape::isObject($schema)) {
            throw new InvalidCase('Form request body value must be an object');
        }
        if ($value !== [] && array_is_list($value)) {
            throw new InvalidCase('Form request body value must be an object');
        }
        /** @var array<array-key, mixed> $value */
        $properties = CaseMaps::schemaObject($schema['properties'] ?? [], 'Form object properties must be an object');
        $parts = [];
        foreach (array_keys($value) as $name) {
            if (!is_string($name)) {
                throw new InvalidCase('Form object keys must be strings');
            }
            $property = CaseMaps::schemaObject($properties[$name] ?? [], 'Form object property must be a schema object');
            $configuration = $this->formConfiguration($encoding[$name] ?? null);
            /** @var array<string, mixed> $configuration */
            $style = $configuration['style'] ?? 'form';
            $explode = $configuration['explode'] ?? true;
            if ($style !== 'form' || !is_bool($explode)) {
                throw new UnsupportedGeneration(sprintf('Unsupported form encoding for property "%s"', $name));
            }
            if ($value[$name] === []) {
                // RFC 6570: an empty list or map is undefined and expands to nothing.
                continue;
            }
            $wire = $this->formValue($value[$name], $property, $name, $explode);
            if ($wire !== '') {
                $parts[] = $wire;
            }
        }

        return implode('&', $parts);
    }

    /** @return array<array-key, mixed> */
    private function formConfiguration(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    /** @param array<string, mixed> $schema */
    private function formValue(mixed $value, array $schema, string $name, bool $explode): string
    {
        $wire = $this->formWireValue($value, $schema);

        return $this->parameters->serialize(name: $name, value: $wire, style: 'form', explode: $explode);
    }

    /** @param array<string, mixed> $schema
     * @return string|list<string>|array<string, string>
     */
    private function formWireValue(mixed $value, array $schema): string|array
    {
        if (SchemaShape::isArray($schema)) {
            if (!is_array($value) || !array_is_list($value)) {
                throw new InvalidCase('Form array value must be a list');
            }
            $items = CaseMaps::schemaObject($schema['items'] ?? [], 'Form array items must be a schema object');

            return array_map($this->scalarValue(...), $value);
        }
        if (SchemaShape::isObject($schema)) {
            if (!is_array($value) || ($value !== [] && array_is_list($value))) {
                throw new InvalidCase('Form object value must be an object');
            }
            /** @var array<int<0, max>|string, mixed> $value */
            $properties = CaseMaps::memberMap($schema['properties'] ?? [], 'Form object properties must be an object');
            $result = [];
            foreach (array_keys($value) as $key) {
                $property = CaseMaps::schemaObject($properties[$key] ?? [], 'Form object property must be a schema object');
                $result = array_replace($result, [$key => $this->scalarValue($value[$key])]);
            }

            return $result;
        }

        return $this->scalarValue($value);
    }

    private function scalarValue(mixed $value): string
    {
        return WireValue::of($value)
            ?? throw new InvalidCase('Form scalar value has an unsupported type');
    }

    /** @return array<array-key, mixed> */
    private function bodyEncoding(Operation $operation, string $mediaType): array
    {
        return $operation->requestBody['content'][$mediaType]['encoding'] ?? [];
    }

    /** @param list<PartData> $parts */
    private function multipartBody(array $parts, string $boundary): string
    {
        if ($boundary === '' || strlen($boundary) > 70 || preg_match("/^[0-9A-Za-z'()+_,.\/:=? -]+\\z/", $boundary) !== 1) {
            throw new InvalidCase('Multipart boundary is invalid');
        }
        $payload = '';
        foreach ($parts as $part) {
            $name = $part['name'];
            $headers = $part['headers'];
            $contentType = $part['contentType'];
            $value = $part['encoding'] === 'base64' ? base64_decode($part['value'], strict: true) : $part['value'];
            if ($value === false) {
                throw new InvalidCase('Multipart base64 value is invalid');
            }
            $payload .= '--' . $boundary . "\r\n";
            $payload .= 'Content-Disposition: form-data; name="' . $this->quoteHeader($name) . '"'
                . ($part['encoding'] === 'base64' ? '; filename="' . $this->quoteHeader($name) . '"' : '') . "\r\n";
            ParameterSerializer::assertTransmittableHeader('Content-Type', $contentType);
            $payload .= 'Content-Type: ' . $contentType . "\r\n";
            foreach ($headers as $header => $headerValue) {
                ParameterSerializer::assertTransmittableHeader($header, $headerValue);
                $payload .= $header . ': ' . $headerValue . "\r\n";
            }
            $payload .= "\r\n" . $value . "\r\n";
        }

        return $payload . '--' . $boundary . "--\r\n";
    }

    private function quoteHeader(string $value): string
    {
        return str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', '', ''], $value);
    }

    /**
     * A media-type misuse deliberately carries an undeclared Content-Type; the
     * body is still encoded with the declared JSON schema so the media type is
     * the only deviation.
     *
     * @param null|MisuseData $misuse
     * @return array<string, mixed>
     */
    private function bodySchema(Operation $operation, string $mediaType, ?array $misuse): array
    {
        $content = $operation->requestBody['content'] ?? [];
        $definition = $content[$mediaType] ?? null;
        if ($definition === null && $misuse !== null && $misuse['kind'] === 'media-type' && $misuse['location'] === 'body') {
            $definition = $this->declaredJsonDefinition($content);
        }
        if ($definition === null) {
            throw new InvalidCase(sprintf('Request body media type "%s" is not declared', $mediaType));
        }
        $schema = $definition['schema'] ?? [];
        if (!is_array($schema)) {
            // A boolean schema constrains no member shape: `true` admits any
            // value, and a body under `false` is being sent to be refused.
            return [];
        }

        /** @var array<string, mixed> $schema */
        return $schema;
    }

    /**
     * @param array<string, CompiledMediaType> $content
     * @return null|CompiledMediaType
     */
    private function declaredJsonDefinition(array $content): ?array
    {
        foreach ($content as $mediaType => $definition) {
            if (MediaType::isJson($mediaType)) {
                return $definition;
            }
        }

        return null;
    }
}
