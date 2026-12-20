<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi;

use Psr\Http\Message\RequestInterface;

/**
 * Secret material kept outside data-only generated request cases.
 *
 * @api
 */
final readonly class Credentials
{
    /** @var array<string, list<string>> */
    public array $headers;

    /** @var array<string, list<string>> */
    public array $query;

    /** @var array<string, list<string>> */
    public array $cookies;

    /**
     * @param array<string, string|list<string>> $headers
     * @param array<string, string|list<string>> $query
     * @param array<string, string|list<string>> $cookies
     */
    public function __construct(
        array $headers = [],
        array $query = [],
        array $cookies = [],
    ) {
        $this->headers = $this->normalizeMap($headers, 'headers');
        $this->query = $this->normalizeMap($query, 'query');
        $this->cookies = $this->normalizeMap($cookies, 'cookies');
    }

    public function apply(RequestInterface $request): RequestInterface
    {
        foreach ($this->headers as $name => $values) {
            $request = $request->withHeader($name, $values);
        }
        if ($this->query !== []) {
            $parts = [];
            foreach ($this->query as $name => $values) {
                foreach ($values as $value) {
                    $parts[] = rawurlencode($name) . '=' . rawurlencode($value);
                }
            }
            $query = $request->getUri()->getQuery();
            $credentialQuery = implode('&', $parts);
            $combinedQuery = $query === '' || $credentialQuery === '' ? $query . $credentialQuery : $query . '&' . $credentialQuery;
            $request = $request->withUri($request->getUri()->withQuery($combinedQuery));
        }
        if ($this->cookies !== []) {
            $cookies = [];
            foreach ($this->cookies as $name => $values) {
                foreach ($values as $value) {
                    $cookies[] = rawurlencode($name) . '=' . rawurlencode($value);
                }
            }
            $existing = $request->getHeaderLine('Cookie');
            $credentialCookies = implode('; ', $cookies);
            $combinedCookies = $existing === '' || $credentialCookies === '' ? $existing . $credentialCookies : $existing . '; ' . $credentialCookies;
            $request = $request->withHeader('Cookie', $combinedCookies);
        }

        return $request;
    }

    /**
     * @param array<array-key, mixed> $map
     *
     * @return array<string, list<string>>
     */
    private function normalizeMap(array $map, string $label): array
    {
        $normalized = [];
        foreach ($map as $name => $values) {
            if (!is_string($name) || $name === '') {
                throw new InvalidConfiguration(sprintf('Credential %s must map names to value lists', $label));
            }
            if (is_string($values)) {
                $normalized[$name] = [$values];

                continue;
            }
            if (!is_array($values) || !array_is_list($values)) {
                throw new InvalidConfiguration(sprintf('Credential %s must map names to value lists', $label));
            }
            foreach (array_keys($values) as $index) {
                if (!is_string($values[$index])) {
                    throw new InvalidConfiguration(sprintf('Credential %s values must be strings', $label));
                }
            }
            /** @var list<string> $values */
            $normalized[$name] = $values;
        }

        return $normalized;
    }
}
