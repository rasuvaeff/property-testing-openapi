<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal;

use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;

/**
 * @internal
 */
final readonly class ParameterSerializer
{
    /**
     * @param string|array<array-key, mixed> $value nested only under `deepObject`
     * @param bool $percentEncoded whether this wire escapes a value at all. A
     *        path and a query do; a header does not — HTTP reads a field value
     *        as opaque octets, and the validator reads it as sent
     *        (openapi-contract#66), so encoding one here would put a string on
     *        the wire that no client sends. OpenAPI gives a header only the
     *        `simple` style, and anything else asking to skip the encoding is
     *        a document this generator will not guess at.
     * @param '&'|'; ' $pairSeparator what joins the pairs of an exploded
     *        `form` value: `&` in a query string, `; ` in a cookie string,
     *        where `&` is an ordinary character of a value
     */
    public function serialize(string $name, string|array $value, string $style, bool $explode, bool $allowReserved = false, bool $percentEncoded = true, string $pairSeparator = '&'): string
    {
        if (!$percentEncoded && $style !== 'simple') {
            throw new UnsupportedGeneration(sprintf('Only the simple style is emitted verbatim, not "%s"', $style));
        }

        if ($style === 'deepObject') {
            return $this->deepObject($name, $value, $allowReserved);
        }
        if (is_array($value)) {
            $value = array_is_list($value) ? $this->list($value) : $this->object($value);
        }

        return match ($style) {
            'simple' => $this->simple($value, $explode, ',', $allowReserved, keepEncoded: ',', percentEncoded: $percentEncoded),
            'label' => '.' . $this->simple($value, $explode, $explode ? '.' : ',', $allowReserved, encodeDots: true, keepEncoded: ','),
            'matrix' => $this->matrix($name, $value, $explode, $allowReserved),
            'form' => $this->form($name, $value, $explode, $allowReserved, $pairSeparator),
            'cookie' => $this->cookie($name, $value, $explode),
            'spaceDelimited' => $this->delimited($name, $value, ' ', '%20', $allowReserved),
            'pipeDelimited' => $this->delimited($name, $value, '|', '|', $allowReserved),
            default => throw new UnsupportedGeneration(sprintf('Unsupported parameter style "%s"', $style)),
        };
    }

    /** @param string|list<string>|array<array-key, string> $value */
    private function simple(string|array $value, bool $explode, string $pairSeparator, bool $allowReserved, bool $encodeDots = false, string $keepEncoded = '', bool $percentEncoded = true): string
    {
        if (!$percentEncoded) {
            return $this->verbatimSimple($value, $explode, $pairSeparator);
        }
        if (is_string($value)) {
            return $this->encode($value, $allowReserved, $encodeDots, $keepEncoded);
        }
        if (array_is_list($value)) {
            return implode($pairSeparator, array_map(fn(string $item): string => $this->encode($item, $allowReserved, $encodeDots, $keepEncoded), $this->list($value)));
        }

        $parts = [];
        // PHP cannot keep a numeric-string array key as a string, so the cast
        // belongs here, where the name goes on the wire, and not where the map
        // was built.
        foreach ($this->object($value) as $key => $item) {
            $parts[] = $this->encode((string) $key, $allowReserved, $encodeDots, $keepEncoded) . ($explode ? '=' : ',') . $this->encode($item, $allowReserved, $encodeDots, $keepEncoded);
        }

        return implode($explode ? $pairSeparator : ',', $parts);
    }

    /**
     * Refuses a header name or value that no HTTP field can carry.
     *
     * Percent-encoding used to make this unreachable: a CR or an LF in a case
     * came out as `%0D%0A` and travelled harmlessly. A header is written as
     * sent now (openapi-contract#66), so a case carrying one would be a
     * request-splitting payload if a PSR-7 implementation let it through, and
     * a raw `InvalidArgumentException` from whichever one is installed if it
     * did not. Generated values never reach here — the alphabet and
     * {@see ParameterSchemas::isHeaderSafe()} keep them inside a field value —
     * so this speaks to a hand-written case, in this package's own vocabulary.
     */
    public static function assertTransmittableHeader(string $name, string $value): void
    {
        if (preg_match('/\A[!#$%&\'*+\-.^_`|~0-9A-Za-z]+\z/', $name) !== 1) {
            throw new InvalidCase(sprintf('Header name "%s" is invalid', $name));
        }
        if ($value !== '' && preg_match('/\A[\x21-\x7e\x80-\xff](?:[\x20-\x7e\x80-\xff]*[\x21-\x7e\x80-\xff])?\z/', $value) !== 1) {
            throw new InvalidCase(sprintf('Header "%s" carries a value no HTTP field can', $name));
        }
    }

    /**
     * The same shape as {@see simple()} with nothing escaped. The generated
     * value has already been kept clear of the delimiter and of the optional
     * whitespace around it ({@see ParameterSchemas::separatorOf()}), because
     * without an escape that is the only way a member survives the wire.
     *
     * @param string|list<string>|array<array-key, string> $value
     */
    private function verbatimSimple(string|array $value, bool $explode, string $pairSeparator): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return implode($pairSeparator, $this->list($value));
        }

        $parts = [];
        foreach ($this->object($value) as $key => $item) {
            $parts[] = $key . ($explode ? '=' : ',') . $item;
        }

        return implode($explode ? $pairSeparator : ',', $parts);
    }

    /**
     * Matrix segments are separated by ";" and its unexploded forms join with
     * ",", so neither may come back raw however permissive `allowReserved` is.
     *
     * @param string|array<array-key, string> $value
     */
    private function matrix(string $name, string|array $value, bool $explode, bool $allowReserved): string
    {
        $keep = ';,';
        if (is_string($value)) {
            return ';' . $this->encode($name) . '=' . $this->encode($value, $allowReserved, keepEncoded: $keep);
        }
        if (array_is_list($value)) {
            $values = $this->list($value);
            if (!$explode) {
                return ';' . $this->encode($name) . '=' . implode(',', array_map(fn(string $item): string => $this->encode($item, $allowReserved, keepEncoded: $keep), $values));
            }

            return implode('', array_map(fn(string $item): string => ';' . $this->encode($name) . '=' . $this->encode($item, $allowReserved, keepEncoded: $keep), $values));
        }
        if (!$explode) {
            return ';' . $this->encode($name) . '=' . $this->simple($this->object($value), explode: false, pairSeparator: ',', allowReserved: $allowReserved, keepEncoded: $keep);
        }

        $parts = [];
        foreach ($this->object($value) as $key => $item) {
            $parts[] = ';' . $this->encode((string) $key) . '=' . $this->encode($item, $allowReserved, keepEncoded: $keep);
        }

        return implode('', $parts);
    }

    /** @param string|array<array-key, string> $value */
    private function form(string $name, string|array $value, bool $explode, bool $allowReserved, string $pairSeparator): string
    {
        if (is_string($value)) {
            return $this->pair($name, $value, $allowReserved);
        }
        if (array_is_list($value)) {
            $values = $this->list($value);
            if (!$explode) {
                // The items are joined with "," here, so `allowReserved` must
                // not hand that same "," back raw: the contract would split one
                // item into two and the case would describe a request the
                // server never received.
                return $this->pair($name, implode(',', array_map(fn(string $item): string => $this->encode($item, $allowReserved, keepEncoded: ','), $values)), $allowReserved, valueIsEncoded: true);
            }

            return implode($pairSeparator, array_map(fn(string $item): string => $this->pair($name, $item, $allowReserved), $values));
        }
        if (!$explode) {
            return $this->pair($name, $this->simple($this->object($value), explode: false, pairSeparator: ',', allowReserved: $allowReserved, keepEncoded: ','), $allowReserved, valueIsEncoded: true);
        }

        $parts = [];
        foreach ($this->object($value) as $key => $item) {
            $parts[] = $this->pair((string) $key, $item, $allowReserved);
        }

        return implode($pairSeparator, $parts);
    }

    /**
     * `style: cookie` (OAS 3.2): the pairs of a cookie string with the name
     * and the value as they are. Nothing escapes a `;` or a control character
     * there, and whitespace at either end is stripped by the reader, so such
     * a value is refused rather than sent as another one.
     *
     * @param string|array<array-key, string> $value
     */
    private function cookie(string $name, string|array $value, bool $explode): string
    {
        if (is_string($value)) {
            return $this->rawCookiePair($name, $value);
        }
        if (!$explode) {
            throw new UnsupportedGeneration('The cookie style joins a list or an object only when exploded');
        }

        $parts = [];
        if (array_is_list($value)) {
            foreach ($this->list($value) as $item) {
                $parts[] = $this->rawCookiePair($name, $item);
            }

            return implode('; ', $parts);
        }
        foreach ($this->object($value) as $key => $item) {
            $parts[] = $this->rawCookiePair((string) $key, $item);
        }

        return implode('; ', $parts);
    }

    private function rawCookiePair(string $name, string $value): string
    {
        if ($name === '' || str_contains($name, '=') || !ParameterSchemas::isCookieSafe($name) || !ParameterSchemas::isCookieSafe($value)) {
            throw new InvalidCase(sprintf('Cookie "%s" carries a name or a value the cookie style cannot send as it is', $name));
        }

        return $name . '=' . $value;
    }

    /**
     * @param string|array<array-key, string> $value
     * @param non-empty-string $delimiter the separator as the value reads it
     * @param non-empty-string $wireDelimiter the separator as it goes on the wire;
     *        a raw space is not a legal URI character, so it travels encoded
     */
    private function delimited(string $name, string|array $value, string $delimiter, string $wireDelimiter, bool $allowReserved): string
    {
        if (is_string($value) || !array_is_list($value)) {
            throw new InvalidCase('Delimited query parameters require a list value');
        }
        $items = $this->list($value);
        foreach ($items as $item) {
            // The style has no escape for its own separator: an item carrying
            // one is unrepresentable, not merely awkward to encode.
            if (str_contains($item, $delimiter)) {
                throw new InvalidCase(sprintf('Delimited query parameter values cannot contain "%s"', $delimiter));
            }
        }

        return $this->pair($name, implode($wireDelimiter, array_map(fn(string $item): string => $this->encode($item, $allowReserved), $items)), $allowReserved, valueIsEncoded: true);
    }

    /**
     * One pair per leaf; an empty container has none, at any depth.
     *
     * @param string|array<array-key, mixed> $value
     */
    private function deepObject(string $name, string|array $value, bool $allowReserved): string
    {
        if (is_string($value)) {
            return $this->pair($name, $value, $allowReserved);
        }
        $parts = [];
        foreach (array_keys($value) as $key) {
            // `name[]` would append, and a list of objects written so falls
            // apart into one item per member: the index is always spelled.
            if ($key === '' || strpbrk((string) $key, '[]') !== false) {
                throw new InvalidCase(sprintf('deepObject member name "%s" cannot be written in brackets', $key));
            }
            $member = $value[$key];
            if (!is_string($member) && !is_array($member)) {
                throw new InvalidCase('deepObject parameter members must be strings, lists or objects');
            }
            $pairs = $this->deepObject($name . '[' . $key . ']', $member, $allowReserved);
            if ($pairs !== '') {
                $parts[] = $pairs;
            }
        }

        return implode('&', $parts);
    }

    private function pair(string $name, string $value, bool $allowReserved, bool $valueIsEncoded = false): string
    {
        return $this->encode($name) . '=' . ($valueIsEncoded ? $value : $this->encode($value, $allowReserved));
    }

    /**
     * RFC 3986 reserved characters `allowReserved` may hand back raw — all of
     * them except `+`, which stays `%2B`: a raw plus in a query is read as a
     * space by the validator and by every SAPI (`parse_str()`), so handing it
     * back would not widen the wire but change what it says (#119).
     *
     * @var list<string>
     */
    private const array RESERVED_ENCODED = ['%3A', '%2F', '%3F', '%5B', '%5D', '%40', '%21', '%24', '%27', '%28', '%29', '%2A', '%2C', '%3B'];

    /** @var list<string> */
    private const array RESERVED_RAW = [':', '/', '?', '[', ']', '@', '!', '$', "'", '(', ')', '*', ',', ';'];

    /**
     * @param string $keepEncoded reserved characters this style uses as a
     *        separator, which stay percent-encoded however permissive
     *        `allowReserved` is — leaving one raw would not widen the wire but
     *        change what it says
     */
    private function encode(string $value, bool $allowReserved = false, bool $encodeDots = false, string $keepEncoded = ''): string
    {
        $encoded = rawurlencode($value);
        if ($encodeDots) {
            $encoded = str_replace('.', '%2E', $encoded);
        }
        if (!$allowReserved) {
            return $encoded;
        }
        $search = [];
        $replace = [];
        foreach (self::RESERVED_RAW as $index => $raw) {
            if (str_contains($keepEncoded, $raw)) {
                continue;
            }
            $search[] = self::RESERVED_ENCODED[$index];
            $replace[] = $raw;
        }

        return str_ireplace($search, $replace, $encoded);
    }

    /** @param array<array-key, mixed> $value
     * @return list<string>
     */
    private function list(array $value): array
    {
        if (!array_is_list($value)) {
            throw new InvalidCase('Parameter requires a list value');
        }
        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new InvalidCase('Parameter list values must be strings');
            }
        }

        /** @var list<string> $value */
        return $value;
    }

    /**
     * The member map of an object parameter.
     *
     * The key type is `array-key` and not `string` on purpose: PHP normalizes
     * a numeric-string array key to an integer, so a member the document named
     * `"2020"` really does arrive as `int 2020`. Saying `string` here made the
     * casts that put those names back on the wire look redundant, and the
     * language cannot keep that promise anyway.
     *
     * @param array<array-key, mixed> $value
     * @return array<array-key, string>
     */
    private function object(array $value): array
    {
        if ($value !== [] && array_is_list($value)) {
            throw new InvalidCase('Parameter requires an object value');
        }
        $result = [];
        foreach ($value as $key => $item) {
            if (!is_string($item)) {
                throw new InvalidCase('Parameter object keys and values must be strings');
            }
            // A numeric member name arrives as an integer array key. It is a
            // name the document wrote, not a malformed key — the cast that
            // matters is at the point of use, where it becomes a string
            // argument, not here where it stays an array key.
            $result = array_replace($result, [$key => $item]);
        }

        return $result;
    }
}
