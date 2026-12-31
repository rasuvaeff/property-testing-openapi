<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * The wire view of a parameter schema. A parameter travels as text, so
 * neither OAS 3.0 `nullable` nor a 3.1 `null` member of a type union has a
 * representation ("absent" is the optional branch), and both leave every
 * nested schema together with `null` enum members and a `null` const.
 *
 * A location or a style can narrow it further, and always by construction: a
 * path parameter has to stay inside its template segment after
 * percent-decoding, so its strings are generated non-empty and without `/` or
 * `\`, and a format that always carries a slash fails closed; a delimited
 * query parameter has no escape for its own separator, so no generated string
 * may carry one.
 *
 * @internal
 */
final readonly class ParameterSchemas
{
    /**
     * What a plain string under `style: cookie` is generated without: the
     * printable characters RFC 6265 leaves out of a `cookie-octet`, and the
     * two a SAPI decodes in `$_COOKIE` although the style says the value
     * travels as it is.
     */
    private const string RAW_COOKIE_EXCLUDED = ' ",;\\%+';

    private const array SLASH_FORMATS = ['uri', 'uri-reference', 'url'];

    /**
     * The separator each delimited style joins its items with. The style has
     * no escape for it, so a value carrying one is unrepresentable rather
     * than merely awkward — {@see ParameterSerializer::delimited()} refuses to
     * emit it, and refusing at generation time is the difference between a
     * narrowed domain and four runs in five dying on an error that cannot
     * shrink.
     */
    private const array STYLE_SEPARATORS = [
        'spaceDelimited' => ' ',
        'pipeDelimited' => '|',
    ];

    /**
     * @param array<string, mixed> $schema
     * @param 'path'|'query'|'header'|'cookie' $location
     * @return array<string, mixed>
     */
    public function forLocation(array $schema, string $location, string $style = 'form'): array
    {
        $schema = SchemaShape::withoutNullBranch($schema);
        if ($location === 'header') {
            return $this->rewrite($schema, path: false, separator: null, header: SchemaShape::isArray($schema) || SchemaShape::isObject($schema) ? 'delimited' : 'scalar');
        }

        if (self::isRawCookie($location, $style)) {
            return $this->rewrite($schema, path: false, separator: null, header: 'cookie');
        }

        return $this->rewrite($schema, $location === 'path', self::separatorOf($location, $style, $schema));
    }

    /**
     * The characters a generated value for this parameter may not contain, or
     * `null` when nothing about the wire forbids one.
     *
     * A header used to impose nothing here, because a value that carried the
     * style's comma could be percent-encoded past it. It cannot any more: a
     * header field value is read exactly as sent (openapi-contract#66), so the
     * comma of a list or an object header separates whatever a member meant by
     * it, and the optional whitespace RFC 9110 allows around that comma is
     * stripped from both ends of every member. A scalar header is untouched by
     * both rules and keeps the whole alphabet.
     *
     * @param array<string, mixed> $schema
     */
    public static function separatorOf(string $location, string $style, array $schema = []): ?string
    {
        if ($location === 'header') {
            $schema = SchemaShape::withoutNullBranch($schema);

            // A space is out of the generated alphabet whatever the shape: a
            // field value is read with the optional whitespace stripped from
            // both ends, and a generator does not control where in a string
            // its space lands. A list or an object loses the comma too, which
            // is what separates its members now that nothing escapes it. An
            // enum member or a const is judged by {@see isHeaderSafe()}
            // instead — an interior space is read as sent (#129).
            return SchemaShape::isArray($schema) || SchemaShape::isObject($schema) ? ', ' : ' ';
        }

        if (self::isRawCookie($location, $style)) {
            return self::RAW_COOKIE_EXCLUDED;
        }

        return $location === 'query' ? (self::STYLE_SEPARATORS[$style] ?? null) : null;
    }

    /** `style: cookie` (OAS 3.2) sends the value with nothing escaped. */
    public static function isRawCookie(string $location, string $style): bool
    {
        return $location === 'cookie' && $style === 'cookie';
    }

    /**
     * Whether every string of a value is read back as sent from a cookie
     * whose style escapes nothing: no `;`, no control character, no
     * whitespace at either end. Wider than the generated alphabet for the
     * reason {@see isHeaderSafe()} is: a `pattern`, a `format`, an enum
     * member or a const brings an alphabet of its own.
     */
    public static function isCookieSafe(mixed $value): bool
    {
        if (is_string($value)) {
            return $value === '' || preg_match('/\A[\x21-\x3a\x3c-\x7e\x80-\xff](?:[\x20-\x3a\x3c-\x7e\x80-\xff]*[\x21-\x3a\x3c-\x7e\x80-\xff])?\z/', $value) === 1;
        }
        if (!is_array($value)) {
            return true;
        }
        foreach (array_keys($value) as $key) {
            if (is_string($key) && (str_contains($key, '=') || !self::isCookieSafe($key))) {
                return false;
            }
            if (!self::isCookieSafe($value[$key])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether every string of a generated value survives its style's
     * separator. The schema rewrite constructs values without it; this guards
     * what the rewrite cannot see — a `pattern`, whose alphabet is the
     * pattern's own.
     */
    public function isSeparatorSafe(mixed $value, string $separator): bool
    {
        if (is_string($value)) {
            // `$separator` is a set of characters, not one string to look for:
            // a header excludes both the comma it splits on and the whitespace
            // trimmed around it.
            return strcspn($value, $separator) === strlen($value);
        }
        if (!is_array($value)) {
            return true;
        }
        foreach (array_keys($value) as $key) {
            if (is_string($key) && str_contains($key, $separator)) {
                return false;
            }
            if (!$this->isSeparatorSafe($value[$key], $separator)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether every string of a value can travel as an HTTP field value and
     * be read back as sent. RFC 9110 admits visible characters, obs-text
     * (`\x80`–`\xff`, which is how a UTF-8 value travels) and interior
     * whitespace; a PSR-7 implementation refuses the rest outright — a
     * newline in a header is a request smuggling primitive, not a value. The
     * whitespace at either end is stripped by the reader, so a string that
     * starts or ends with it is not read as sent; an interior space is
     * (#129). A member of a list or an object (`$delimited`) additionally
     * cannot carry the comma that separates the members, because nothing
     * escapes it.
     *
     * The schema rewrite keeps generated plain strings inside a narrower
     * alphabet; this is the judgement for what it cannot see — a `pattern`, a
     * `format`, an enum member or a const, whose alphabet is their own — the
     * same one {@see ParameterSerializer::assertTransmittableHeader()} makes.
     */
    public function isHeaderSafe(mixed $value, bool $delimited = false): bool
    {
        if (is_string($value)) {
            if ($delimited && str_contains($value, ',')) {
                return false;
            }

            return preg_match('/\A[\x21-\x7e\x80-\xff](?:[\x20-\x7e\x80-\xff]*[\x21-\x7e\x80-\xff])?\z/', $value) === 1 || $value === '';
        }
        if (!is_array($value)) {
            return true;
        }
        foreach (array_keys($value) as $key) {
            if (is_string($key) && !$this->isHeaderSafe($key, $delimited)) {
                return false;
            }
            if (!$this->isHeaderSafe($value[$key], $delimited)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether every string of a generated path value (scalar, list item,
     * map key or value) survives the template segment.
     */
    public function isPathSafe(mixed $value): bool
    {
        if (is_string($value)) {
            return $value !== '' && !str_contains($value, '/') && !str_contains($value, '\\');
        }
        if (!is_array($value)) {
            return true;
        }
        foreach (array_keys($value) as $key) {
            if (is_string($key) && !$this->isPathSafe($key)) {
                return false;
            }
            if (!$this->isPathSafe($value[$key])) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $schema
     * @param null|'scalar'|'delimited'|'cookie' $header the header shape the
     *        value is judged by, `null` off the header wire; `cookie` is a
     *        cookie whose style escapes nothing
     * @return array<string, mixed>
     */
    private function rewrite(array $schema, bool $path, ?string $separator, ?string $header = null): array
    {
        $schema = SchemaShape::withoutNullBranch($schema);
        unset($schema['nullable']);
        $schema = $this->withoutNullType($schema);
        if (array_key_exists('const', $schema) && $schema['const'] === null) {
            throw UnsupportedGeneration::forSchema('a parameter cannot carry a null const');
        }
        if (is_array($schema['enum'] ?? null)) {
            /** @var array<array-key, mixed> $enum */
            $enum = $schema['enum'];
            $members = array_values(array_filter($enum, static fn(mixed $member): bool => $member !== null));
            if ($members === []) {
                throw UnsupportedGeneration::forSchema('a parameter enum needs a non-null member');
            }
            $schema['enum'] = $members;
        }
        if ($path) {
            $schema = $this->pathSegment($schema);
        }
        if ($separator !== null) {
            $schema = $this->delimitedItem($schema, $separator);
        }
        if ($header !== null) {
            $schema = $this->headerMember($schema, $header);
        }
        foreach (['items', 'additionalProperties', 'not'] as $keyword) {
            /** @var array<array-key, mixed>|null $raw */
            $raw = $schema[$keyword] ?? null;
            if (is_array($raw) && !array_is_list($raw)) {
                /** @var array<string, mixed> $nested */
                $nested = $raw;
                $schema[$keyword] = $this->rewrite($nested, $path, $separator, $header);
            }
        }
        if (is_array($schema['properties'] ?? null)) {
            /** @var array<array-key, mixed> $properties */
            $properties = $schema['properties'];
            foreach (array_keys($properties) as $name) {
                if (is_array($properties[$name]) && !array_is_list($properties[$name])) {
                    /** @var array<string, mixed> $property */
                    $property = $properties[$name];
                    $properties[$name] = $this->rewrite($property, $path, $separator, $header);
                }
            }
            $schema['properties'] = $properties;
        }
        foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
            /** @var array<array-key, mixed>|null $raw */
            $raw = $schema[$keyword] ?? null;
            if (!is_array($raw) || !array_is_list($raw)) {
                continue;
            }
            /** @var list<mixed> $branches */
            $branches = $raw;
            $schema[$keyword] = array_map(function (mixed $branch) use ($path, $separator, $header): mixed {
                if (!is_array($branch) || array_is_list($branch)) {
                    return $branch;
                }

                /** @var array<string, mixed> $branch */
                return $this->rewrite($branch, $path, $separator, $header);
            }, $branches);
        }

        return $schema;
    }

    /**
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function pathSegment(array $schema): array
    {
        if (array_key_exists('const', $schema) && !$this->isPathSafe($schema['const'])) {
            throw UnsupportedGeneration::forSchema('path parameter const cannot be carried by a template segment');
        }
        if (is_array($schema['enum'] ?? null)) {
            /** @var array<array-key, mixed> $enum */
            $enum = $schema['enum'];
            $safe = array_values(array_filter($enum, $this->isPathSafe(...)));
            if ($safe === []) {
                throw UnsupportedGeneration::forSchema('no path parameter enum member can be carried by a template segment');
            }
            $schema['enum'] = $safe;
        }
        if (!$this->isStringSchema($schema)) {
            return $schema;
        }
        /** @var string|null $rawFormat */
        $rawFormat = $schema['format'] ?? null;
        $format = is_string($rawFormat) ? $rawFormat : null;
        if ($format !== null && in_array($format, self::SLASH_FORMATS, strict: true)) {
            throw UnsupportedGeneration::forSchema(sprintf('path parameter format "%s" always carries a slash', $format));
        }
        if (!isset($schema['minLength'])) {
            $schema['minLength'] = 1;
        } elseif (is_int($schema['minLength'])) {
            $schema['minLength'] = max(1, $schema['minLength']);
        }

        return $schema;
    }

    /**
     * OAS 3.1 spells the absent branch as a `null` member of a type union, the
     * way 3.0 spells it `nullable`. A parameter travels as text and has no
     * representation for either.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function withoutNullType(array $schema): array
    {
        $declared = $schema['type'] ?? null;
        if (!is_array($declared) || !in_array('null', $declared, strict: true)) {
            return $schema;
        }
        $types = [];
        /** @var mixed $type */
        foreach ($declared as $type) {
            if ($type === 'null') {
                continue;
            }
            if (!is_string($type)) {
                // Malformed, and not ours to repair: the compiler fails closed
                // on it with a message about the type it actually found.
                return $schema;
            }
            $types[] = $type;
        }
        if ($types === []) {
            throw UnsupportedGeneration::forSchema('a parameter type union needs a member other than null');
        }
        $schema['type'] = count($types) === 1 ? $types[0] : $types;

        return $schema;
    }

    /**
     * A delimited style joins its items with a character it cannot escape, so
     * a value carrying one is unrepresentable. The members that can be
     * narrowed are narrowed here — a `const` or an `enum` fails closed or
     * loses the unusable members — and the alphabet of a plain string is
     * narrowed by the compiler; a `pattern` is the one form neither can see,
     * and {@see isSeparatorSafe()} guards it.
     *
     * @param array<string, mixed> $schema
     * @return array<string, mixed>
     */
    private function delimitedItem(array $schema, string $separator): array
    {
        if (array_key_exists('const', $schema) && !$this->isSeparatorSafe($schema['const'], $separator)) {
            throw UnsupportedGeneration::forSchema(sprintf('a delimited parameter const cannot contain "%s"', $separator));
        }
        if (is_array($schema['enum'] ?? null)) {
            /** @var array<array-key, mixed> $enum */
            $enum = $schema['enum'];
            $safe = array_values(array_filter($enum, fn(mixed $member): bool => $this->isSeparatorSafe($member, $separator)));
            if ($safe === []) {
                throw UnsupportedGeneration::forSchema(sprintf('no delimited parameter enum member can avoid "%s"', $separator));
            }
            $schema['enum'] = $safe;
        }

        return $schema;
    }

    /**
     * A header const or enum member that cannot be read back as sent is
     * refused at compile time, not discovered as a run-time exhaustion: a
     * member with whitespace at either end, a control character, or — for a
     * list or an object — a comma (#123, #129).
     *
     * @param array<string, mixed> $schema
     * @param 'scalar'|'delimited'|'cookie' $shape
     * @return array<string, mixed>
     */
    private function headerMember(array $schema, string $shape): array
    {
        $label = $shape === 'cookie' ? 'cookie' : 'header';
        $isSafe = fn(mixed $value): bool => $shape === 'cookie'
            ? self::isCookieSafe($value)
            : $this->isHeaderSafe($value, $shape === 'delimited');
        if (array_key_exists('const', $schema) && !$isSafe($schema['const'])) {
            throw UnsupportedGeneration::forSchema('a ' . $label . ' const cannot be carried by a field value as sent');
        }
        if (is_array($schema['enum'] ?? null)) {
            /** @var array<array-key, mixed> $enum */
            $enum = $schema['enum'];
            $safe = array_values(array_filter($enum, $isSafe));
            if ($safe === []) {
                throw UnsupportedGeneration::forSchema('no ' . $label . ' enum member can be carried by a field value as sent');
            }
            $schema['enum'] = $safe;
        }

        return $schema;
    }

    /** @param array<string, mixed> $schema */
    private function isStringSchema(array $schema): bool
    {
        if (($schema['type'] ?? null) === 'string') {
            return true;
        }
        if (is_array($schema['type'] ?? null)) {
            /** @var array<array-key, mixed> $type */
            $type = $schema['type'];

            return in_array('string', $type, strict: true);
        }

        return !array_key_exists('type', $schema) && (array_key_exists('format', $schema) || array_key_exists('pattern', $schema) || array_key_exists('minLength', $schema) || array_key_exists('maxLength', $schema));
    }
}
