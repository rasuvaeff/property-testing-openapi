<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;
use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;

/**
 * Writes the parts of a case as a multipart payload.
 *
 * @internal
 *
 * @psalm-import-type PartData from ContractSuite
 */
final readonly class MultipartWriter
{
    /**
     * @param list<PartData> $parts
     * @param bool $positional whether the parts are items without names (OAS 3.2)
     */
    public static function write(array $parts, string $boundary, bool $positional): string
    {
        if ($boundary === '' || strlen($boundary) > 70 || preg_match("/^[0-9A-Za-z'()+_,.\/:=? -]+\\z/", $boundary) !== 1) {
            throw new InvalidCase('Multipart boundary is invalid');
        }
        self::assertParts($parts);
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
            if (!$positional) {
                $payload .= 'Content-Disposition: form-data; name="' . self::quoteHeader($name) . '"'
                    . ($part['encoding'] === 'base64' ? '; filename="' . self::quoteHeader($name) . '"' : '') . "\r\n";
            }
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

    /** @param array<array-key, mixed> $parts */
    private static function assertParts(array $parts): void
    {
        /** @var mixed $part */
        foreach ($parts as $part) {
            if (!is_array($part) || !is_string($part['name'] ?? null) || !is_string($part['value'] ?? null) || !is_string($part['encoding'] ?? null)
                || !is_string($part['contentType'] ?? null) || !is_array($part['headers'] ?? null)) {
                throw new InvalidCase('A multipart part must carry string "name", "value", "encoding" and "contentType" members and a map of "headers"');
            }
        }
    }

    private static function quoteHeader(string $value): string
    {
        return str_replace(['\\', '"', "\r", "\n"], ['\\\\', '\\"', '', ''], $value);
    }
}
