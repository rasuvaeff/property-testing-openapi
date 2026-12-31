<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi;

use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;

/**
 * Renders one data-only case as a redacted curl command.
 *
 * Credentials are never applied: the reproducer materializes the case alone,
 * so provider secrets cannot leak by construction. What remains is the case's
 * own generated data, and the policy is how a caller says which of it is
 * sensitive.
 *
 * The default header set is redacted on the name alone, because a header
 * arrives from the case as one opaque string and its name is the only thing
 * left to judge it by. A cookie is different: it reaches the request through
 * `$case['cookies']`, where the policy can name one member and leave the rest
 * readable — so redacting the whole rendered `Cookie` header made
 * {@see RedactionPolicy::$cookies} unobservable, which is to say inert. The
 * default set is applied to the case's own headers, not to the rendered
 * request: a `Cookie` the case carries as a header is redacted on its name
 * like `Authorization` (#185), and cookie parameters stay named one by one.
 *
 * Redaction is applied to the case, not to the request: {@see redact()} is
 * what {@see curl()} renders, and it is also what {@see OperationProperty}
 * prints as the minimal case, so a secret the policy names appears in
 * neither (#124).
 *
 * @psalm-import-type CaseData from ContractSuite
 * @psalm-import-type BodyData from ContractSuite
 * @psalm-import-type QueryStringData from ContractSuite
 *
 * @internal Reach it through {@see ContractSuite::reproduce()} and
 *           {@see ContractSuite::redact()}.
 */
