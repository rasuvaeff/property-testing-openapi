<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile;

use DateTimeImmutable;
use Rasuvaeff\OpenApiContract\SchemaCheck;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;

/**
 * Compiles the string, integer, and number schema sections.
 *
 * @internal
 */
final readonly class ScalarArbitraries
{
    private const int MAX_STRING_LENGTH = 64;

    /**
     * A number with no declared bound is drawn from ±1000. A bound declared
     * on one side only and lying past that window takes the other side this
     * far from itself, so `minimum: 1900` alone draws from 1900..3900 (#155);
     * a bound inside the window keeps the window's opposite end.
     */
    private const int DEFAULT_WINDOW = 2000;

    /** Twice the retry budget of `Gen::filter()`, so the probe dominates it. */
    private const int PATTERN_PROBES = 200;

    private const int PATTERN_PROBE_SEED = 7;

    /**
     * The length band each format generator can produce; a length window
     * outside it cannot be satisfied and fails closed at compile time.
     *
     * @var array<string, array{int, int}>
     */
    /** Every format {@see string()} has a generator of its own for. */
    private const array GENERATED_FORMATS = ['password', 'uuid', 'email', 'ipv4', 'uri', 'uri-reference', 'url', 'date-time', 'date', 'hostname', 'ipv6', 'time', 'duration'];

    private const array FORMAT_LENGTHS = [
        'uuid' => [36, 36],
        'email' => [6, 36],
        'ipv4' => [7, 15],
        'uri' => [12, 55],
        'uri-reference' => [12, 55],
        'url' => [12, 55],
        'date-time' => [29, 29],
        'date' => [10, 10],
        'hostname' => [1, 32],
        'ipv6' => [15, 39],
        'time' => [9, 14],
        'duration' => [8, 11],
    ];

    /**
     * Printable ASCII, the domain {@see Gen::stringOf()} draws from. Spelled
     * out so a character can be taken out of it: a delimited query parameter
     * cannot carry its own separator, and narrowing the alphabet is the
     * constructive way to say so — the alternative is a filter that rejects
     * four generated strings in five.
     */
    private const string PRINTABLE_ASCII = ' !"#$%&\'()*+,-./0123456789:;<=>?@ABCDEFGHIJKLMNOPQRSTUVWXYZ[\\]^_`abcdefghijklmnopqrstuvwxyz{|}~';

    public function __construct(
        private SchemaFacts $facts,
        private string $excludedCharacters = '',
    ) {}

    /**
     * Decimal places the multiple carries, so a product can be rounded back to
     * a value a strict server recognises. Beyond `PHP_FLOAT_DIG` the digits are
     * noise rather than precision.
     */
    private function decimals(float $multiple): int
    {
        $rendered = rtrim(sprintf('%.*F', PHP_FLOAT_DIG, $multiple), '0');

        return strlen(explode('.', $rendered . '.')[1]);
    }

    /**
     * Whether a pattern can produce a string inside the length window. The
     * probe is deterministic and twice the retry budget `Gen::filter()` would
     * have had, so a window it cannot hit is one the filter would exhaust —
     * reported here, naming both constraints, instead of as a run-time
     * `GenerationExhausted` the package's own rules call a defect.
     *
     * @param ArbitraryInterface<string> $arbitrary
     */
    private function fitsLengthWindow(ArbitraryInterface $arbitrary, int $min, int $max): bool
    {
        $random = new Random(self::PATTERN_PROBE_SEED);
        for ($probe = 0; $probe < self::PATTERN_PROBES; ++$probe) {
            /** @var mixed $value */
            $value = $arbitrary->generate($random)->value;
            if (is_string($value) && mb_strlen($value) >= $min && mb_strlen($value) <= $max) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $schema
     * @return ArbitraryInterface<string>
     */
    public function string(array $schema): ArbitraryInterface
    {
        $min = $this->facts->nonNegativeInt($schema, 'minLength', 0);
        $max = $this->facts->budgeted($schema, 'maxLength', $min, self::MAX_STRING_LENGTH);
        if ($min > $max) {
            throw UnsupportedGeneration::forSchema('minLength exceeds maxLength or the generation budget');
        }
        $format = $schema['format'] ?? null;
        if ($format !== null && !is_string($format)) {
            throw UnsupportedGeneration::forSchema('format must be a string');
        }
        $pattern = $schema['pattern'] ?? null;
        if ($pattern !== null && !is_string($pattern)) {
            throw UnsupportedGeneration::forSchema('pattern must be a string');
        }
        if ($format !== null && !in_array($format, self::GENERATED_FORMATS, strict: true) && !SchemaCheck::assertsFormat('string', $format)) {
            // An annotation the contract does not check — `phone`, `byte`, a
            // format of the document's own — admits every string, so the
            // string is drawn as if no format were declared. Whether it is an
            // annotation is the contract's answer, never a copy of its list
            // (#168); an asserted format with no generator still refuses.
            $format = null;
        }
        if ($pattern !== null && $format !== null && $format !== 'password') {
            throw UnsupportedGeneration::forSchema(sprintf('pattern combined with format "%s" is outside the supported subset', $format));
        }
        $band = $format === null ? null : (self::FORMAT_LENGTHS[$format] ?? null);
        if ($format !== null && $band !== null && ($band[0] > $max || $band[1] < $min)) {
            throw UnsupportedGeneration::forSchema(sprintf('format "%s" cannot satisfy the length window', $format));
        }
        if ($max === 0) {
            return Gen::constant('');
        }
        /** @var ArbitraryInterface<string> $arbitrary */
        $arbitrary = match ($format) {
            // `password` is a UI-obscuring annotation in OAS, not an assertion.
            null, 'password' => $this->plainString($min, $max),
            'uuid' => Gen::uuid(),
            'email' => Gen::email(),
            'ipv4' => Gen::ipv4(),
            'uri', 'uri-reference', 'url' => Gen::url(),
            'date-time' => Gen::map(Gen::datetime(), static function (DateTimeImmutable $value): string {
                return $value->format(DATE_RFC3339_EXTENDED);
            }),
            'date' => Gen::map(Gen::datetime(), static function (DateTimeImmutable $value): string {
                return $value->format('Y-m-d');
            }),
            'hostname' => $this->hostname($min, $max),
            'ipv6' => $this->ipv6(),
            'time' => $this->time(),
            'duration' => $this->duration(),
            default => throw UnsupportedGeneration::forSchema(sprintf('format "%s" is outside the supported format subset', $format)),
        };
        if ($pattern !== null) {
            try {
                $arbitrary = Gen::stringMatching($pattern);
            } catch (\InvalidArgumentException $exception) {
                throw UnsupportedGeneration::forSchema(sprintf('pattern is not supported: %s', $exception->getMessage()));
            }
        }

        if ($pattern !== null && !$this->fitsLengthWindow($arbitrary, $min, $max)) {
            throw UnsupportedGeneration::forSchema(sprintf('pattern cannot satisfy the length window [%d, %d]', $min, $max));
        }
        if ($format !== null || $pattern !== null) {
            return Gen::filter($arbitrary, static fn(string $value): bool => mb_strlen($value) >= $min
                && mb_strlen($value) <= $max);
        }

        return $arbitrary;
    }

    /**
     * One to three dot-separated labels, each a letter followed by up to nine
     * letters or digits: a name every reader of RFC 1123 accepts, and one the
     * contract's `hostname` check accepts (#168).
     *
     * @return ArbitraryInterface<string>
     */
    private function hostname(int $min, int $max): ArbitraryInterface
    {
        [$shortest, $longest] = self::FORMAT_LENGTHS['hostname'];
        if ($min <= $shortest && $max >= $longest) {
            /** @var ArbitraryInterface<string> $hostname */
            $hostname = Gen::stringMatching('^[a-z][a-z0-9]{0,9}(\\.[a-z][a-z0-9]{0,9}){0,2}$');

            return $hostname;
        }

        // A length window is met by construction, not by filtering the draw
        // above: its long names are rare, and a filter for them exhausts
        // (#185). The length is drawn first, then split into one to three
        // labels of one to ten characters.
        return Gen::flatMap(
            Gen::intBetween(max($min, $shortest), min($max, $longest)),
            static fn(int $length): ArbitraryInterface => Gen::flatMap(
                Gen::intBetween(intdiv($length + 11, 11), min(3, intdiv($length + 1, 2))),
                static function (int $labels) use ($length): ArbitraryInterface {
                    $characters = $length - ($labels - 1);
                    $parts = [];
                    for ($label = 0; $label < $labels; ++$label) {
                        $size = intdiv($characters, $labels) + ($label < $characters % $labels ? 1 : 0);
                        $parts[] = sprintf('[a-z][a-z0-9]{%d}', $size - 1);
                    }

                    /** @var ArbitraryInterface<string> $hostname */
                    $hostname = Gen::stringMatching('^' . implode('\\.', $parts) . '$');

                    return $hostname;
                },
            ),
        );
    }

    /**
     * Eight groups of one to four lowercase hex digits, uncompressed: the
     * full RFC 4291 form, with no `::` for a reader to disagree about.
     *
     * @return ArbitraryInterface<string>
     */
    private function ipv6(): ArbitraryInterface
    {
        $group = Gen::intBetween(0, 0xffff);

        return Gen::map(
            Gen::tuple($group, $group, $group, $group, $group, $group, $group, $group),
            static fn(array $groups): string => implode(':', array_map(static fn(mixed $group): string => dechex((int) $group), $groups)),
        );
    }

    /**
     * An RFC 3339 `full-time`: hours, minutes and seconds with a `Z` or a
     * numeric offset. A leap second is left out — whether one is valid
     * depends on a date the value does not carry.
     *
     * @return ArbitraryInterface<string>
     */
    private function time(): ArbitraryInterface
    {
        return Gen::map(
            Gen::tuple(Gen::intBetween(0, 23), Gen::intBetween(0, 59), Gen::intBetween(0, 59), Gen::elements(['Z', '+01:00', '-08:30'])),
            static function (mixed $parts): string {
                /** @var array{int, int, int, string} $parts */
                return sprintf('%02d:%02d:%02d%s', $parts[0], $parts[1], $parts[2], $parts[3]);
            },
        );
    }

    /**
     * An ISO 8601 duration of days, hours and minutes (`P3DT4H5M`): the form
     * both RFC 3339 appendix A and the contract's check read the same way.
     *
     * @return ArbitraryInterface<non-empty-string>
     */
    private function duration(): ArbitraryInterface
    {
        return Gen::map(
            Gen::tuple(Gen::intBetween(1, 30), Gen::intBetween(0, 23), Gen::intBetween(0, 59)),
            static function (mixed $parts): string {
                /** @var array{int, int, int} $parts */
                return sprintf('P%dDT%dH%dM', $parts[0], $parts[1], $parts[2]);
            },
        );
    }

    /**
     * @param int<0, max> $min
     * @param int<1, max> $max the zero-length window is answered before this
     * @return ArbitraryInterface<string>
     */
    private function plainString(int $min, int $max): ArbitraryInterface
    {
        if ($this->excludedCharacters === '') {
            return Gen::stringOf($min, $max);
        }
        $alphabet = str_replace(str_split($this->excludedCharacters), '', self::PRINTABLE_ASCII);
        if ($alphabet === '') {
            throw UnsupportedGeneration::forSchema('the excluded characters leave no alphabet');
        }

        /** @var ArbitraryInterface<string> $arbitrary */
        $arbitrary = Gen::stringFrom($alphabet, minLength: $min, maxLength: $max);

        return $arbitrary;
    }

    /**
     * @param array<string, mixed> $schema
     * @return ArbitraryInterface<int>
     */
    public function integer(array $schema): ArbitraryInterface
    {
        $schema = SchemaFacts::exclusiveBounds($schema, integer: true);
        $min = $this->facts->integerBound($schema, 'minimum', -1000);
        $max = $this->facts->integerBound($schema, 'maximum', 1000);
        if (($schema['exclusiveMinimum'] ?? false) === true) {
            if ($min === PHP_INT_MAX) {
                throw UnsupportedGeneration::forSchema('integer bounds leave no value');
            }

            ++$min;
        }
        if (($schema['exclusiveMaximum'] ?? false) === true) {
            if ($max === PHP_INT_MIN) {
                throw UnsupportedGeneration::forSchema('integer bounds leave no value');
            }

            --$max;
        }
        if ($min > $max && !array_key_exists('maximum', $schema)) {
            $max = $min > PHP_INT_MAX - self::DEFAULT_WINDOW ? PHP_INT_MAX : $min + self::DEFAULT_WINDOW;
        } elseif ($min > $max && !array_key_exists('minimum', $schema)) {
            $min = $max < PHP_INT_MIN + self::DEFAULT_WINDOW ? PHP_INT_MIN : $max - self::DEFAULT_WINDOW;
        }
        if ($min > $max) {
            throw UnsupportedGeneration::forSchema('integer bounds leave no value');
        }

        $multiple = $schema['multipleOf'] ?? null;
        if ($multiple === null) {
            return Gen::intBetween($min, $max);
        }
        if (!is_int($multiple) || $multiple <= 0) {
            throw UnsupportedGeneration::forSchema('integer multipleOf must be a positive integer');
        }
        $first = $this->ceilDiv($min, $multiple);
        $last = $this->floorDiv($max, $multiple);
        if ($first > $last) {
            throw UnsupportedGeneration::forSchema('integer multipleOf leaves no value');
        }

        return Gen::map(
            Gen::intBetween($first, $last),
            fn(int $value): int => $this->multiply($value, $multiple),
        );
    }

    /**
     * @param array<string, mixed> $schema
     * @return ArbitraryInterface<float>
     */
    public function number(array $schema): ArbitraryInterface
    {
        $schema = SchemaFacts::exclusiveBounds($schema, integer: false);
        $min = $this->facts->numberBound($schema, 'minimum', -1000.0);
        $max = $this->facts->numberBound($schema, 'maximum', 1000.0);
        if (!is_finite($min) || !is_finite($max)) {
            throw UnsupportedGeneration::forSchema('number bounds must be finite');
        }
        $exclusiveMinimum = ($schema['exclusiveMinimum'] ?? false) === true;
        $exclusiveMaximum = ($schema['exclusiveMaximum'] ?? false) === true;
        if ($exclusiveMinimum) {
            $min = $this->nextUp($min);
        }
        if ($exclusiveMaximum) {
            $max = $this->nextDown($max);
        }
        if ($min > $max && !array_key_exists('maximum', $schema)) {
            $max = $min + (float) self::DEFAULT_WINDOW;
        } elseif ($min > $max && !array_key_exists('minimum', $schema)) {
            $min = $max - (float) self::DEFAULT_WINDOW;
        }
        if ($min > $max) {
            throw UnsupportedGeneration::forSchema('number bounds leave no value');
        }

        $multiple = $schema['multipleOf'] ?? null;
        if ($multiple === null) {
            return Gen::floatBetween($min, $max);
        }
        if (!is_int($multiple) && !is_float($multiple)) {
            throw UnsupportedGeneration::forSchema('number multipleOf must be numeric');
        }
        if ($multiple <= 0 || !is_finite((float) $multiple)) {
            throw UnsupportedGeneration::forSchema('number multipleOf must be positive and finite');
        }
        $first = $this->multipleIndex(ceil($min / (float) $multiple));
        $last = $this->multipleIndex(floor($max / (float) $multiple));
        if ($first > $last) {
            throw UnsupportedGeneration::forSchema('number multipleOf leaves no value');
        }

        $decimals = $this->decimals((float) $multiple);
        // `round($k * $m, $decimals)` is the decimal multiple it means only
        // while `$k * $m` needs no more than the PHP_FLOAT_DIG significant
        // digits every double spells back exactly. 2^53 is not that limit:
        // between 10^15 and 2^53 adjacent doubles sit more than one unit of
        // the last decimal apart, and `round()` lands on a neighbour, past
        // `maximum` (850000000000000.1 for 8.5e14, #145) or on a decimal that
        // is no multiple (#133). Refused here rather than discovered on a
        // rejected case. A multiple that divides one (`1`, `0.5`, `0.25`) is
        // exempt: every double past 2^53 is an integer, and an integer is a
        // multiple of it.
        $reach = max(abs($min), abs($max));
        if (fmod(1.0, (float) $multiple) !== 0.0 && $reach * (float) (10 ** $decimals) > (float) (10 ** PHP_FLOAT_DIG)) {
            throw UnsupportedGeneration::forSchema(sprintf('number multipleOf %s cannot be spelled exactly up to %s: the multiples need more than the %d significant digits a double holds', json_encode($multiple, JSON_THROW_ON_ERROR), json_encode($reach, JSON_THROW_ON_ERROR), PHP_FLOAT_DIG));
        }

        // `ceil($min / $m)` is computed in binary, and a bound one bit off a
        // decimal multiple can round the quotient onto it: `maximum`
        // 3070.7999999999997 over `multipleOf` 0.3 gives index 10236, whose
        // decimal 3070.8 lies above the bound.
        while ($first <= $last && self::multipleOf($first, (float) $multiple, $decimals) < $min) {
            ++$first;
        }
        while ($last >= $first && self::multipleOf($last, (float) $multiple, $decimals) > $max) {
            --$last;
        }
        if ($first > $last) {
            throw UnsupportedGeneration::forSchema('number multipleOf leaves no value');
        }

        return Gen::map(
            Gen::intBetween($first, $last),
            static fn(int $value): float => self::multipleOf($value, (float) $multiple, $decimals),
        );
    }

    /**
     * The `$index`-th multiple, spelled as the decimal it means.
     *
     * `3 * 0.1` is `0.30000000000000004`, and `0.3` is the number a reader of
     * the JSON text recognises, so the product is rounded back to the
     * precision the multiple carries. The contract judges `multipleOf` on
     * that decimal since 0.12.1 (openapi-contract#151): `64.1` is a multiple
     * of `0.1` and `64.10000000000001` is not, whatever extension the machine
     * has loaded. Before that its float path demanded the product from
     * about `64` upward and rejected the decimal, which is what #117 was.
     */
    private static function multipleOf(int $index, float $multiple, int $decimals): float
    {
        return round((float) $index * $multiple, $decimals);
    }

    private function ceilDiv(int $dividend, int $divisor): int
    {
        $quotient = intdiv($dividend, $divisor);

        return $dividend > 0 && $dividend % $divisor !== 0 ? $quotient + 1 : $quotient;
    }

    private function floorDiv(int $dividend, int $divisor): int
    {
        $quotient = intdiv($dividend, $divisor);

        return $dividend < 0 && $dividend % $divisor !== 0 ? $quotient - 1 : $quotient;
    }

    private function multiply(int $left, int $right): int
    {
        if (($left > 0 && $left > intdiv(PHP_INT_MAX, $right))
            || ($left < 0 && $left < intdiv(PHP_INT_MIN, $right))
        ) {
            throw UnsupportedGeneration::forSchema('integer multipleOf result is outside the integer range');
        }

        return $left * $right;
    }

    private function multipleIndex(float $index): int
    {
        // PHP cannot represent PHP_INT_MAX as a float: the nearest double is
        // PHP_INT_MAX + 1. Refuse that edge rather than cast it to PHP_INT_MIN.
        if (!is_finite($index) || $index < (float) PHP_INT_MIN || $index >= (float) PHP_INT_MAX) {
            throw UnsupportedGeneration::forSchema('number multipleOf index is outside the supported integer range');
        }

        return (int) $index;
    }

    private function nextUp(float $value): float
    {
        return $this->adjacentFloat($value, towardPositive: true);
    }

    private function nextDown(float $value): float
    {
        return $this->adjacentFloat($value, towardPositive: false);
    }

    private function adjacentFloat(float $value, bool $towardPositive): float
    {
        if ($value === 0.0) {
            return $towardPositive ? 5e-324 : -5e-324;
        }

        $bits = pack('d', $value);
        $littleEndian = ord(pack('d', 1.0)[0]) === 0;
        $indices = $littleEndian ? range(0, 7) : range(7, 0);
        $increment = ($value > 0.0) === $towardPositive;

        foreach ($indices as $index) {
            $byte = ord($bits[$index]);
            if ($increment) {
                $bits[$index] = chr(($byte + 1) & 0xff);
                if ($byte !== 0xff) {
                    break;
                }
            } else {
                $bits[$index] = chr(($byte - 1) & 0xff);
                if ($byte !== 0x00) {
                    break;
                }
            }
        }

        $decoded = unpack('dvalue', $bits);
        $adjacent = is_array($decoded) ? $decoded['value'] : null;
        if (!is_float($adjacent)) {
            throw new \LogicException('Unable to decode an adjacent float');
        }

        return $adjacent;
    }
}