final readonly class RequestReproducer
{
    private const array DEFAULT_REDACTED_HEADERS = ['authorization', 'proxy-authorization', 'cookie', 'set-cookie'];

    private const string REDACTED = '[redacted]';

    private const int MAX_BODY_BYTES = 2048;

    public function __construct(
        private RequestMaterializer $materializer,
    ) {}

    /**
     * @param CaseData $case
     */
    public function curl(Operation $operation, array $case, RedactionPolicy $policy = new RedactionPolicy()): string
    {
        $request = $this->materializer->materialize($operation, $this->redact($case, $policy));

        $parts = ['curl', '-X', $request->getMethod(), $this->quote((string) $request->getUri())];
        foreach (array_keys($request->getHeaders()) as $name) {
            $name = (string) $name;
            $parts[] = '-H';
            $parts[] = $this->quote($name . ': ' . $request->getHeaderLine($name));
        }
        $body = (string) $request->getBody();
        if ($body !== '') {
            $parts[] = '--data';
            $parts[] = $this->quote($this->truncate($body));
        }

        return implode(' ', $parts);
    }

    /**
     * @param CaseData $case
     * @return CaseData
     */
    public function redact(array $case, RedactionPolicy $policy): array
    {
        $redactedHeaders = array_merge(self::DEFAULT_REDACTED_HEADERS, array_map(strtolower(...), $policy->headers));
        foreach (array_keys($case['headers']) as $name) {
            if (in_array(strtolower($name), $redactedHeaders, strict: true)) {
                $case['headers'][$name] = $this->redactedLike($case['headers'][$name]);
            }
        }
        foreach ($policy->queryParameters as $name) {
            if (array_key_exists($name, $case['query'])) {
                $case['query'][$name] = $this->redactedQueryValue($case['query'][$name]);
            }
        }
        foreach ($policy->cookies as $name) {
            if (array_key_exists($name, $case['cookies'])) {
                $case['cookies'][$name] = $this->redactedLike($case['cookies'][$name]);
            }
        }
        if (isset($case['querystring'])) {
            $case['querystring'] = $this->redactedQueryString($case['querystring'], $policy->queryParameters);
        }
        $body = $case['body'];
        if ($body === null) {
            return $case;
        }
        // One branch per encoding rather than a guard per encoding: the shapes
        // are disjoint, so the second reading of `encoding` only ever repeated
        // what the first already decided.
        $case['body'] = match ($body['encoding']) {
            'json', 'form' => $this->redactBodyValue($body, $policy->bodyPaths),
            'sequence' => $this->redactItems($body, $policy->bodyPaths),
            'multipart' => $this->redactBodyParts($body, $policy->bodyPaths),
            default => $body,
        };

        return $case;
    }

    /**
     * A `querystring` parameter is a query parameter to the policy: its own
     * name hides the whole value, and the name of a top-level member hides
     * that member, whatever it holds.
     *
     * @param QueryStringData $queryString
     * @param list<non-empty-string> $names
     * @return QueryStringData
     */
    private function redactedQueryString(array $queryString, array $names): array
    {
        $isWhole = in_array($queryString['name'], $names, strict: true);
        if (!is_array($queryString['value'])) {
            return $isWhole ? array_replace($queryString, ['value' => self::REDACTED]) : $queryString;
        }
        $value = $queryString['value'];
        $hidden = $isWhole ? array_keys($value) : $names;
        foreach ($hidden as $name) {
            if (array_key_exists($name, $value)) {
                $value = array_replace($value, [$name => $this->redactedMember($value[$name])]);
            }
        }

        return array_replace($queryString, ['value' => $value]);
    }

    /** The marker in the shape of the member, so the form can still be written. */
    private function redactedMember(mixed $member): string|array
    {
        if (!is_array($member) || $member === []) {
            return $member === [] ? [] : self::REDACTED;
        }

        return array_is_list($member) ? [self::REDACTED] : array_fill_keys(array_keys($member), self::REDACTED);
    }

    /**
     * @param BodyData $body
     * @param list<non-empty-string> $paths
     * @return BodyData
     */
    private function redactBodyValue(array $body, array $paths): array
    {
        $value = $body['value'] ?? null;
        if (!is_array($value)) {
            return $body;
        }
        foreach ($paths as $path) {
            $this->redactBodyPath($value, explode('.', $path));
        }
        $body['value'] = $value;

        return $body;
    }

    /**
     * A path is one inside every item of a sequence body: the policy names
     * members, and which item holds a secret is not known when it is written.
     *
     * @param BodyData $body
     * @param list<non-empty-string> $paths
     * @return BodyData
     */
    private function redactItems(array $body, array $paths): array
    {
        $items = CaseMaps::arrayOf($body['value'] ?? null);
        foreach (array_keys($items) as $index) {
            $items = array_replace($items, [$index => $this->redactBodyValue(['value' => $items[$index]] + $body, $paths)['value'] ?? null]);
        }
        $body['value'] = $items;

        return $body;
    }

    /**
     * @param BodyData $body
     * @param list<non-empty-string> $paths
     * @return BodyData
     */
    private function redactBodyParts(array $body, array $paths): array
    {
        $names = [];
        foreach ($paths as $path) {
            $names[explode('.', $path)[0]] = true;
        }
        $body['parts'] = array_map(static function (array $part) use ($names): array {
            if (!isset($names[$part['name']])) {
                return $part;
            }
            // A redacted part travels as text: the marker is not base64, and
            // claiming it is would make the wire disagree with the value.
            $part['value'] = self::REDACTED;
            $part['encoding'] = 'text';

            return $part;
        }, $body['parts'] ?? []);

        return $body;
    }

    /**
     * A redacted value keeps the shape it had. Replacing an object or a list
     * with a bare string made the serializer refuse it — the delimited styles
     * require a list — so `reproduce()` threw and the
     * caller printed "(no reproducer: …)". Protecting a secret must not remove
     * the reproducer for the very failure it is needed on.
     */
    /**
     * @param string|list<string>|array<string, string> $value
     * @return string|list<string>|array<string, string>
     */
    private function redactedLike(string|array $value): string|array
    {
        if (is_string($value)) {
            return self::REDACTED;
        }
        if (array_is_list($value)) {
            return $value === [] ? [] : [self::REDACTED];
        }
        /** @var array<string, string> $redacted */
        $redacted = [];
        foreach (array_keys($value) as $key) {
            $redacted = array_replace($redacted, [$key => self::REDACTED]);
        }

        return $redacted;
    }

    /**
     * The same for a query value, which nests under `deepObject`: every leaf is
     * a secret, and a list keeps one item to show what its items look like.
     *
     * @return string|array<array-key, mixed>
     */
    private function redactedQueryValue(mixed $value): string|array
    {
        if (!is_array($value)) {
            return self::REDACTED;
        }

        return array_map($this->redactedQueryValue(...), array_is_list($value) ? array_slice($value, 0, 1) : $value);
    }

    /**
     * @param array<array-key, mixed> $value
     * @param list<string> $segments
     */
    private function redactBodyPath(array &$value, array $segments): void
    {
        $key = $segments[0];
        if (!array_key_exists($key, $value)) {
            return;
        }
        if (count($segments) === 1) {
            $value[$key] = self::REDACTED;

            return;
        }
        if (is_array($value[$key])) {
            /** @var array<array-key, mixed> $nested */
            $nested = $value[$key];
            $this->redactBodyPath($nested, array_slice($segments, 1));
            $value[$key] = $nested;
        }
    }

    /**
     * Byte-bounded body preview that never cuts a UTF-8 sequence in half.
     */
    private function truncate(string $body): string
    {
        if (strlen($body) <= self::MAX_BODY_BYTES) {
            return $body;
        }
        $cut = substr($body, 0, self::MAX_BODY_BYTES);
        while ($cut !== '' && (ord($cut[strlen($cut) - 1]) & 0b1100_0000) === 0b1000_0000) {
            $cut = substr($cut, 0, -1);
        }
        if ($cut !== '' && (ord($cut[strlen($cut) - 1]) & 0b1100_0000) === 0b1100_0000) {
            $cut = substr($cut, 0, -1);
        }

        return $cut . '...[truncated]';
    }

    private function quote(string $value): string
    {
        return "'" . str_replace("'", "'\\''", $value) . "'";
    }
}
