<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\OpenApiContract\SchemaCheck;
use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\OpenApiContract\SchemaDirection;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\Gen;
use Rasuvaeff\PropertyTesting\OpenApi\CallableTransport;
use Rasuvaeff\PropertyTesting\OpenApi\CheckFailed;
use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;
use Rasuvaeff\PropertyTesting\OpenApi\CoverageIncomplete;
use Rasuvaeff\PropertyTesting\OpenApi\CoverageReport;
use Rasuvaeff\PropertyTesting\OpenApi\Credentials;
use Rasuvaeff\PropertyTesting\OpenApi\CredentialsUnavailable;
use Rasuvaeff\PropertyTesting\OpenApi\DocumentExamples;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\AnyValue;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseMaps;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\CompositionArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\ContainerArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\Definitions;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\ScalarArbitraries;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\SchemaFacts;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Compile\Unproducible;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ConstructibleCategories;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CorpusFromEnv;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\DirectionalSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\FormBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\JsonBodyEncoder;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\LazyPhpRedisCorpusClient;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartBodies;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartParser;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartWriter;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\BodyTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\FormatRefusal;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\JsonBodyWitness;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\ParameterTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\PatternWitness;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\ResponseTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\SchemaProbe;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\UndeclaredMediaType;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\WitnessCheck;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSerializer;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\PartHeaders;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Presence;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\RedisDsn;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\RequestSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ResponseSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\SchemaShape;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\WireValue;
use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeRequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\OpenApiOperations;
use Rasuvaeff\PropertyTesting\OpenApi\OperationCoverage;
use Rasuvaeff\PropertyTesting\OpenApi\OperationProperty;
use Rasuvaeff\PropertyTesting\OpenApi\OperationPropertyFailed;
use Rasuvaeff\PropertyTesting\OpenApi\Psr15Transport;
use Rasuvaeff\PropertyTesting\OpenApi\RedactionPolicy;
use Rasuvaeff\PropertyTesting\OpenApi\RejectionPolicy;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\RequestReproducer;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\SchemaArbitraryCompiler;
use Rasuvaeff\PropertyTesting\OpenApi\SecurityRequirement;
use Rasuvaeff\PropertyTesting\OpenApi\SecuritySelector;
use Rasuvaeff\PropertyTesting\OpenApi\SuiteConfigurationError;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(SchemaArbitraryCompiler::class)]
#[Covers(AnyValue::class)]
#[Covers(UndeclaredMediaType::class)]
#[Covers(CaseMaps::class)]
#[Covers(CompositionArbitraries::class)]
#[Covers(ContainerArbitraries::class)]
#[Covers(Definitions::class)]
#[Covers(ScalarArbitraries::class)]
#[Covers(SchemaFacts::class)]
#[Covers(UnsupportedGeneration::class)]
#[Covers(BodyTargets::class)]
#[Covers(CallableTransport::class)]
#[Covers(CaseShape::class)]
#[Covers(CheckFailed::class)]
#[Covers(ConstructibleCategories::class)]
#[Covers(ContractSuite::class)]
#[Covers(CorpusFromEnv::class)]
#[Covers(CoverageIncomplete::class)]
#[Covers(CoverageReport::class)]
#[Covers(Credentials::class)]
#[Covers(CredentialsUnavailable::class)]
#[Covers(DirectionalSchemas::class)]
#[Covers(DocumentExamples::class)]
#[Covers(FormatRefusal::class)]
#[Covers(InvalidCase::class)]
#[Covers(JsonBodyEncoder::class)]
#[Covers(JsonBodyWitness::class)]
#[Covers(LazyPhpRedisCorpusClient::class)]
#[Covers(MediaType::class)]
#[Covers(MultipartParser::class)]
#[Covers(NegativeRequestCaseArbitrary::class)]
#[Covers(NegativeResponseCaseArbitrary::class)]
#[Covers(OpenApiOperations::class)]
#[Covers(OperationCoverage::class)]
#[Covers(OperationProperty::class)]
#[Covers(OperationPropertyFailed::class)]
#[Covers(ParameterSchemas::class)]
#[Covers(ParameterSerializer::class)]
#[Covers(ParameterTargets::class)]
#[Covers(PatternWitness::class)]
#[Covers(Psr15Transport::class)]
#[Covers(RedactionPolicy::class)]
#[Covers(RedisDsn::class)]
#[Covers(RejectionPolicy::class)]
#[Covers(RequestCaseArbitrary::class)]
#[Covers(FormBodies::class)]
#[Covers(MultipartBodies::class)]
#[Covers(PartHeaders::class)]
#[Covers(Presence::class)]
#[Covers(RequestMaterializer::class)]
#[Covers(MultipartWriter::class)]
#[Covers(RequestReproducer::class)]
#[Covers(RequestSchemas::class)]
#[Covers(ResponseCaseArbitrary::class)]
#[Covers(ResponseMaterializer::class)]
#[Covers(ResponseSchemas::class)]
#[Covers(ResponseTargets::class)]
#[Covers(SchemaProbe::class)]
#[Covers(SchemaShape::class)]
#[Covers(SecurityRequirement::class)]
#[Covers(SecuritySelector::class)]
#[Covers(SuiteConfigurationError::class)]
#[Covers(Unproducible::class)]
#[Covers(WireValue::class)]
#[Covers(WitnessCheck::class)]
final class SchemaArbitraryCompilerTest
{
    public function generatesBoundedObjectsDeterministically(): void
    {
        $schema = [
            'type' => 'object',
            'required' => ['id', 'name'],
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 2, 'maximum' => 9],
                'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 8],
                'tags' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 3, 'items' => ['type' => 'string', 'maxLength' => 4]],
            ],
        ];
        $compiler = new SchemaArbitraryCompiler();

        $first = Gen::sample($compiler->compile($schema), count: 10, seed: 17);
        $second = Gen::sample($compiler->compile($schema), count: 10, seed: 17);

        Assert::same($first, $second);
        foreach ($first as $value) {
            Assert::true(is_array($value));
            Assert::true(is_int($value['id']) && $value['id'] >= 2 && $value['id'] <= 9);
            Assert::true(is_string($value['name']) && mb_strlen($value['name']) >= 1 && mb_strlen($value['name']) <= 8);
            if (array_key_exists('tags', $value)) {
                Assert::true(is_array($value['tags']) && count($value['tags']) >= 1 && count($value['tags']) <= 3);
            }
        }
    }

    public function preservesConstAndEnumValues(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        Assert::same(Gen::sample($compiler->compile(['const' => 'fixed']), count: 3, seed: 3), ['fixed', 'fixed', 'fixed']);
        foreach (Gen::sample($compiler->compile(['enum' => ['small', 'large']]), count: 10, seed: 3) as $value) {
            Assert::true(in_array($value, ['small', 'large'], strict: true));
        }
    }

    public function generatesBothConditionalBranches(): void
    {
        $schema = [
            'type' => 'object',
            'properties' => [
                'kind' => ['type' => 'string'],
                'sound' => ['type' => 'string'],
            ],
            'if' => [
                'required' => ['kind'],
                'properties' => ['kind' => ['const' => 'cat']],
            ],
            'then' => ['required' => ['sound'], 'properties' => ['sound' => ['const' => 'meow']]],
            'else' => ['required' => ['sound'], 'properties' => ['sound' => ['const' => 'bark']]],
        ];
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 100, seed: 37);
        $cats = 0;
        $dogs = 0;
        foreach ($values as $value) {
            Assert::true(is_array($value));
            Assert::true(array_key_exists('sound', $value));
            if (($value['kind'] ?? null) === 'cat') {
                ++$cats;
                Assert::same($value['sound'], 'meow');
            } else {
                ++$dogs;
                Assert::same($value['sound'], 'bark');
            }
        }
        Assert::true($cats > 0);
        Assert::true($dogs > 0);
    }

    public function supportsBooleanConditionalSchemas(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        $alwaysThen = Gen::sample($compiler->compile([
            'type' => 'string',
            'if' => true,
            'then' => ['const' => 'yes'],
            'else' => ['const' => 'no'],
        ]), count: 10, seed: 2);
        Assert::same($alwaysThen, array_fill(0, 10, 'yes'));

        $alwaysElse = Gen::sample($compiler->compile([
            'type' => 'string',
            'if' => false,
            'then' => ['const' => 'yes'],
            'else' => ['const' => 'no'],
        ]), count: 10, seed: 2);
        Assert::same($alwaysElse, array_fill(0, 10, 'no'));
    }

    public function supportsOnlyOneConditionalBranchAndNestedConditions(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $thenOnly = Gen::sample($compiler->compile([
            'type' => 'object',
            'properties' => ['kind' => ['type' => 'string'], 'value' => ['type' => 'integer']],
            'if' => ['properties' => ['kind' => ['const' => 'yes']]],
            'then' => ['required' => ['value'], 'properties' => ['value' => ['const' => 1]]],
        ]), count: 60, seed: 23);
        foreach ($thenOnly as $value) {
            Assert::true(is_array($value));
            if (($value['kind'] ?? null) === 'yes') {
                Assert::same($value['value'] ?? null, 1);
            }
        }

        $nestedSchema = [
            'type' => 'object',
            'properties' => ['kind' => ['type' => 'string'], 'mode' => ['type' => 'string'], 'value' => ['type' => 'string']],
            'if' => ['properties' => ['kind' => ['const' => 'outer']]],
            'then' => [
                'if' => ['required' => ['mode'], 'properties' => ['mode' => ['const' => 'inner']]],
                'then' => ['properties' => ['value' => ['const' => 'nested']]],
                'else' => ['properties' => ['value' => ['const' => 'outer']]],
            ],
        ];
        $nested = Gen::sample($compiler->compile($nestedSchema), count: 60, seed: 29);
        $check = new SchemaCheck();
        foreach ($nested as $value) {
            Assert::true(is_array($value));
            Assert::true($check->accepts((object) $value, $nestedSchema, SchemaDialect::OpenApi31));
        }
    }

    public function rejectsAnUnsatisfiableConditional(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile([
            'type' => 'string',
            'if' => true,
            'then' => false,
            'else' => false,
        ]);
    }

    public function conditionalValuesAgreeWithSchemaCheck(): void
    {
        $schema = [
            'type' => 'object',
            'required' => ['kind'],
            'properties' => [
                'kind' => ['type' => 'string'],
                'value' => ['type' => 'integer'],
            ],
            'if' => ['properties' => ['kind' => ['const' => 'yes']]],
            'then' => ['required' => ['value'], 'properties' => ['value' => ['const' => 1]]],
            'else' => ['required' => ['value'], 'properties' => ['value' => ['const' => 2]]],
        ];
        $check = new SchemaCheck();
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 100, seed: 31) as $value) {
            Assert::true(is_array($value));
            $wire = (object) $value;
            Assert::true($check->accepts($wire, $schema, SchemaDialect::OpenApi31));
        }
    }

    public function compilesAnEmptySchemaToJsonCompatibleValues(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([]), count: 40, seed: 13);

        foreach ($values as $value) {
            Assert::true($value === null || is_bool($value) || is_int($value) || is_string($value));
        }
        Assert::true(count(array_unique(array_map(get_debug_type(...), $values))) >= 2);
    }

    public function keepsNullOnlySchemasNull(): void
    {
        Assert::same(Gen::sample((new SchemaArbitraryCompiler())->compile(['type' => 'null']), count: 5, seed: 17), [null, null, null, null, null]);
    }

    public function infersArrayAndObjectFromStructuralKeywords(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        foreach (Gen::sample($compiler->compile(['items' => ['type' => 'integer', 'const' => 3]]), count: 5, seed: 19) as $value) {
            Assert::true(is_array($value) && array_is_list($value));
            foreach ($value as $item) {
                Assert::same($item, 3);
            }
        }
        foreach (Gen::sample($compiler->compile(['properties' => ['id' => ['type' => 'integer', 'const' => 3]], 'required' => ['id']]), count: 5, seed: 23) as $value) {
            Assert::true(is_array($value) && !array_is_list($value));
            Assert::same($value['id'], 3);
        }
    }

    public function supportsNullableFormatsAndMultiples(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        $nullable = Gen::sample($compiler->compile(['type' => ['string', 'null'], 'minLength' => 2]), count: 30, seed: 11);
        Assert::true(in_array(null, $nullable, strict: true));
        foreach ($nullable as $value) {
            Assert::true($value === null || (is_string($value) && strlen($value) >= 2));
        }

        foreach (Gen::sample($compiler->compile(['type' => 'integer', 'minimum' => -20, 'maximum' => 20, 'multipleOf' => 4]), count: 20, seed: 7) as $value) {
            Assert::true(is_int($value) && $value % 4 === 0);
        }
        foreach (Gen::sample($compiler->compile(['type' => 'string', 'format' => 'uuid']), count: 5, seed: 3) as $value) {
            Assert::true(is_string($value) && preg_match('/^[0-9a-f-]{36}$/', $value) === 1);
        }
        // A const (like an enum without null) keeps null unselectable: the
        // validator rejects a bare null even under `nullable: true`.
        foreach (Gen::sample($compiler->compile(['type' => 'string', 'nullable' => true, 'const' => 'value']), count: 10, seed: 73) as $value) {
            Assert::same($value, 'value');
        }
    }

    /**
     * allOf is an intersection, so `nullable` cannot be merged by last write:
     * null is admissible only where every branch admits it. Merging it as an
     * ordinary key made a single nullable branch nullify the whole schema, and
     * the generated null was then rejected by the contract.
     */
    public function allOfAdmitsNullOnlyWhenEveryBranchDoes(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        $mixed = Gen::sample($compiler->compile(['allOf' => [
            ['type' => 'string', 'nullable' => true],
            ['type' => 'string', 'minLength' => 3],
        ]]), count: 40, seed: 5);
        Assert::false(in_array(null, $mixed, strict: true));
        foreach ($mixed as $value) {
            Assert::true(is_string($value) && strlen($value) >= 3);
        }

        $all = Gen::sample($compiler->compile(['allOf' => [
            ['type' => 'string', 'nullable' => true],
            ['type' => 'string', 'nullable' => true, 'minLength' => 3],
        ]]), count: 40, seed: 5);
        Assert::true(in_array(null, $all, strict: true));

        // The same rule inside a property merged across branches.
        $property = Gen::sample($compiler->compile(['allOf' => [
            ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['type' => 'string', 'nullable' => true]]],
            ['type' => 'object', 'properties' => ['a' => ['type' => 'string', 'minLength' => 1]]],
        ]]), count: 40, seed: 5);
        foreach ($property as $value) {
            Assert::true(is_array($value) && is_string($value['a'] ?? null));
        }
    }

    public function honorsPatternAndLengthBounds(): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'string',
            'pattern' => '^x+$',
            'minLength' => 2,
            'maxLength' => 4,
        ]), count: 20, seed: 61) as $value) {
            Assert::true(is_string($value) && preg_match('/^x+$/', $value) === 1);
            Assert::true(mb_strlen($value) >= 2 && mb_strlen($value) <= 4);
        }
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'string',
            'pattern' => '^xx$',
            'minLength' => 2,
            'maxLength' => 2,
        ]), count: 5, seed: 79) as $value) {
            Assert::same($value, 'xx');
        }
    }

    public function generatesSupportedDateFormats(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        foreach (['date', 'date-time'] as $format) {
            foreach (Gen::sample($compiler->compile(['type' => 'string', 'format' => $format]), count: 5, seed: 67) as $value) {
                Assert::true(is_string($value));
                Assert::true($format === 'date'
                    ? preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
                    : preg_match('/^\d{4}-\d{2}-\d{2}T/', $value) === 1);
            }
        }
    }

    #[DataProvider('stringFormatCases')]
    public function generatesEverySupportedStringFormat(string $format, string $pattern): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile(['type' => 'string', 'format' => $format]), count: 10, seed: 97) as $value) {
            Assert::true(is_string($value) && preg_match($pattern, $value) === 1);
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function stringFormatCases(): iterable
    {
        yield 'email' => ['email', '/^[^@]+@[^@]+\\.[^@]+$/'];
        yield 'ipv4' => ['ipv4', '/^(?:\\d{1,3}\\.){3}\\d{1,3}$/'];
        yield 'uri' => ['uri', '/^[a-z]+:\\/\\//'];
        yield 'uri-reference' => ['uri-reference', '/^.+$/'];
        yield 'url' => ['url', '/^[a-z]+:\\/\\//'];
    }

    public function honorsExclusiveNumberBoundaries(): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'number',
            'minimum' => 1.0,
            'maximum' => 2.0,
            'exclusiveMinimum' => true,
            'exclusiveMaximum' => true,
        ]), count: 20, seed: 101) as $value) {
            Assert::true(is_float($value) && $value > 1.0 && $value < 2.0);
        }
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'number',
            'minimum' => 1.0,
            'maximum' => 1.2,
            'exclusiveMinimum' => true,
        ]), count: 20, seed: 109) as $value) {
            Assert::true(is_float($value) && $value > 1.0 && $value <= 1.2);
        }
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'number',
            'minimum' => 1.0,
            'maximum' => 1.2,
            'exclusiveMaximum' => true,
        ]), count: 20, seed: 113) as $value) {
            Assert::true(is_float($value) && $value >= 1.0 && $value < 1.2);
        }
    }

    public function honorsNumberBoundsAndMultiples(): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'number',
            'minimum' => -4.0,
            'maximum' => 4.0,
            'multipleOf' => 2,
        ]), count: 20, seed: 71) as $value) {
            Assert::true(is_float($value) && $value >= -4.0 && $value <= 4.0);
            Assert::same(fmod($value, 2.0), 0.0);
        }
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'number',
            'minimum' => -4.0,
            'maximum' => 4.0,
            'multipleOf' => 2.5,
        ]), count: 50, seed: 107);
        foreach ($values as $value) {
            Assert::true(in_array($value, [-2.5, 0.0, 2.5], strict: true));
        }
    }

    /**
     * `3 * 0.1` is `0.30000000000000004`. Our oracle tolerates it; a server
     * checking `fmod` without a tolerance rejects it, and the failure lands on
     * the user's API rather than on the generator.
     */
    public function aDecimalMultipleDoesNotAccumulateFloatError(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'number',
            'minimum' => 0.0,
            'maximum' => 1.0,
            'multipleOf' => 0.1,
        ]), count: 60, seed: 13);

        // No double is an exact multiple of 0.1, so `fmod` proves nothing here;
        // what a server sees is the JSON text, and `0.30000000000000004` is a
        // different number from `0.3` to a strict reader of it.
        foreach ($values as $value) {
            Assert::true(is_float($value));
            Assert::same(json_encode($value), json_encode(round($value, 1)));
            Assert::true(strlen(explode('.', json_encode($value) . '.')[1]) <= 1);
        }
        Assert::true(in_array(0.3, $values, strict: true));
    }

    /**
     * A window the pattern cannot reach is refused where both constraints are
     * still visible, not as a `GenerationExhausted` mid-run — which this
     * package's own rules call a defect.
     */
    public function aPatternThatCannotSatisfyItsLengthWindowFailsClosed(): void
    {
        try {
            (new SchemaArbitraryCompiler())->compile([
                'type' => 'string',
                'pattern' => '^[a-z]{8}$',
                'minLength' => 2,
                'maxLength' => 4,
            ]);
            Assert::true(actual: false, message: 'Expected an unsatisfiable window');
        } catch (UnsupportedGeneration $exception) {
            Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation: pattern cannot satisfy the length window [2, 4]');
        }
    }

    public function aPatternInsideItsLengthWindowStillCompiles(): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'string',
            'pattern' => '^[a-z]{3}$',
            'minLength' => 2,
            'maxLength' => 4,
        ]), count: 10, seed: 17) as $value) {
            Assert::true(is_string($value) && preg_match('/^[a-z]{3}\z/', $value) === 1);
        }
    }

    /**
     * The rounding follows the multiple's own precision, so an integer multiple
     * keeps none and a three-decimal one keeps three.
     */
    #[DataProvider('multiplePrecisionProvider')]
    public function roundsAProductToThePrecisionOfItsMultiple(int|float $multiple, int $decimals): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'number',
            'minimum' => 0.0,
            'maximum' => 10.0,
            'multipleOf' => $multiple,
        ]), count: 40, seed: 23);

        foreach ($values as $value) {
            Assert::true(is_float($value));
            Assert::same(json_encode($value), json_encode(round($value, $decimals)));
        }
    }

    /** @return iterable<string, array{int|float, int}> */
    public static function multiplePrecisionProvider(): iterable
    {
        yield 'integer multiple' => [2, 0];
        yield 'one decimal' => [0.1, 1];
        yield 'two decimals' => [0.25, 2];
        yield 'a multiple whose quotient lands just above an integer' => [0.7, 1];
        yield 'three decimals' => [0.125, 3];
    }

    /**
     * The window is checked at both ends, and a pattern whose in-window strings
     * are a minority of its draws still compiles — the probe budget is what
     * makes that reliable.
     */
    #[DataProvider('patternWindowProvider')]
    public function acceptsAPatternThatOnlySometimesFitsItsWindow(int $min, int $max, int $length): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'string',
            'pattern' => '^[a-z]{1,10}$',
            'minLength' => $min,
            'maxLength' => $max,
        ]), count: 10, seed: 29) as $value) {
            Assert::true(is_string($value) && mb_strlen($value) >= $min && mb_strlen($value) <= $max);
        }
        Assert::true($length >= $min && $length <= $max);
    }

    /** @return iterable<string, array{int, int, int}> */
    public static function patternWindowProvider(): iterable
    {
        yield 'only the long end fits' => [9, 10, 9];
        yield 'only the short end fits' => [1, 2, 1];
    }

    public function honorsNonAlignedIntegerMultipleBounds(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'integer',
            'minimum' => -5,
            'maximum' => 5,
            'multipleOf' => 4,
        ]), count: 100, seed: 89);

        Assert::true(in_array(-4, $values, strict: true));
        Assert::true(in_array(0, $values, strict: true));
        Assert::true(in_array(4, $values, strict: true));
        foreach ($values as $value) {
            Assert::true(is_int($value) && $value >= -5 && $value <= 5 && $value % 4 === 0);
        }
    }

    #[DataProvider('invalidMultipleCases')]
    public function rejectsInvalidMultipleOf(array $schema): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile($schema);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidMultipleCases(): iterable
    {
        yield 'integer zero' => [['type' => 'integer', 'multipleOf' => 0]];
        yield 'integer float' => [['type' => 'integer', 'multipleOf' => 2.5]];
        yield 'number zero' => [['type' => 'number', 'multipleOf' => 0]];
        yield 'number negative' => [['type' => 'number', 'multipleOf' => -1]];
        yield 'number infinite' => [['type' => 'number', 'multipleOf' => INF]];
        yield 'number string' => [['type' => 'number', 'multipleOf' => '2']];
    }

    public function optionalObjectPropertiesAreGeneratedAsBranches(): void
    {
        $arbitrary = (new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'required' => ['id'],
            'properties' => [
                'id' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
                'label' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4],
            ],
        ]);
        $values = Gen::sample($arbitrary, count: 40, seed: 5);
        Assert::true(count(array_filter($values, static fn(mixed $value): bool => is_array($value) && array_key_exists('label', $value))) > 0);
        Assert::true(count(array_filter($values, static fn(mixed $value): bool => is_array($value) && !array_key_exists('label', $value))) > 0);
        foreach ($values as $value) {
            Assert::true(is_array($value) && array_key_exists('id', $value));
        }
    }

    public function rejectsUnsupportedPatternSyntax(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile(['type' => 'string', 'pattern' => '(?=x)']);
    }

    public function generatesPatternPropertiesAndConstrainedPropertyNames(): void
    {
        $schema = [
            'type' => 'object',
            'minProperties' => 2,
            'maxProperties' => 3,
            'properties' => ['x-id' => ['type' => 'integer']],
            'patternProperties' => [
                '^x-' => ['type' => 'integer', 'minimum' => 1],
                '^x-.*$' => ['maximum' => 5],
            ],
            'propertyNames' => ['pattern' => '^x-'],
            'additionalProperties' => false,
        ];
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 80, seed: 817);
        foreach ($values as $value) {
            Assert::true(is_array($value) && count($value) >= 2 && count($value) <= 3);
            foreach ($value as $name => $member) {
                Assert::true(is_string($name) && preg_match('/^x-/', $name) === 1);
                if (str_starts_with($name, 'x-')) {
                    Assert::true(is_int($member) && $member >= 1 && $member <= 5);
                }
            }
        }
    }

    public function rejectsAssertedFormatsWithoutAGenerator(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile(['type' => 'string', 'format' => 'iri']);
    }

    #[DataProvider('unsupportedKeywordCases')]
    public function rejectsUnsupportedAssertionKeywords(string $keyword): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile([$keyword => []]);
    }

    /** @return iterable<string, array{string}> */
    public static function unsupportedKeywordCases(): iterable
    {
        foreach (['allOf', 'anyOf', 'oneOf'] as $keyword) {
            yield $keyword => [$keyword];
        }
    }

    public function generatesTupleAndContainsArrays(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $tuple = Gen::sample($compiler->compile([
            'type' => 'array',
            'prefixItems' => [['const' => 'v1'], ['type' => 'integer', 'minimum' => 1, 'maximum' => 1]],
            'items' => false,
            'minItems' => 2,
            'maxItems' => 2,
        ]), count: 20, seed: 19);
        foreach ($tuple as $value) {
            Assert::same($value, ['v1', 1]);
        }
        $contains = $compiler->compile([
            'type' => 'array',
            'items' => ['type' => 'integer'],
            'contains' => ['type' => 'integer', 'minimum' => 5],
            'minContains' => 2,
            'maxContains' => 2,
            'minItems' => 2,
            'maxItems' => 2,
        ]);
        foreach (Gen::sample($contains, count: 20, seed: 23) as $value) {
            Assert::true(is_array($value) && count($value) === 2);
            Assert::true($value[0] >= 5 && $value[1] >= 5);
        }

        $openTuple = Gen::sample($compiler->compile([
            'type' => 'array',
            'prefixItems' => [['const' => 'head']],
            'items' => false,
            'minItems' => 0,
            'maxItems' => 1,
        ]), count: 20, seed: 31);
        Assert::true(in_array([], $openTuple, strict: true));
        Assert::true(in_array(['head'], $openTuple, strict: true));

        Expect::exception(UnsupportedGeneration::class);
        $compiler->compile([
            'type' => 'array',
            'prefixItems' => [['type' => 'string']],
            'contains' => ['type' => 'string'],
        ]);
    }

    public function rejectsImpossibleExtendedArraysAndInvalidShapes(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        foreach ([
            ['type' => 'array', 'prefixItems' => 'invalid'],
            ['type' => 'array', 'prefixItems' => [['type' => 'string']], 'items' => false, 'minItems' => 2, 'maxItems' => 2],
            ['type' => 'array', 'contains' => false, 'minContains' => 1],
            ['type' => 'array', 'contains' => ['type' => 'integer'], 'items' => false, 'minItems' => 1],
            ['type' => 'array', 'unevaluatedItems' => false, 'minItems' => 1],
            ['type' => 'array', 'prefixItems' => [['type' => 'string']], 'uniqueItems' => true],
        ] as $schema) {
            try {
                $compiler->compile($schema);
                Assert::true(actual: false);
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }
    }

    public function generatesDependentAndUnevaluatedObjects(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $schema = [
            'type' => 'object',
            'properties' => [
                'card' => ['const' => 'x'],
                'address' => ['type' => 'string'],
            ],
            'dependentRequired' => ['card' => ['address']],
            'unevaluatedProperties' => false,
        ];
        foreach (Gen::sample($compiler->compile($schema), count: 20, seed: 29) as $value) {
            Assert::true(is_array($value));
            if (array_key_exists('card', $value)) {
                Assert::true(array_key_exists('address', $value));
            }
            Assert::true(array_diff(array_keys($value), ['card', 'address']) === []);
        }

        // An object-typed `unevaluatedProperties` is what an undeclared member
        // is declared by, exactly as `additionalProperties` would be — and it
        // is the `additionalProperties` key that wins when both are present.
        $unevaluated = [
            'type' => 'object',
            'properties' => ['card' => ['const' => 'x']],
            'unevaluatedProperties' => ['type' => 'integer'],
        ];
        foreach (Gen::sample($compiler->compile($unevaluated), count: 40, seed: 31) as $value) {
            Assert::true(is_array($value));
            foreach ($value as $name => $member) {
                if ($name !== 'card') {
                    Assert::true(is_int($member));
                }
            }
        }
        $declared = $unevaluated;
        $declared['additionalProperties'] = ['type' => 'boolean'];
        foreach (Gen::sample($compiler->compile($declared), count: 40, seed: 37) as $value) {
            Assert::true(is_array($value));
            foreach ($value as $name => $member) {
                if ($name !== 'card') {
                    Assert::true(is_bool($member));
                }
            }
        }

        $dependent = [
            'type' => 'object',
            'properties' => [
                'kind' => ['type' => 'string'],
                'detail' => ['const' => 'required'],
            ],
            'dependentSchemas' => [
                'kind' => ['required' => ['detail']],
            ],
            'additionalProperties' => false,
        ];
        foreach (Gen::sample($compiler->compile($dependent), count: 100, seed: 41) as $value) {
            Assert::true(is_array($value));
            if (array_key_exists('kind', $value)) {
                Assert::same($value['detail'], 'required');
            }
        }

        foreach ([
            ['type' => 'object', 'dependentRequired' => ['missing' => []]],
            ['type' => 'object', 'dependentRequired' => ['x' => 'invalid']],
            ['type' => 'object', 'dependentSchemas' => ['x' => ['items' => []]]],
            ['type' => 'object', 'dependentRequired' => array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i'], [])],
        ] as $invalid) {
            try {
                $compiler->compile($invalid);
                Assert::true(actual: false);
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }
    }

    public function rejectsMalformedSchemaCombinatorsAndObjects(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        foreach ([
            ['type' => ['string', 42]],
            ['enum' => 'invalid'],
            ['properties' => 'invalid'],
            ['required' => 'invalid'],
            ['type' => 'array', 'items' => ['x']],
        ] as $schema) {
            try {
                $compiler->compile($schema);
                Assert::true(actual: false);
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }
    }

    public function honorsObjectCardinalityAndAdditionalPropertyPolicy(): void
    {
        $schema = [
            'type' => 'object',
            'minProperties' => 2,
            'maxProperties' => 3,
            'additionalProperties' => false,
            'properties' => [
                'id' => ['type' => 'integer'],
                'label' => ['type' => 'string'],
                'active' => ['type' => 'boolean'],
            ],
        ];
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 20, seed: 13) as $value) {
            Assert::true(is_array($value));
            Assert::true(count($value) >= 2 && count($value) <= 3);
            Assert::true(array_diff(array_keys($value), ['id', 'label', 'active']) === []);
        }
    }

    /**
     * The cardinality is met by construction: with three optionals under
     * `minProperties: 2, maxProperties: 2` every draw has exactly two, not
     * a filtered fraction of the draws (#123).
     */
    public function meetsObjectCardinalityByConstruction(): void
    {
        $arbitrary = (new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'minProperties' => 2,
            'maxProperties' => 2,
            'additionalProperties' => false,
            'properties' => ['a' => ['const' => 1], 'b' => ['const' => 2], 'c' => ['const' => 3]],
        ]);

        $seen = [];
        foreach (Gen::sample($arbitrary, count: 80, seed: 31) as $value) {
            Assert::true(is_array($value) && count($value) === 2);
            $names = array_keys($value);
            sort($names);
            $seen[implode('', $names)] = true;
        }
        ksort($seen);
        Assert::same(array_keys($seen), ['ab', 'ac', 'bc']);

        $floor = (new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'minProperties' => 3,
            'additionalProperties' => false,
            'properties' => ['a' => ['const' => 1], 'b' => ['const' => 2], 'c' => ['const' => 3]],
        ]);
        foreach (Gen::sample($floor, count: 20, seed: 37) as $value) {
            Assert::true(is_array($value));
            ksort($value);
            Assert::same($value, ['a' => 1, 'b' => 2, 'c' => 3]);
        }
    }

    /**
     * A bounded integer item domain is finite: `uniqueItems` with a
     * `minItems` it cannot fill fails closed at compile time, and exclusive
     * bounds shrink the domain by one each (#123).
     */
    #[DataProvider('integerDomainProvider')]
    public function boundsTheUniqueItemsDomainOfABoundedInteger(array $items, int $minItems, bool $accepted): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $schema = ['type' => 'array', 'uniqueItems' => true, 'minItems' => $minItems, 'maxItems' => 4, 'items' => $items];

        if (!$accepted) {
            Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation: uniqueItems cannot fill minItems from the finite item domain');
            $compiler->compile($schema);

            return;
        }
        foreach (Gen::sample($compiler->compile($schema), count: 10, seed: 41) as $value) {
            Assert::true(is_array($value) && count($value) >= $minItems && count(array_unique($value)) === count($value));
        }
    }

    public static function integerDomainProvider(): iterable
    {
        yield 'two values, two items' => [['type' => 'integer', 'minimum' => 0, 'maximum' => 1], 2, true];
        yield 'two values, three items' => [['type' => 'integer', 'minimum' => 0, 'maximum' => 1], 3, false];
        yield 'exclusive maximum leaves two of three' => [['type' => 'integer', 'minimum' => 0, 'maximum' => 2, 'exclusiveMaximum' => true], 3, false];
        yield 'exclusive minimum leaves two of three' => [['type' => 'integer', 'minimum' => 0, 'maximum' => 2, 'exclusiveMinimum' => true], 3, false];
        yield 'both exclusive leave one of three' => [['type' => 'integer', 'minimum' => 0, 'maximum' => 2, 'exclusiveMinimum' => true, 'exclusiveMaximum' => true], 2, false];
        yield 'both exclusive leave one, one item' => [['type' => 'integer', 'minimum' => 0, 'maximum' => 2, 'exclusiveMinimum' => true, 'exclusiveMaximum' => true], 1, true];
        yield 'an unbounded integer is not finite' => [['type' => 'integer', 'minimum' => 0], 4, true];
        yield 'a bounded number is not finite' => [['type' => 'number', 'minimum' => 0, 'maximum' => 1], 4, true];
        yield 'a domain away from zero is its own size' => [['type' => 'integer', 'minimum' => 5, 'maximum' => 6], 3, false];
    }

    /**
     * `oneOf` over one `integer` and one `number` branch keeps a value only
     * when exactly one branch admits it; every other overlap, and a number
     * branch this cannot read, is refused (#121).
     */
    #[DataProvider('numericOneOfProvider')]
    public function keepsAnIntegerAndANumberOneOfBranchApart(array $branches, ?string $refusal, ?\Closure $holds, array $kinds = []): void
    {
        $compiler = new SchemaArbitraryCompiler();

        if ($refusal !== null) {
            Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation: ' . $refusal);
            $compiler->compile(['oneOf' => $branches]);

            return;
        }
        $seen = [];
        foreach (Gen::sample($compiler->compile(['oneOf' => $branches]), count: 120, seed: 43) as $value) {
            Assert::true($holds instanceof \Closure && $holds($value), json_encode($value, JSON_THROW_ON_ERROR));
            $seen[get_debug_type($value)] = true;
        }
        ksort($seen);
        Assert::same(array_keys($seen), $kinds);
    }

    public static function numericOneOfProvider(): iterable
    {
        yield 'the number branch excludes the negative integers by its minimum' => [
            [['type' => 'integer', 'minimum' => -3, 'maximum' => 3], ['type' => 'number', 'minimum' => 0, 'maximum' => 3]],
            null,
            static fn(mixed $v): bool => is_float($v) ? floor($v) !== $v && $v >= 0 : (is_int($v) && $v < 0),
            ['float', 'int'],
        ];
        yield 'an exclusive minimum keeps the boundary integer for the integer branch' => [
            [['type' => 'integer', 'minimum' => 0, 'maximum' => 0], ['type' => 'number', 'minimum' => 0, 'maximum' => 3, 'exclusiveMinimum' => true]],
            null,
            static fn(mixed $v): bool => is_float($v) ? floor($v) !== $v : $v === 0,
            ['float', 'int'],
        ];
        yield 'an exclusive maximum keeps the boundary integer for the integer branch' => [
            [['type' => 'integer', 'minimum' => 3, 'maximum' => 3], ['type' => 'number', 'minimum' => 0, 'maximum' => 3, 'exclusiveMaximum' => true]],
            null,
            static fn(mixed $v): bool => is_float($v) ? floor($v) !== $v : $v === 3,
            ['float', 'int'],
        ];
        yield 'a half-step multipleOf on the number branch admits every integer' => [
            [['type' => 'integer', 'minimum' => 0, 'maximum' => 3], ['type' => 'number', 'minimum' => 0, 'maximum' => 3.5, 'multipleOf' => 0.5]],
            null,
            static fn(mixed $v): bool => is_float($v) && floor($v) !== $v,
            ['float'],
        ];
        yield 'a decimal multipleOf on the number branch frees the integers it skips' => [
            [['type' => 'integer', 'minimum' => 0, 'maximum' => 3], ['type' => 'number', 'minimum' => 0, 'maximum' => 3.5, 'multipleOf' => 0.7]],
            null,
            static fn(mixed $v): bool => is_float($v) ? floor($v) !== $v : in_array($v, [1, 2, 3], strict: true),
            ['float', 'int'],
        ];
        yield 'a whole multipleOf on the number branch leaves only the odd integers' => [
            [['type' => 'integer', 'minimum' => 1, 'maximum' => 3], ['type' => 'number', 'minimum' => 0, 'maximum' => 4, 'multipleOf' => 2]],
            null,
            static fn(mixed $v): bool => $v === 1 || $v === 3,
            ['int'],
        ];
        yield 'nothing left on either side is refused' => [
            [['type' => 'integer', 'minimum' => 2, 'maximum' => 2], ['type' => 'number', 'minimum' => 0, 'maximum' => 4, 'multipleOf' => 2]],
            'oneOf over integer and number admits no value exactly one branch accepts',
            null,
        ];
        yield 'a third, disjoint branch is kept wherever it is declared' => [
            [['type' => 'string', 'const' => 's'], ['type' => 'integer', 'minimum' => -3, 'maximum' => -1], ['type' => 'number', 'minimum' => 0, 'maximum' => 1]],
            null,
            static fn(mixed $v): bool => is_string($v) || (is_float($v) ? floor($v) !== $v : $v < 0),
            ['float', 'int', 'string'],
        ];
        yield 'two integer branches are not a pair' => [
            [['type' => 'integer', 'minimum' => 0, 'maximum' => 1], ['type' => 'integer', 'minimum' => 5, 'maximum' => 6], ['type' => 'number']],
            'oneOf branches must be provably disjoint',
            null,
        ];
        yield 'a type list is not a pair' => [
            [['type' => ['integer', 'string']], ['type' => 'number']],
            'oneOf branches must be provably disjoint',
            null,
        ];
        yield 'a number keyword this cannot read is refused' => [
            [['type' => 'integer'], ['type' => 'number', 'not' => ['const' => 2]]],
            'oneOf over integer and number cannot read number keyword "not" to keep the branches apart',
            null,
        ];
    }

    public function rejectsImpossibleObjectCardinality(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'minProperties' => 2,
            'additionalProperties' => false,
            'properties' => ['id' => ['type' => 'integer']],
        ]);
    }

    public function generatesSchemaConstrainedAdditionalProperties(): void
    {
        $arbitrary = (new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'minProperties' => 2,
            'maxProperties' => 2,
            'additionalProperties' => [
                'type' => 'integer',
                'minimum' => 7,
                'maximum' => 7,
            ],
            'properties' => [],
        ]);

        foreach (Gen::sample($arbitrary, count: 20, seed: 19) as $value) {
            Assert::true(is_array($value) && count($value) === 2);
            Assert::same(array_values($value), [7, 7]);
        }
    }

    public function rejectsInvalidAdditionalPropertiesShape(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'additionalProperties' => ['string'],
        ]);
    }

    public function acceptsAnEmptyAdditionalPropertiesSchema(): void
    {
        $arbitrary = (new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'minProperties' => 1,
            'maxProperties' => 1,
            'additionalProperties' => [],
            'properties' => [],
        ]);

        foreach (Gen::sample($arbitrary, count: 20, seed: 23) as $value) {
            Assert::true(is_array($value) && count($value) === 1);
            Assert::true(is_string(array_values($value)[0]) || is_int(array_values($value)[0])
                || is_bool(array_values($value)[0]) || array_values($value)[0] === null);
        }
    }

    public function treatsOmittedAdditionalPropertiesAsAllowed(): void
    {
        $arbitrary = (new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'minProperties' => 1,
            'maxProperties' => 1,
            'properties' => [],
        ]);

        foreach (Gen::sample($arbitrary, count: 10, seed: 29) as $value) {
            Assert::true(is_array($value) && count($value) === 1);
        }
    }

    public function acceptsTheNumericExclusiveBoundsOfOas31(): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile(['type' => 'number', 'exclusiveMinimum' => 0]), count: 50, seed: 3) as $value) {
            Assert::true(is_float($value) && $value > 0.0);
        }
    }

    public function rejectsRequiredPropertiesWithoutASchema(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile(['type' => 'object', 'required' => ['id'], 'properties' => []]);
    }

    #[DataProvider('invalidSchemaCases')]
    public function rejectsMalformedSchemaShapes(array $schema): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile($schema);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidSchemaCases(): iterable
    {
        yield 'invalid enum shape' => [['enum' => 'value']];
        yield 'empty enum' => [['enum' => []]];
        yield 'unknown type' => [['type' => 'binary']];
        yield 'invalid type union' => [['type' => ['string', 42]]];
        yield 'invalid integer minimum' => [['type' => 'integer', 'minimum' => '1']];
        yield 'invalid integer maximum' => [['type' => 'integer', 'maximum' => '10']];
        yield 'invalid number minimum' => [['type' => 'number', 'minimum' => '0']];
        yield 'invalid string min length' => [['type' => 'string', 'minLength' => -1]];
        yield 'invalid string max length' => [['type' => 'string', 'maxLength' => 1.5]];
        yield 'invalid array items' => [['type' => 'array', 'items' => ['string']]];
        yield 'invalid array min items' => [['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => -1]];
        yield 'invalid object properties' => [['type' => 'object', 'properties' => ['id']]];
        yield 'invalid object required' => [['type' => 'object', 'required' => ['id' => true], 'properties' => []]];
        yield 'invalid additional properties' => [['type' => 'object', 'additionalProperties' => ['string']]];
    }

    #[DataProvider('emptyExclusiveSchemas')]
    public function rejectsExclusiveBoundsWithNoValue(array $schema): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile($schema);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function emptyExclusiveSchemas(): iterable
    {
        yield 'integer exclusive minimum' => [['type' => 'integer', 'minimum' => 0, 'maximum' => 0, 'exclusiveMinimum' => true]];
        yield 'integer exclusive maximum' => [['type' => 'integer', 'minimum' => 0, 'maximum' => 0, 'exclusiveMaximum' => true]];
        yield 'number exclusive minimum' => [['type' => 'number', 'minimum' => 0, 'maximum' => 0, 'exclusiveMinimum' => true]];
        yield 'number exclusive maximum' => [['type' => 'number', 'minimum' => 0, 'maximum' => 0, 'exclusiveMaximum' => true]];
    }

    public function honorsExclusiveIntegerBoundaries(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'integer',
            'minimum' => 1,
            'maximum' => 3,
            'exclusiveMinimum' => true,
            'exclusiveMaximum' => true,
        ]), count: 10, seed: 47);

        foreach ($values as $value) {
            Assert::true(is_int($value) && $value === 2);
        }
    }

    public function honorsUniqueArrayItemsAndCardinality(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'array',
            'items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 4],
            'minItems' => 2,
            'maxItems' => 2,
            'uniqueItems' => true,
        ]), count: 20, seed: 53);

        foreach ($values as $value) {
            Assert::true(is_array($value) && count($value) === 2 && $value[0] !== $value[1]);
        }
    }

    public function enforcesObjectAdditionalPropertyFalseWhenShapeIsEmpty(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'additionalProperties' => false,
            'maxProperties' => 0,
        ]), count: 5, seed: 59);

        Assert::same($values, [[], [], [], [], []]);
    }

    public function preservesOptionalPropertiesWhenAdditionalPropertiesAreAllowed(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'maxProperties' => 3,
            'properties' => ['id' => ['type' => 'integer', 'const' => 1]],
        ]), count: 50, seed: 103);

        foreach ($values as $value) {
            Assert::true(is_array($value) && count($value) <= 3);
            foreach ($value as $key => $item) {
                Assert::true(is_string($key));
                if ($key === 'id') {
                    Assert::same($item, 1);
                }
            }
        }
    }

    #[DataProvider('malformedCombinatorCases')]
    public function rejectsMalformedCombinatorBranches(array $schema): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile($schema);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function malformedCombinatorCases(): iterable
    {
        yield 'anyOf scalar' => [['anyOf' => 'invalid']];
        yield 'anyOf empty' => [['anyOf' => []]];
        yield 'anyOf list branch' => [['anyOf' => [['type' => 'string'], ['string']]]];
        yield 'oneOf scalar' => [['oneOf' => 'invalid']];
        yield 'oneOf empty' => [['oneOf' => []]];
        yield 'oneOf list branch' => [['oneOf' => [['type' => 'string'], ['string']]]];
        yield 'allOf scalar' => [['allOf' => 'invalid']];
        yield 'allOf empty' => [['allOf' => []]];
        yield 'allOf list branch' => [['allOf' => [['type' => 'object'], ['object']]]];
        yield 'allOf conflicting type' => [['allOf' => [['type' => 'string'], ['type' => 'integer']]]];
        yield 'allOf invalid required' => [['allOf' => [['type' => 'object', 'required' => 'id']]]];
        yield 'allOf invalid property' => [['allOf' => [['type' => 'object', 'properties' => ['id' => ['string']]]]]];
        yield 'allOf conflicting constraint' => [['allOf' => [['type' => 'string', 'pattern' => '^a'], ['type' => 'string', 'pattern' => '^b']]]];
        yield 'allOf conflicting bound beside an exclusive one' => [['allOf' => [['type' => 'integer', 'minimum' => 1, 'exclusiveMinimum' => true], ['type' => 'integer', 'minimum' => 2]]]];
    }

    #[DataProvider('combinatorAnnotationCases')]
    public function permitsCombinatorAnnotations(array $schema): void
    {
        Assert::same(Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 1, seed: 83), ['value']);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function combinatorAnnotationCases(): iterable
    {
        foreach (['title', 'description', 'deprecated', 'examples', '$comment'] as $annotation) {
            yield $annotation => [[
                'anyOf' => [['const' => 'value']],
                $annotation => $annotation === 'deprecated' ? true : ($annotation === 'examples' ? ['value'] : 'note'),
            ]];
        }
    }

    public function compilesAnyOfBranches(): void
    {
        $arbitrary = (new SchemaArbitraryCompiler())->compile([
            'anyOf' => [
                ['type' => 'string', 'const' => 'ready'],
                ['type' => 'integer', 'minimum' => 3, 'maximum' => 3],
            ],
        ]);

        foreach (Gen::sample($arbitrary, count: 20, seed: 31) as $value) {
            Assert::true($value === 'ready' || $value === 3);
        }
    }

    public function compilesDisjointOneOfBranches(): void
    {
        $arbitrary = (new SchemaArbitraryCompiler())->compile([
            'oneOf' => [
                ['type' => 'string', 'minLength' => 1, 'maxLength' => 4],
                ['type' => 'integer', 'minimum' => 1, 'maximum' => 4],
            ],
        ]);

        foreach (Gen::sample($arbitrary, count: 20, seed: 37) as $value) {
            Assert::true((is_string($value) && $value !== '') || (is_int($value) && $value >= 1 && $value <= 4));
        }
    }

    public function rejectsOverlappingOneOfBranches(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile([
            'oneOf' => [
                ['type' => 'string'],
                ['type' => 'string', 'minLength' => 2],
            ],
        ]);
    }

    public function supportsNullAsASeparateOneOfBranch(): void
    {
        $arbitrary = (new SchemaArbitraryCompiler())->compile([
            'oneOf' => [
                ['type' => 'null'],
                ['type' => 'string', 'const' => 'value'],
            ],
        ]);

        foreach (Gen::sample($arbitrary, count: 20, seed: 43) as $value) {
            Assert::true($value === null || $value === 'value');
        }
    }

    public function rejectsCombinatorAssertionSiblings(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile([
            'anyOf' => [['type' => 'string']],
            'minLength' => 1,
        ]);
    }

    public function compilesNotConstWithoutGeneratingTheForbiddenValue(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'string',
            'minLength' => 1,
            'maxLength' => 4,
            'not' => ['const' => 'blocked'],
        ]), count: 30, seed: 127);

        foreach ($values as $value) {
            Assert::true(is_string($value) && $value !== 'blocked');
        }
        Assert::true(count(array_unique($values, SORT_STRING)) > 1);
    }

    public function compilesNotEnumAndNotType(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        foreach (Gen::sample($compiler->compile([
            'type' => 'integer',
            'minimum' => 0,
            'maximum' => 3,
            'not' => ['enum' => [1, 2]],
        ]), count: 20, seed: 131) as $value) {
            Assert::true(is_int($value) && !in_array($value, [1, 2], strict: true));
        }
        foreach (Gen::sample($compiler->compile(['not' => ['type' => 'string']]), count: 30, seed: 137) as $value) {
            Assert::true(!is_string($value));
        }
    }

    #[DataProvider('malformedNotSchemas')]
    public function rejectsUnsupportedNotSchemas(array $schema): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile($schema);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function malformedNotSchemas(): iterable
    {
        yield 'not scalar' => [['not' => 'invalid']];
        yield 'not empty' => [['not' => []]];
        yield 'not pattern' => [['not' => ['type' => 'string', 'pattern' => '^x$']]];
        yield 'not excludes const' => [['const' => 'x', 'not' => ['const' => 'x']]];
        yield 'not excludes enum' => [['enum' => ['x', 'y'], 'not' => ['enum' => ['x', 'y']]]];
    }

    public function reportsExactMessagesForUnsupportedSchemas(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        foreach ([
            [['type' => 'string', 'not' => []], 'not cannot combine const and enum'],
            [['type' => 'string', 'not' => ['x']], 'not must be a schema object'],
            [['$ref' => []], '$ref "array" is not a local reference into the schema\'s $defs'],
            [['$ref' => '#/components/schemas/Node'], '$ref "#/components/schemas/Node" is not a local reference into the schema\'s $defs'],
            [['$ref' => '#/$defs/Node'], '$ref "#/$defs/Node" names no $defs member'],
            [['$defs' => 'x', 'type' => 'string'], '$defs must be an object of schemas'],
            [['$defs' => ['Node' => 'x'], 'type' => 'string'], '$defs member "Node" must be a schema object'],
            [['type' => 'object', 'properties' => ['id']], 'object properties must be an object'],
            [['type' => ['string', 42]], 'a type, properties, or items declaration is required'],
            [['type' => 'string', 'format' => 42], 'format must be a string'],
            [['allOf' => [['type' => 'string'], ['type' => 'integer']]], 'allOf branches have conflicting types'],
            [['allOf' => [['type' => 'object', 'properties' => ['a' => ['x']]]]], 'allOf properties must contain schema objects'],
        ] as [$schema, $message]) {
            try {
                $compiler->compile($schema);
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration $exception) {
                Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation: ' . $message);
            }
        }
    }

    public function rejectsMalformedNotShapes(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        foreach ([
            ['type' => 'string', 'not' => ['enum' => 'x']],
            ['type' => 'string', 'not' => ['enum' => []]],
            ['type' => 'string', 'not' => ['type' => 42]],
            ['type' => 'string', 'not' => ['type' => 'weird']],
        ] as $schema) {
            try {
                $compiler->compile($schema);
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration) {
                Assert::true(actual: true);
            }
        }
    }

    public function keepsPartiallyExcludedEnums(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'enum' => ['x', 'y'],
            'not' => ['enum' => ['x']],
        ]), count: 20, seed: 41);

        Assert::same(array_values(array_unique($values)), ['y']);
    }

    public function excludesIntegersFromNotNumberPredicates(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'enum' => [1, 'a'],
            'not' => ['type' => 'number'],
        ]), count: 20, seed: 43);

        Assert::same(array_values(array_unique($values)), ['a']);
    }

    public function distinguishesValueTypesInNotPredicates(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        $floats = Gen::sample($compiler->compile(['enum' => [1.5, 'a'], 'not' => ['type' => 'boolean']]), count: 20, seed: 47);
        Assert::true(in_array(1.5, $floats, strict: true) && in_array('a', $floats, strict: true));

        $lists = Gen::sample($compiler->compile(['enum' => [[1]], 'not' => ['type' => 'object']]), count: 5, seed: 53);
        Assert::same($lists, [[1], [1], [1], [1], [1]]);

        $objects = Gen::sample($compiler->compile(['enum' => [['a' => 1]], 'not' => ['type' => 'array']]), count: 5, seed: 59);
        Assert::same($objects, [['a' => 1], ['a' => 1], ['a' => 1], ['a' => 1], ['a' => 1]]);
    }

    public function acceptsEnumsWithSparseKeys(): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile(['enum' => [3 => 'small', 7 => 'large']]), count: 10, seed: 61) as $value) {
            Assert::true(in_array($value, ['small', 'large'], strict: true));
        }
    }

    public function mergesAllOfBranchesWithoutLosingConstraints(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        foreach (Gen::sample($compiler->compile([
            'allOf' => [['type' => 'integer', 'minimum' => 5], ['maximum' => 6]],
        ]), count: 20, seed: 67) as $value) {
            Assert::true(is_int($value) && $value >= 5 && $value <= 6);
        }

        foreach (Gen::sample($compiler->compile([
            'allOf' => [['required' => ['a'], 'minProperties' => 2, 'type' => 'object', 'properties' => ['a' => ['type' => 'integer']]]],
        ]), count: 20, seed: 71) as $value) {
            Assert::true(is_array($value) && array_key_exists('a', $value) && count($value) >= 2);
        }

        foreach (Gen::sample($compiler->compile([
            'allOf' => [
                ['type' => 'object', 'properties' => ['a' => ['const' => 1]], 'required' => ['a']],
                ['required' => ['a'], 'properties' => ['a' => []]],
            ],
        ]), count: 10, seed: 73) as $value) {
            Assert::true(is_array($value) && $value['a'] === 1);
        }
    }

    public function allOfBranchesBoundingAdditionalPropertiesMustCoverTheirSiblings(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $factory = new Psr17Factory();
        $covering = ['allOf' => [
            ['type' => 'object', 'required' => ['a'], 'additionalProperties' => false, 'properties' => ['a' => ['type' => 'string', 'maxLength' => 3], 'b' => ['type' => 'integer']]],
            ['type' => 'object', 'properties' => ['a' => ['type' => 'string', 'minLength' => 1]], 'required' => ['b']],
        ]];
        $contract = Contract::fromArray(['openapi' => '3.1.0', 'paths' => ['/m' => ['post' => [
            'operationId' => 'm',
            'requestBody' => ['required' => true, 'content' => ['application/json' => ['schema' => $covering]]],
            'responses' => ['204' => []],
        ]]]]);
        $operation = $contract->operation('m');
        foreach (Gen::sample($compiler->compile($covering), count: 30, seed: 5) as $value) {
            $request = (new RequestMaterializer($factory, $factory))->materialize($operation, [
                'operationKey' => 'm', 'path' => [], 'query' => [], 'headers' => [], 'cookies' => [],
                'body' => ['mediaType' => 'application/json', 'encoding' => 'json', 'value' => $value], 'misuse' => null,
            ]);
            Assert::true($contract->validateRequest($request)->isValid());
        }

        foreach ([
            [['type' => 'object', 'additionalProperties' => false, 'properties' => ['a' => ['type' => 'string']]], ['type' => 'object', 'properties' => ['b' => ['type' => 'integer']]]],
            [['type' => 'object', 'properties' => ['b' => ['type' => 'integer']]], ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'properties' => ['a' => ['type' => 'string']]]],
            [['type' => 'object', 'additionalProperties' => false], ['type' => 'object', 'properties' => ['b' => ['type' => 'integer']]]],
        ] as $branches) {
            try {
                $compiler->compile(['allOf' => $branches]);
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration $exception) {
                Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation: allOf branch bounding additionalProperties cannot admit sibling property "b"');
            }
        }
        Assert::same(count(Gen::sample($compiler->compile(['allOf' => [['type' => 'object', 'additionalProperties' => true], ['type' => 'object', 'properties' => ['b' => ['type' => 'integer']]]]]), count: 3, seed: 1)), 3);
    }

    public function notTypeCoveringTheSourceTypeFailsClosed(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        foreach ([
            ['type' => 'string', 'not' => ['type' => 'string']],
            ['type' => 'integer', 'not' => ['type' => 'number']],
            ['type' => ['string', 'integer'], 'not' => ['type' => ['integer', 'string']]],
            ['properties' => [], 'not' => ['type' => 'object']],
            ['items' => ['type' => 'string'], 'not' => ['type' => 'array']],
        ] as $schema) {
            try {
                $compiler->compile($schema);
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration $exception) {
                Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation: not excludes every value of the declared type');
            }
        }
        foreach (Gen::sample($compiler->compile(['type' => ['string', 'integer'], 'not' => ['type' => 'string']]), count: 20, seed: 9) as $value) {
            Assert::true(is_int($value));
        }
        foreach (Gen::sample($compiler->compile(['type' => 'number', 'not' => ['type' => 'integer']]), count: 5, seed: 9) as $value) {
            Assert::true(is_float($value));
        }
        Assert::same(count(Gen::sample($compiler->compile(['type' => 'string', 'not' => ['enum' => ['a']]]), count: 3, seed: 9)), 3);
    }

    public function uniqueItemsOverAFiniteDomainFailClosedBelowMinItems(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        foreach ([
            ['type' => 'boolean'],
            ['enum' => ['a', 'b', 'a']],
            ['const' => 1, 'minItems' => 2],
            ['type' => 'null', 'minItems' => 2],
        ] as $items) {
            $min = $items['minItems'] ?? 3;
            unset($items['minItems']);

            try {
                $compiler->compile(['type' => 'array', 'uniqueItems' => true, 'minItems' => $min, 'items' => $items]);
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration $exception) {
                Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation: uniqueItems cannot fill minItems from the finite item domain');
            }
        }
        foreach (Gen::sample($compiler->compile(['type' => 'array', 'uniqueItems' => true, 'minItems' => 2, 'maxItems' => 2, 'items' => ['type' => 'boolean']]), count: 5, seed: 3) as $value) {
            Assert::true(is_array($value) && count($value) === 2 && $value[0] !== $value[1]);
        }
        foreach (Gen::sample($compiler->compile(['type' => 'array', 'uniqueItems' => true, 'minItems' => 2, 'items' => ['enum' => ['a', 'b', 'a']]]), count: 5, seed: 3) as $value) {
            Assert::true(is_array($value) && count($value) === 2);
        }
        Assert::same(Gen::sample($compiler->compile(['type' => 'array', 'uniqueItems' => true, 'minItems' => 1, 'maxItems' => 1, 'items' => ['const' => 'c']]), count: 2, seed: 3), [['c'], ['c']]);
        Assert::same(Gen::sample($compiler->compile(['type' => 'array', 'uniqueItems' => true, 'minItems' => 1, 'maxItems' => 1, 'items' => ['type' => 'null']]), count: 2, seed: 3), [[null], [null]]);
        foreach (Gen::sample($compiler->compile(['type' => 'array', 'uniqueItems' => true, 'minItems' => 3, 'maxItems' => 3, 'items' => ['enum' => [1, '1', true]]]), count: 3, seed: 3) as $value) {
            Assert::true(is_array($value) && count($value) === 3);
        }
        Assert::same(count(Gen::sample($compiler->compile(['type' => 'array', 'minItems' => 3, 'maxItems' => 3, 'items' => ['type' => 'boolean']]), count: 2, seed: 3)), 2);
        Assert::same(count(Gen::sample($compiler->compile(['type' => 'array', 'uniqueItems' => true, 'minItems' => 3, 'maxItems' => 3, 'items' => ['type' => 'integer']]), count: 2, seed: 3)), 2);
    }

    public function exclusiveBoundsStepInsideNarrowWindows(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        foreach (Gen::sample($compiler->compile(['type' => 'number', 'minimum' => 0, 'exclusiveMinimum' => true, 'maximum' => 0.05]), count: 20, seed: 5) as $value) {
            Assert::true(is_float($value) && $value > 0.0 && $value <= 0.05);
        }
        foreach (Gen::sample($compiler->compile(['type' => 'number', 'minimum' => 1, 'exclusiveMinimum' => true, 'maximum' => 1.02, 'exclusiveMaximum' => true]), count: 20, seed: 5) as $value) {
            Assert::true(is_float($value) && $value > 1.0 && $value < 1.02);
        }
        $open = Gen::sample($compiler->compile(['type' => 'number', 'minimum' => 0, 'exclusiveMinimum' => true, 'maximum' => 0.4]), count: 60, seed: 5);
        Assert::true(max($open) > 0.3 && min($open) > 0.0);
        $closed = Gen::sample($compiler->compile(['type' => 'number', 'minimum' => 0.1, 'maximum' => 0.4, 'exclusiveMaximum' => true]), count: 60, seed: 5);
        Assert::true(max($closed) < 0.4 && min($closed) < 0.2);
        foreach ([
            ['type' => 'number', 'minimum' => 1, 'maximum' => 1, 'exclusiveMinimum' => true],
            ['type' => 'number', 'minimum' => 2, 'maximum' => 1, 'exclusiveMaximum' => true],
        ] as $schema) {
            try {
                $compiler->compile($schema);
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration $exception) {
                Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation: number bounds leave no value');
            }
        }
    }

    public function exclusiveBoundsStayOutsideAtTheSubnormalLimits(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        Assert::same(
            Gen::sample($compiler->compile([
                'type' => 'number',
                'minimum' => 0.0,
                'maximum' => 5e-324,
                'exclusiveMinimum' => true,
            ]), count: 4, seed: 1),
            [5e-324, 5e-324, 5e-324, 5e-324],
        );
        Assert::same(
            Gen::sample($compiler->compile([
                'type' => 'number',
                'minimum' => -5e-324,
                'maximum' => 0.0,
                'exclusiveMaximum' => true,
            ]), count: 4, seed: 1),
            [-5e-324, -5e-324, -5e-324, -5e-324],
        );
    }

    public function exclusiveBoundsUseTheAdjacentNormalDouble(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        Assert::same(
            Gen::sample($compiler->compile([
                'type' => 'number',
                'minimum' => 1.0,
                'maximum' => 1.0000000000000002,
                'exclusiveMinimum' => true,
            ]), count: 4, seed: 1),
            [1.0000000000000002, 1.0000000000000002, 1.0000000000000002, 1.0000000000000002],
        );
        Assert::same(
            Gen::sample($compiler->compile([
                'type' => 'number',
                'minimum' => -1.0000000000000002,
                'maximum' => -1.0,
                'exclusiveMaximum' => true,
            ]), count: 4, seed: 1),
            [-1.0000000000000002, -1.0000000000000002, -1.0000000000000002, -1.0000000000000002],
        );
    }

    public function exclusiveMinimumCarriesThroughTheMantissaBytes(): void
    {
        Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation: number bounds leave no value');

        (new SchemaArbitraryCompiler())->compile([
            'type' => 'number',
            'minimum' => 0.9999999999999999,
            'exclusiveMinimum' => true,
            'maximum' => 1.0,
            'exclusiveMaximum' => true,
        ]);
    }

    public function exclusiveMaximumOnAPositiveValueBorrowsThroughTheLowBytes(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        Assert::same(
            Gen::sample($compiler->compile([
                'type' => 'number',
                'minimum' => 0.9999999999999999,
                'maximum' => 1.0,
                'exclusiveMaximum' => true,
            ]), count: 4, seed: 1),
            [0.9999999999999999, 0.9999999999999999, 0.9999999999999999, 0.9999999999999999],
        );
    }

    public function fractionalIntegerBoundsRoundInward(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $values = Gen::sample($compiler->compile(['type' => 'integer', 'minimum' => 0.2, 'maximum' => 2.8]), count: 40, seed: 5);
        Assert::same(min($values), 1);
        Assert::same(max($values), 2);
        Assert::same(Gen::sample($compiler->compile(['type' => 'integer', 'minimum' => 3.0, 'maximum' => 3.0]), count: 2, seed: 5), [3, 3]);

        try {
            $compiler->compile(['type' => 'integer', 'minimum' => '1']);
            Assert::true(actual: false, message: 'Expected unsupported generation exception');
        } catch (UnsupportedGeneration $exception) {
            Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation: minimum for an integer must be numeric');
        }
    }

    public function acceptsEmptyPropertyMapsInsideAllOf(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'allOf' => [['type' => 'object', 'properties' => [], 'maxProperties' => 0]],
        ]), count: 5, seed: 79);

        Assert::same($values, [[], [], [], [], []]);
    }

    public function rejectsOneOfBranchesWithoutTypes(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile(['oneOf' => [['const' => 'x'], ['type' => 'integer']]]);
    }

    public function treatsPasswordAsAPlainStringAnnotation(): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'string',
            'format' => 'password',
            'minLength' => 2,
            'maxLength' => 4,
        ]), count: 20, seed: 131) as $value) {
            Assert::true(is_string($value) && mb_strlen($value) >= 2 && mb_strlen($value) <= 4);
        }
    }

    public function generatesEmptyStringsForZeroLengthBudgets(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        Assert::same(Gen::sample($compiler->compile(['type' => 'string', 'maxLength' => 0]), count: 3, seed: 83), ['', '', '']);
        Assert::same(Gen::sample($compiler->compile(['type' => 'string', 'pattern' => '^x*$', 'maxLength' => 0]), count: 3, seed: 89), ['', '', '']);
        Assert::same(Gen::sample($compiler->compile(['type' => 'string', 'format' => 'password', 'maxLength' => 0]), count: 3, seed: 89), ['', '', '']);

        Expect::exception(UnsupportedGeneration::class);
        $compiler->compile(['type' => 'string', 'format' => 'uuid', 'maxLength' => 0]);
    }

    public function patternStringsHonorTheLengthFilter(): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'string',
            'pattern' => '^x*$',
            'minLength' => 1,
        ]), count: 60, seed: 97) as $value) {
            Assert::true(is_string($value) && $value !== '');
        }

        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'string',
            'format' => 'password',
            'pattern' => '^x*$',
            'minLength' => 1,
        ]), count: 60, seed: 113) as $value) {
            Assert::true(is_string($value) && $value !== '');
        }
    }

    public function patternCombinedWithAnAssertedFormatFailsClosed(): void
    {
        try {
            (new SchemaArbitraryCompiler())->compile(['type' => 'string', 'format' => 'uuid', 'pattern' => '^x*$']);
            Assert::true(actual: false, message: 'Expected unsupported generation exception');
        } catch (UnsupportedGeneration $exception) {
            Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation: pattern combined with format "uuid" is outside the supported subset');
        }
    }

    public function integerDefaultsCoverTheFullBoundedDomain(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile(['type' => 'integer']), count: 60, seed: 11);

        Assert::same(min($values), -1000);
        Assert::same(max($values), 1000);
    }

    public function integerMultiplesRoundInwardAtTheBoundaries(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'integer',
            'minimum' => 5,
            'maximum' => 11,
            'multipleOf' => 4,
        ]), count: 20, seed: 7);

        Assert::same(array_values(array_unique($values)), [8]);
    }

    public function integerMultiplesKeepExtremeBoundsInTheIntegerDomain(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $values = Gen::sample($compiler->compile([
            'type' => 'integer',
            'minimum' => PHP_INT_MAX - 1,
            'maximum' => PHP_INT_MAX,
            'multipleOf' => 2,
        ]), count: 4, seed: 1);

        Assert::same($values, [PHP_INT_MAX - 1, PHP_INT_MAX - 1, PHP_INT_MAX - 1, PHP_INT_MAX - 1]);
    }

    public function integerMultiplesRoundBothSignsIntoTheirBoundedDomain(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $positive = Gen::sample($compiler->compile([
            'type' => 'integer',
            'minimum' => 1,
            'maximum' => 9,
            'multipleOf' => 4,
        ]), count: 100, seed: 19);
        $negative = Gen::sample($compiler->compile([
            'type' => 'integer',
            'minimum' => -9,
            'maximum' => -3,
            'multipleOf' => 4,
        ]), count: 100, seed: 19);

        Assert::same(min($positive), 4);
        Assert::same(max($positive), 8);
        Assert::same(min($negative), -8);
        Assert::same(max($negative), -4);
    }

    public function integerMultiplesOnADivisibleNegativeMaximumStayExact(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        Assert::same(
            Gen::sample($compiler->compile([
                'type' => 'integer',
                'minimum' => -9,
                'maximum' => -9,
                'multipleOf' => 3,
            ]), count: 4, seed: 1),
            [-9, -9, -9, -9],
        );
    }

    public function integerMultiplesOnANonDivisibleNegativeMaximumStayBelowIt(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $values = Gen::sample($compiler->compile([
            'type' => 'integer',
            'minimum' => -10,
            'maximum' => -1,
            'multipleOf' => 3,
        ]), count: 100, seed: 1);

        $unique = array_values(array_unique($values));
        sort($unique);

        Assert::same($unique, [-9, -6, -3]);
    }

    public function integerMultiplesReachTheNativeMinimum(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        Assert::same(
            Gen::sample($compiler->compile([
                'type' => 'integer',
                'minimum' => PHP_INT_MIN,
                'maximum' => PHP_INT_MIN,
                'multipleOf' => 2,
            ]), count: 2, seed: 1),
            [PHP_INT_MIN, PHP_INT_MIN],
        );
    }

    #[DataProvider('integerExclusiveNativeLimitProvider')]
    public function integerExclusiveNativeLimitsFailClosed(array $schema): void
    {
        Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation: integer bounds leave no value');

        (new SchemaArbitraryCompiler())->compile($schema);
    }

    /** @return iterable<string, array{array<string, int|bool|string>}> */
    public static function integerExclusiveNativeLimitProvider(): iterable
    {
        yield 'exclusive minimum at the native maximum' => [['type' => 'integer', 'minimum' => PHP_INT_MAX, 'exclusiveMinimum' => true]];
        yield 'exclusive maximum at the native minimum' => [['type' => 'integer', 'maximum' => PHP_INT_MIN, 'exclusiveMaximum' => true]];
        yield 'exclusive minimum at the native maximum with the maximum beside it' => [['type' => 'integer', 'minimum' => PHP_INT_MAX, 'maximum' => PHP_INT_MAX, 'exclusiveMinimum' => true]];
        yield 'exclusive maximum at the native minimum with the minimum beside it' => [['type' => 'integer', 'minimum' => PHP_INT_MIN, 'maximum' => PHP_INT_MIN, 'exclusiveMaximum' => true]];
    }

    public function numberMultiplesOutsideTheIndexDomainFailClosed(): void
    {
        Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation: number multipleOf index is outside the supported integer range');

        (new SchemaArbitraryCompiler())->compile([
            'type' => 'number',
            'minimum' => PHP_INT_MAX - 1,
            'maximum' => PHP_INT_MAX,
            'multipleOf' => 1,
        ]);
    }

    public function numberBoundsRejectNonFiniteValues(): void
    {
        Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation: number bounds must be finite');

        (new SchemaArbitraryCompiler())->compile([
            'type' => 'number',
            'minimum' => 0.0,
            'maximum' => INF,
        ]);
    }

    public function numberMultiplesKeepTheNativeMinimumIndex(): void
    {
        Assert::same(
            Gen::sample((new SchemaArbitraryCompiler())->compile([
                'type' => 'number',
                'minimum' => PHP_INT_MIN,
                'maximum' => PHP_INT_MIN,
                'multipleOf' => 1,
            ]), count: 2, seed: 1),
            [(float) PHP_INT_MIN, (float) PHP_INT_MIN],
        );
    }

    public function numberBoundsSupportSingleValueWindows(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        Assert::same(Gen::sample($compiler->compile(['type' => 'number', 'minimum' => 2.5, 'maximum' => 2.5]), count: 3, seed: 3), [2.5, 2.5, 2.5]);
        Assert::same(Gen::sample($compiler->compile(['type' => 'number', 'minimum' => 2.5, 'maximum' => 2.5, 'multipleOf' => 2.5]), count: 3, seed: 5), [2.5, 2.5, 2.5]);
    }

    public function arraysMayBeEmptyByDefaultAndRepeatWithoutUniqueItems(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        $values = Gen::sample($compiler->compile(['type' => 'array', 'items' => ['const' => 1], 'maxItems' => 2]), count: 30, seed: 5);
        Assert::true(in_array([], $values, strict: true));

        $repeated = Gen::sample($compiler->compile([
            'type' => 'array',
            'items' => ['enum' => [1, 2]],
            'minItems' => 3,
            'maxItems' => 3,
        ]), count: 10, seed: 101);
        foreach ($repeated as $list) {
            Assert::true(is_array($list) && count($list) === 3);
        }
    }

    public function rejectsScalarRequiredDeclarations(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile(['type' => 'object', 'required' => 'id', 'properties' => []]);
    }

    public function declaredPropertiesStayClosedWithoutMinProperties(): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'properties' => ['a' => ['const' => 1]],
        ]), count: 40, seed: 3) as $value) {
            Assert::true(is_array($value) && array_diff(array_keys($value), ['a']) === []);
        }
    }

    public function additionalPropertiesFillMissingCardinality(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        foreach (Gen::sample($compiler->compile([
            'type' => 'object',
            'properties' => ['a' => ['const' => 1]],
            'minProperties' => 2,
        ]), count: 20, seed: 103) as $value) {
            Assert::true(is_array($value) && count($value) >= 2);
        }

        foreach (Gen::sample($compiler->compile([
            'type' => 'object',
            'properties' => ['a' => ['const' => 1], 'b' => ['const' => 2]],
            'required' => ['a', 'b'],
            'minProperties' => 1,
            'maxProperties' => 2,
        ]), count: 20, seed: 107) as $value) {
            Assert::same($value, ['a' => 1, 'b' => 2]);
        }
    }

    public function generatedExtrasStayWithinTheDocumentedDomain(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'minProperties' => 1,
            'maxProperties' => 3,
        ]), count: 120, seed: 13);

        $seenTypes = [];
        $seen = ['empty-string' => false, 'key-1' => false, 'key-8' => false, 'int-min' => false, 'int-max' => false, 'string-8' => false];
        foreach ($values as $object) {
            Assert::true(is_array($object) && count($object) >= 1 && count($object) <= 3);
            foreach ($object as $key => $item) {
                Assert::true(is_string($key) && strlen($key) >= 1 && strlen($key) <= 8);
                Assert::true($item === null || is_bool($item) || is_string($item) || is_int($item));
                $seen['key-1'] = $seen['key-1'] || strlen($key) === 1;
                $seen['key-8'] = $seen['key-8'] || strlen($key) === 8;
                if (is_string($item)) {
                    Assert::true(mb_strlen($item) <= 8);
                    $seen['empty-string'] = $seen['empty-string'] || $item === '';
                    $seen['string-8'] = $seen['string-8'] || mb_strlen($item) === 8;
                }
                if (is_int($item)) {
                    Assert::true($item >= -1000 && $item <= 1000);
                    $seen['int-min'] = $seen['int-min'] || $item === -1000;
                    $seen['int-max'] = $seen['int-max'] || $item === 1000;
                }
                $seenTypes[get_debug_type($item)] = true;
            }
        }
        Assert::same($seen, ['empty-string' => true, 'key-1' => true, 'key-8' => true, 'int-min' => true, 'int-max' => true, 'string-8' => true]);
        Assert::same(count($seenTypes), 4);
    }

    public function extrasStayOptionalWhenRequiredPropertiesSatisfyMinProperties(): void
    {
        $values = Gen::sample((new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'properties' => ['a' => ['const' => 1], 'b' => ['const' => 2]],
            'required' => ['a', 'b'],
            'minProperties' => 1,
        ]), count: 30, seed: 17);

        $bare = 0;
        foreach ($values as $object) {
            Assert::true(is_array($object) && count($object) <= 16);
            $bare += array_keys($object) === ['a', 'b'] ? 1 : 0;
        }
        Assert::true($bare > 0);
    }

    public function formatLengthWindowsFailClosedAtCompileTime(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        foreach ([
            ['format' => 'uuid', 'maxLength' => 10],
            ['format' => 'uuid', 'minLength' => 37],
            ['format' => 'date', 'maxLength' => 9],
            ['format' => 'date-time', 'minLength' => 30],
            ['format' => 'ipv4', 'maxLength' => 6],
            ['format' => 'email', 'maxLength' => 5],
            ['format' => 'uri', 'maxLength' => 11],
        ] as $constraints) {
            try {
                $compiler->compile(['type' => 'string', ...$constraints]);
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration $exception) {
                Assert::same($exception->getMessage(), sprintf('Unsupported OpenAPI schema generation: format "%s" cannot satisfy the length window', $constraints['format']));
            }
        }
        foreach (Gen::sample($compiler->compile(['type' => 'string', 'format' => 'uuid', 'minLength' => 36, 'maxLength' => 36]), count: 3, seed: 7) as $value) {
            Assert::same(strlen($value), 36);
        }
        foreach (Gen::sample($compiler->compile(['type' => 'string', 'format' => 'ipv4', 'minLength' => 7, 'maxLength' => 15]), count: 20, seed: 7) as $value) {
            Assert::true(strlen($value) >= 7 && strlen($value) <= 15);
        }
        foreach ([['minLength' => 10, 'maxLength' => 15], ['minLength' => 8, 'maxLength' => 10], ['minLength' => 15], ['maxLength' => 7]] as $window) {
            Assert::instanceOf($compiler->compile(['type' => 'string', 'format' => 'ipv4', ...$window]), ArbitraryInterface::class);
        }

        try {
            $compiler->compile(['type' => 'string', 'pattern' => 42]);
            Assert::true(actual: false, message: 'Expected unsupported generation exception');
        } catch (UnsupportedGeneration $exception) {
            Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation: pattern must be a string');
        }
    }

    public function reportsExactMessagesForMalformedPropertyValues(): void
    {
        try {
            (new SchemaArbitraryCompiler())->compile(['type' => 'object', 'properties' => ['a' => ['x']]]);
            Assert::true(actual: false, message: 'Expected unsupported generation exception');
        } catch (UnsupportedGeneration $exception) {
            Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation: object properties must contain named schema objects');
        }

        try {
            (new SchemaArbitraryCompiler())->compile(['type' => 'integer', 'not' => ['type' => ['string', 42]]]);
            Assert::true(actual: false, message: 'Expected unsupported generation exception');
        } catch (UnsupportedGeneration $exception) {
            Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation: not type must be a string or list of strings');
        }
    }

    public function acceptsANumericExclusiveMaximum(): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile(['type' => 'integer', 'exclusiveMaximum' => 5]), count: 50, seed: 3) as $value) {
            Assert::true(is_int($value) && $value < 5);
        }
    }

    public function checksAdditionalPropertiesShapeOnEveryType(): void
    {
        Expect::exception(UnsupportedGeneration::class);

        (new SchemaArbitraryCompiler())->compile(['type' => 'string', 'additionalProperties' => ['x']]);
    }

    /**
     * The contract compiles a schema that refers to itself as `$defs` plus a
     * local `$ref` for every reference back into the cycle. Generation
     * unfolds it a bounded number of levels and ends at a leaf that leaves
     * the recursive member out — so every value is finite, every value
     * satisfies the schema, and the depth is actually reached.
     */
    public function generatesARecursiveSchemaToABoundedDepth(): void
    {
        $node = [
            'type' => 'object',
            'required' => ['name'],
            'additionalProperties' => false,
            'properties' => [
                'name' => ['type' => 'string', 'maxLength' => 3],
                'children' => ['type' => 'array', 'maxItems' => 2, 'items' => ['$ref' => '#/$defs/components.schemas.Node', 'type' => 'object']],
            ],
        ];
        $schema = [...$node, '$defs' => ['components.schemas.Node' => $node]];
        $check = new SchemaCheck();
        $deepest = 0;
        $depth = static function (array $value) use (&$depth): int {
            $below = 0;
            foreach ($value['children'] ?? [] as $child) {
                $below = max($below, $depth($child));
            }

            return 1 + $below;
        };

        $encoder = new JsonBodyEncoder();
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 200, seed: 7) as $value) {
            Assert::true(is_array($value));
            Assert::true($check->accepts(json_decode($encoder->encode($value, $schema)), $schema, SchemaDialect::OpenApi31));
            $deepest = max($deepest, $depth($value));
        }
        // The root, three unfolded levels, and the leaf.
        Assert::same($deepest, 5);
    }

    /**
     * A def name is whatever pointer the contract wrote, JSON-Pointer-escaped
     * in the `$ref` — a cross-file def is `a.json:Node`, and a name may hold
     * `/` or `~`; the empty def is the unconstrained schema.
     */
    public function readsTheDefNameOffTheEscapedPointer(): void
    {
        $schema = [
            'type' => 'object',
            'required' => ['a', 'b'],
            'properties' => [
                'a' => ['$ref' => '#/$defs/a~1b~0c'],
                'b' => ['$ref' => '#/$defs/any'],
            ],
            '$defs' => ['a/b~c' => ['type' => 'integer', 'minimum' => 3, 'maximum' => 3], 'any' => []],
        ];

        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 5, seed: 1) as $value) {
            Assert::same($value['a'], 3);
            Assert::true(array_key_exists('b', $value));
        }
    }

    /**
     * The leaf ends the recursion wherever the schema gives it a way out: an
     * optional member left out, an array allowed to be empty, a branch of a
     * choice skipped, a def that merely aliases another. A def whose only
     * way down is a required member that is the def itself has no finite
     * instance, and is refused with the def named.
     */
    #[DataProvider('recursiveShapes')]
    public function endsTheRecursionWhereTheSchemaAllowsIt(array $defs, array $root, ?string $refusal): void
    {
        $schema = [...$root, '$defs' => $defs];
        if ($refusal !== null) {
            Expect::exception(UnsupportedGeneration::class)->withMessage('Unsupported OpenAPI schema generation: ' . $refusal);
        }

        $arbitrary = (new SchemaArbitraryCompiler())->compile($schema);

        $check = new SchemaCheck();
        $encoder = new JsonBodyEncoder();
        foreach (Gen::sample($arbitrary, count: 60, seed: 3) as $value) {
            Assert::true($check->accepts(json_decode($encoder->encode($value, $schema)), $schema, SchemaDialect::OpenApi31));
        }
    }

    /** @return iterable<string, array{array<string, array<string, mixed>>, array<string, mixed>, ?string}> */
    public static function recursiveShapes(): iterable
    {
        $ref = ['$ref' => '#/$defs/N', 'type' => 'object'];
        yield 'optional member' => [
            ['N' => ['type' => 'object', 'properties' => ['next' => $ref]]],
            ['type' => 'object', 'properties' => ['next' => $ref]],
            null,
        ];
        yield 'array that may be empty' => [
            ['N' => ['type' => 'object', 'required' => ['items'], 'properties' => ['items' => ['type' => 'array', 'maxItems' => 2, 'items' => $ref]]]],
            ['type' => 'object', 'required' => ['items'], 'properties' => ['items' => ['type' => 'array', 'maxItems' => 2, 'items' => $ref]]],
            null,
        ];
        yield 'a choice with a way out' => [
            ['N' => ['type' => 'object', 'required' => ['v'], 'properties' => ['v' => ['oneOf' => [['type' => 'integer'], $ref]]]]],
            ['type' => 'object', 'required' => ['v'], 'properties' => ['v' => ['anyOf' => [['type' => 'string'], $ref]]]],
            null,
        ];
        yield 'mutual recursion' => [
            [
                'A' => ['type' => 'object', 'properties' => ['b' => ['$ref' => '#/$defs/B', 'type' => 'object']]],
                'B' => ['type' => 'object', 'required' => ['a'], 'properties' => ['a' => ['$ref' => '#/$defs/A', 'type' => 'object'], 'tag' => ['type' => 'string']]],
            ],
            ['type' => 'object', 'properties' => ['b' => ['$ref' => '#/$defs/B', 'type' => 'object']]],
            null,
        ];
        yield 'a conjunction with the def' => [
            ['N' => ['type' => 'object', 'required' => ['n'], 'properties' => ['next' => $ref, 'n' => ['type' => 'integer']]]],
            ['allOf' => [$ref, ['properties' => ['n' => ['minimum' => 1, 'maximum' => 3]]]]],
            null,
        ];
        yield 'a required member that is the def itself' => [
            ['N' => ['type' => 'object', 'required' => ['next'], 'properties' => ['next' => $ref]]],
            ['type' => 'object', 'properties' => ['root' => $ref]],
            'recursive schema "N" has no finite instance',
        ];
        yield 'an array that may not be empty' => [
            ['N' => ['type' => 'array', 'minItems' => 1, 'items' => $ref]],
            ['type' => 'array', 'items' => $ref],
            'recursive schema "N" has no finite instance',
        ];
        yield 'a choice with no way out' => [
            ['N' => ['type' => 'object', 'required' => ['v'], 'properties' => ['v' => ['anyOf' => [$ref, ['$ref' => '#/$defs/N', 'type' => 'object']]]]]],
            ['type' => 'object', 'properties' => ['root' => $ref]],
            'recursive schema "N" has no finite instance',
        ];
        yield 'a def in its own conjunction' => [
            ['N' => ['allOf' => [$ref]]],
            ['type' => 'object', 'properties' => ['root' => $ref]],
            '$defs member "N" is an allOf member of itself',
        ];
    }

    public function mergesObjectAllOfBranches(): void
    {
        $arbitrary = (new SchemaArbitraryCompiler())->compile([
            'allOf' => [
                [
                    'type' => 'object',
                    'required' => ['id'],
                    'properties' => ['id' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 4]],
                ],
                [
                    'type' => 'object',
                    'required' => ['name'],
                    'properties' => ['name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 4]],
                ],
            ],
        ]);

        foreach (Gen::sample($arbitrary, count: 20, seed: 41) as $value) {
            Assert::true(is_array($value) && array_key_exists('id', $value) && array_key_exists('name', $value));
        }
    }

    public function nullableWithAnEnumYieldsNullOnlyWhenTheEnumListsIt(): void
    {
        $closed = (new SchemaArbitraryCompiler())->compile(['type' => 'string', 'nullable' => true, 'enum' => ['a', 'b']]);
        $open = (new SchemaArbitraryCompiler())->compile(['type' => 'string', 'nullable' => true, 'enum' => ['a', null]]);
        $const = (new SchemaArbitraryCompiler())->compile(['type' => 'string', 'nullable' => true, 'const' => 'a']);
        $sawNull = false;
        foreach (range(1, 60) as $seed) {
            Assert::true(in_array($closed->generate(new Random($seed))->value, ['a', 'b'], strict: true));
            Assert::same($const->generate(new Random($seed))->value, 'a');
            $sawNull = $sawNull || $open->generate(new Random($seed))->value === null;
        }

        Assert::true($sawNull, 'an enum listing null never produced it');
    }

    public function extendedArraysHonourContainsCardinalityAndClosedTails(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        // `minContains` above `minItems`, and a tail that must satisfy both
        // `items` and `contains`.
        $witnesses = $compiler->compile([
            'type' => 'array',
            'items' => ['type' => 'integer'],
            'contains' => ['type' => 'integer', 'minimum' => 5],
            'minContains' => 3,
            'maxItems' => 4,
        ]);
        foreach (Gen::sample($witnesses, count: 20, seed: 53) as $value) {
            Assert::true(is_array($value) && count($value) >= 3);
            foreach ($value as $item) {
                Assert::true(is_int($item) && $item >= 5);
            }
        }

        // `maxContains` below `maxItems` bounds the length from above.
        $bounded = $compiler->compile([
            'type' => 'array',
            'contains' => ['type' => 'boolean'],
            'minContains' => 0,
            'maxContains' => 1,
            'maxItems' => 5,
        ]);
        foreach (Gen::sample($bounded, count: 20, seed: 59) as $value) {
            Assert::true(is_array($value) && count($value) <= 1);
        }

        // `contains: false` with no `items` admits nothing but the empty array.
        $refused = $compiler->compile([
            'type' => 'array',
            'contains' => false,
            'minContains' => 0,
        ]);
        Assert::same(Gen::sample($refused, count: 5, seed: 61), [[], [], [], [], []]);

        // `unevaluatedItems` is the tail of an array that declares no `items`.
        $unevaluated = $compiler->compile([
            'type' => 'array',
            'prefixItems' => [['const' => 'head']],
            'unevaluatedItems' => ['type' => 'string', 'maxLength' => 3],
            'minItems' => 1,
            'maxItems' => 3,
        ]);
        foreach (Gen::sample($unevaluated, count: 20, seed: 67) as $value) {
            Assert::true(is_array($value) && $value !== [] && $value[0] === 'head');
            foreach (array_slice($value, 1) as $item) {
                Assert::true(is_string($item) && mb_strlen($item) <= 3);
            }
        }

        // A prefix that closes the tuple: `items: false` caps the length at
        // the prefix, and a `false` member closes it earlier still.
        $closed = $compiler->compile([
            'type' => 'array',
            'prefixItems' => [['const' => 'a'], ['const' => 'b'], ['const' => 'c']],
            'items' => false,
        ]);
        $lengths = [];
        foreach (Gen::sample($closed, count: 30, seed: 71) as $value) {
            Assert::true(is_array($value));
            $lengths[count($value)] = true;
        }
        Assert::true(count($lengths) === 4, 'a closed prefix did not offer every length');

        // A `false` prefix member truncates the tuple at that index.
        $truncated = $compiler->compile([
            'type' => 'array',
            'prefixItems' => [['const' => 'a'], false, ['const' => 'c']],
        ]);
        foreach (Gen::sample($truncated, count: 20, seed: 73) as $value) {
            Assert::true(is_array($value) && count($value) <= 1);
        }

        // A prefix longer than `maxItems` contributes only what fits.
        foreach (Gen::sample($compiler->compile([
            'type' => 'array',
            'prefixItems' => [['const' => 'a'], ['const' => 'b'], ['const' => 'c']],
            'items' => false,
            'maxItems' => 2,
        ]), count: 10, seed: 79) as $value) {
            Assert::true(is_array($value) && count($value) <= 2);
        }
    }

    public function everyDependentTriggerCombinationIsReachable(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $schema = [
            'type' => 'object',
            'properties' => [
                'a' => ['type' => 'boolean'],
                'b' => ['type' => 'boolean'],
                'x' => ['type' => 'boolean'],
                'y' => ['type' => 'boolean'],
            ],
            'dependentRequired' => ['a' => ['x'], 'b' => ['y']],
            'additionalProperties' => false,
        ];
        $check = new SchemaCheck();
        $seen = [];
        foreach (Gen::sample($compiler->compile($schema), count: 200, seed: 83) as $value) {
            Assert::true(is_array($value));
            Assert::true($check->accepts((object) $value, $schema, SchemaDialect::OpenApi31));
            // Only the two triggers are enumerated; `x`/`y` follow from them.
            $seen[implode(',', array_intersect(['a', 'b'], array_keys($value)))] = true;
        }

        // Every one of the eight presence masks must be constructible: the
        // enumeration that builds them is the code under test.
        Assert::same(count($seen), 4, 'not every dependent trigger mask was generated');

        // A trigger that arrives through `dependentSchemas` rather than
        // `dependentRequired`: the two maps are merged into one trigger list.
        $pair = [
            'type' => 'object',
            'properties' => ['x' => ['type' => 'string'], 'y' => ['type' => 'string'], 'z' => ['type' => 'string']],
            'dependentRequired' => ['x' => ['y']],
            'dependentSchemas' => ['y' => ['required' => ['z']]],
        ];
        $masks = [];
        foreach (Gen::sample($compiler->compile($pair), count: 200, seed: 89) as $value) {
            Assert::true(is_array($value));
            Assert::true($check->accepts((object) $value, $pair, SchemaDialect::OpenApi31));
            $masks[implode(',', array_intersect(['x', 'y'], array_keys($value)))] = true;
        }
        // Three of the four masks: `x` present with `y` absent is the one the
        // enumeration has to notice and drop, and dropping it is the code
        // under test — a mask that survived would fail the check above.
        Assert::same(count($masks), 3);
        Assert::false(isset($masks['x']));
    }

    public function aNullableConstOrEnumNeverWidensToNull(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        // `nullable: true` beside a `const` the document wrote: the value is
        // the constant, never null.
        foreach (range(1, 20) as $seed) {
            Assert::same($compiler->compile(['type' => 'string', 'nullable' => true, 'const' => null])->generate(new Random($seed))->value, null);
            Assert::same($compiler->compile(['const' => 7, 'nullable' => true])->generate(new Random($seed))->value, 7);
        }

        // An enum that lists null selects it; one that does not, does not.
        $openEnum = $compiler->compile(['type' => 'string', 'nullable' => true, 'enum' => ['a', 'b']]);
        foreach (range(1, 20) as $seed) {
            Assert::true(in_array($openEnum->generate(new Random($seed))->value, ['a', 'b'], strict: true));
        }

        // A bare `nullable` with no enum or const is the only shape that
        // reaches `Gen::nullable()`.
        $bare = $compiler->compile(['type' => 'integer', 'minimum' => 3, 'maximum' => 5, 'nullable' => true]);
        $values = [];
        foreach (range(1, 40) as $seed) {
            $values[] = $bare->generate(new Random($seed))->value;
        }
        Assert::true(in_array(null, $values, strict: true));
        foreach ($values as $value) {
            Assert::true($value === null || (is_int($value) && $value >= 3 && $value <= 5));
        }
    }

    public function aDependentSchemaUnderADirectionRefusesAForeignProperty(): void
    {
        $schema = [
            'type' => 'object',
            'properties' => [
                'kind' => ['type' => 'string'],
                'detail' => ['type' => 'string'],
            ],
            'dependentSchemas' => ['kind' => ['required' => ['detail']]],
        ];
        $withFlag = [...$schema, 'properties' => ['kind' => ['type' => 'string'], 'detail' => ['type' => 'string', 'writeOnly' => true]]];

        foreach ([SchemaDirection::Request, SchemaDirection::Response] as $direction) {
            $compiler = new SchemaArbitraryCompiler(direction: $direction);
            Expect::exception(UnsupportedGeneration::class);
            $compiler->compile($withFlag);
        }

        // The same schema without the foreign-direction property generates in
        // both directions, so the refusal above is about the flag and not
        // about the direction itself.
        foreach ([
            ['type' => 'object', 'dependentRequired' => ['missing' => []]],
            $schema,
        ] as $case) {
            $values = Gen::sample((new SchemaArbitraryCompiler(direction: SchemaDirection::Response))->compile($case), count: 10, seed: 97);
            Assert::same(count($values), 10);
        }
    }

    public function containsWithNoWitnessIsStillGeneratedWhenMinContainsIsZero(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        // `minContains: 0` lets the empty array through, which a positive
        // `minContains` refuses; `contains: false` with it admits nothing else.
        $schema = [
            'type' => 'array',
            'items' => ['type' => 'integer'],
            'contains' => ['type' => 'integer', 'minimum' => 5],
            'minContains' => 0,
            'maxItems' => 3,
        ];
        $lengths = [];
        foreach (Gen::sample($compiler->compile($schema), count: 30, seed: 101) as $value) {
            Assert::true(is_array($value));
            $lengths[count($value)] = true;
            foreach ($value as $item) {
                Assert::true(is_int($item) && $item >= 5);
            }
        }
        Assert::true(array_key_exists(0, $lengths), 'minContains: 0 never produced the empty array');

        // `items: false` alongside `contains` closes the array at length 0.
        foreach (Gen::sample($compiler->compile([
            'type' => 'array',
            'items' => false,
            'contains' => ['type' => 'integer'],
            'minContains' => 0,
        ]), count: 5, seed: 103) as $value) {
            Assert::same($value, []);
        }

        // A tail whose type contradicts `contains` is refused outright, rather
        // than silently generating an array that satisfies neither.
        Expect::exception(UnsupportedGeneration::class);
        $compiler->compile([
            'type' => 'array',
            'items' => ['type' => 'integer'],
            'contains' => ['type' => 'string'],
        ]);

        // `contains: false` with `items: false` is the same closed tuple.
        foreach (Gen::sample($compiler->compile([
            'type' => 'array',
            'items' => false,
            'contains' => false,
        ]), count: 5, seed: 107) as $value) {
            Assert::same($value, []);
        }
    }

    public function aForeignDirectionPropertyIsNeverSentButKeepsItsName(): void
    {
        // A request never carries a `readOnly` member and a response never
        // carries a `writeOnly` one — each is the flag the other direction
        // owns.
        $schema = [
            'type' => 'object',
            'required' => ['id', 'computed'],
            'properties' => [
                'id' => ['type' => 'integer'],
                'computed' => ['type' => 'string', 'readOnly' => true],
            ],
            'additionalProperties' => false,
        ];

        foreach (Gen::sample((new SchemaArbitraryCompiler(direction: SchemaDirection::Request))->compile($schema), count: 40, seed: 109) as $value) {
            Assert::true(is_array($value) && array_key_exists('id', $value));
            Assert::false(array_key_exists('computed', $value));
        }

        // The mirror image: the same document under the response direction,
        // where `computed` is now the member that travels.
        foreach (Gen::sample((new SchemaArbitraryCompiler(direction: SchemaDirection::Response))->compile($schema), count: 40, seed: 113) as $value) {
            Assert::true(is_array($value) && array_key_exists('computed', $value));
        }

        // And a `writeOnly` member the other way round.
        $secret = [
            'type' => 'object',
            'required' => ['id', 'secret'],
            'properties' => [
                'id' => ['type' => 'integer'],
                'secret' => ['type' => 'string', 'writeOnly' => true],
            ],
            'additionalProperties' => false,
        ];
        foreach (Gen::sample((new SchemaArbitraryCompiler(direction: SchemaDirection::Response))->compile($secret), count: 40, seed: 127) as $value) {
            Assert::true(is_array($value) && array_key_exists('id', $value));
            Assert::false(array_key_exists('secret', $value));
        }

        foreach (Gen::sample((new SchemaArbitraryCompiler(direction: SchemaDirection::Request))->compile($secret), count: 20, seed: 131) as $value) {
            Assert::true(is_array($value) && array_key_exists('secret', $value));
        }
    }

    public function propertyNamesMustAcceptEveryDeclaredProperty(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        // A pattern that admits every declared name generates; one that
        // excludes a declared name is refused rather than dropping it.
        $admitting = [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer'], 'tag' => ['type' => 'string']],
            'propertyNames' => ['pattern' => '^[a-z]+$'],
            'additionalProperties' => ['type' => 'boolean'],
        ];
        foreach (Gen::sample($compiler->compile($admitting), count: 20, seed: 131) as $value) {
            Assert::true(is_array($value));
            foreach (array_keys($value) as $name) {
                Assert::true(is_string($name) && preg_match('~^[a-z]+$~', $name) === 1);
            }
        }

        foreach ([
            ['pattern' => '^id$'],
            ['pattern' => 42],
            ['pattern' => '([a-z'],
        ] as $propertyNames) {
            Expect::exception(UnsupportedGeneration::class);
            $compiler->compile(['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'tag' => ['type' => 'string']], 'propertyNames' => $propertyNames]);
        }

        // A `propertyNames` with no `pattern` constrains nothing.
        $unconstrained = [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer']],
            'propertyNames' => ['maxLength' => 4],
            'additionalProperties' => ['type' => 'string', 'maxLength' => 2],
        ];
        foreach (Gen::sample($compiler->compile($unconstrained), count: 20, seed: 137) as $value) {
            Assert::true(is_array($value));
            foreach ($value as $name => $member) {
                if ($name !== 'id') {
                    Assert::true(is_string($member) && mb_strlen($member) <= 2);
                }
            }
        }
    }

    public function uniqueItemsSeesTheExclusiveBoundsOfANumericItemDomain(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        // `0..1` with both bounds exclusive leaves exactly one value, so
        // `minItems: 2` is refused for want of a domain rather than left to
        // exhaust at run time (#123). With the bounds inclusive it holds two.
        foreach ([
            ['type' => 'integer', 'minimum' => 0, 'maximum' => 1, 'exclusiveMinimum' => true, 'exclusiveMaximum' => true],
            ['type' => 'integer', 'minimum' => 0, 'maximum' => 3, 'exclusiveMinimum' => true, 'exclusiveMaximum' => true],
        ] as $index) {
            Expect::exception(UnsupportedGeneration::class);
            $compiler->compile(['type' => 'array', 'items' => $index, 'uniqueItems' => true, 'minItems' => 2]);
        }

        foreach (Gen::sample($compiler->compile([
            'type' => 'array',
            'items' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 1, 'exclusiveMinimum' => true, 'exclusiveMaximum' => true],
            'uniqueItems' => true,
            'minItems' => 1,
            'maxItems' => 1,
        ]), count: 10, seed: 139) as $value) {
            Assert::same($value, [1]);
        }

        // A one-value domain is `const`, a two-value one an `enum`, and a
        // `boolean` a pair: each is knowable from the shape alone.
        foreach ([
            [['const' => 'x'], ['x']],
            [['enum' => ['x', 'y']], ['x', 'y']],
            [['type' => 'boolean'], [true, false]],
        ] as [$item, $expected]) {
            Assert::same(
                Gen::sample($compiler->compile(['type' => 'array', 'items' => $item, 'uniqueItems' => true, 'minItems' => 2, 'maxItems' => 2]), count: 10, seed: 149),
                array_fill(0, 10, $expected),
            );
        }

        // A `null` domain holds exactly one value.
        foreach (Gen::sample($compiler->compile(['type' => 'array', 'items' => ['type' => 'null'], 'uniqueItems' => true, 'minItems' => 1, 'maxItems' => 1]), count: 5, seed: 151) as $value) {
            Assert::same($value, [null]);
        }
    }

    public function containsIntersectsTheTailWithTheMembershipSchema(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        // Every emitted element answers both `items` and `contains`, which is
        // the intersection the compiler builds rather than either alone.
        $schema = [
            'type' => 'array',
            'items' => ['type' => 'integer'],
            'contains' => ['type' => 'integer', 'minimum' => 10],
            'minContains' => 2,
            'maxItems' => 3,
        ];
        foreach (Gen::sample($compiler->compile($schema), count: 20, seed: 157) as $value) {
            Assert::true(is_array($value) && count($value) >= 2);
            foreach ($value as $item) {
                Assert::true(is_int($item) && $item >= 10);
            }
        }

        // A `contains` with no `items` narrows nothing: the tail is whatever
        // an open array carries.
        foreach (Gen::sample($compiler->compile([
            'type' => 'array',
            'contains' => ['type' => 'integer'],
            'minContains' => 1,
            'maxItems' => 2,
        ]), count: 20, seed: 163) as $value) {
            Assert::true(is_array($value) && count($value) >= 1);
            foreach ($value as $item) {
                Assert::true(is_int($item));
            }
        }
    }

    public function aPatternNameIsToldApartFromAFreeOne(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        // Two patterns that a generated name may match either of: the value
        // under the name answers the schema of every pattern it matched.
        $schema = [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer']],
            'patternProperties' => [
                '^a' => ['type' => 'string', 'maxLength' => 3],
                'z$' => ['type' => 'boolean'],
            ],
            'additionalProperties' => false,
        ];
        $check = new SchemaCheck();
        $both = 0;
        foreach (Gen::sample($compiler->compile($schema), count: 100, seed: 167) as $value) {
            Assert::true(is_array($value));
            foreach ($value as $name => $member) {
                if ($name === 'id') {
                    Assert::true(is_int($member));

                    continue;
                }
                $matchesA = str_starts_with((string) $name, 'a');
                $matchesZ = str_ends_with((string) $name, 'z');
                Assert::true($matchesA || $matchesZ);
                if ($matchesA && $matchesZ) {
                    Assert::true(is_string($member) || is_bool($member));
                    ++$both;
                } elseif ($matchesA) {
                    Assert::true(is_string($member) && mb_strlen($member) <= 3);
                } else {
                    Assert::true(is_bool($member));
                }
            }
        }
        Assert::true($check->accepts((object) [], $schema, SchemaDialect::OpenApi31));

        // A name the pattern matches answers the pattern, never
        // `additionalProperties` — the two declarations are not alternatives
        // between which a name is chosen.
        $patternWins = [
            'type' => 'object',
            'patternProperties' => ['^p_' => ['type' => 'string', 'maxLength' => 4]],
            'additionalProperties' => ['type' => 'integer'],
        ];
        foreach (Gen::sample($compiler->compile($patternWins), count: 40, seed: 173) as $value) {
            Assert::true(is_array($value));
            foreach ($value as $name => $member) {
                if (str_starts_with((string) $name, 'p_')) {
                    Assert::true(is_string($member) && mb_strlen($member) <= 4);
                } else {
                    Assert::true(is_int($member));
                }
            }
        }

        Assert::true($check->accepts((object) [], $patternWins, SchemaDialect::OpenApi31));

        // A `patternProperties` entry that is not a named schema object is
        // refused before any name is drawn.
        Expect::exception(UnsupportedGeneration::class);
        $compiler->compile(['type' => 'object', 'patternProperties' => ['^a' => ['string']]]);
    }

    public function everyMemberAnswersTheSchemaOfItsOwnName(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $check = new SchemaCheck();

        // The value a member carries is compiled against the name it lands
        // under. Drawing the value once for the whole map handed every name
        // the schema of whichever name was drawn first, and two thirds of the
        // objects that reached the contract failed validation.
        $schema = [
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer']],
            'patternProperties' => [
                '^a' => ['type' => 'string', 'maxLength' => 3],
                'z$' => ['type' => 'boolean'],
            ],
            'additionalProperties' => false,
        ];
        foreach (Gen::sample($compiler->compile($schema), count: 300, seed: 5) as $value) {
            Assert::true($check->accepts((object) $value, $schema, SchemaDialect::OpenApi31));
        }

        // The same holds when the free member and the patterned ones declare
        // different types, and for a name several patterns match: it answers
        // all of them at once.
        foreach ([
            [
                'type' => 'object',
                'patternProperties' => ['^p_' => ['type' => 'string', 'maxLength' => 4]],
                'additionalProperties' => ['type' => 'integer'],
            ],
            [
                'type' => 'object',
                'patternProperties' => [
                    '^both' => ['type' => 'string'],
                    'both$' => ['type' => 'string', 'maxLength' => 2],
                ],
                'additionalProperties' => false,
            ],
        ] as $case) {
            foreach (Gen::sample($compiler->compile($case), count: 200, seed: 7) as $value) {
                Assert::true($check->accepts((object) $value, $case, SchemaDialect::OpenApi31));
            }
        }
    }

    public function anUnevaluatedKeywordClosesAnAllOfBranchItCannotSee(): void
    {
        $compiler = new SchemaArbitraryCompiler();
        $check = new SchemaCheck();

        // `unevaluatedProperties` beside `allOf` closes the object: the merge
        // has to carry it as a branch of its own, since a member no declared
        // property answers is what it forbids.
        $object = [
            'allOf' => [
                ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id']],
            ],
            'unevaluatedProperties' => false,
        ];
        foreach (Gen::sample($compiler->compile($object), count: 40, seed: 181) as $value) {
            Assert::same(array_keys((array) $value), ['id']);
            Assert::true($check->accepts((object) $value, $object, SchemaDialect::OpenApi31));
        }

        $array = [
            'allOf' => [
                ['type' => 'array', 'prefixItems' => [['type' => 'integer']], 'minItems' => 1],
            ],
            'unevaluatedItems' => false,
        ];
        foreach (Gen::sample($compiler->compile($array), count: 40, seed: 181) as $value) {
            Assert::same($value, [$value[0]]);
            Assert::true($check->accepts($value, $array, SchemaDialect::OpenApi31));
        }

        // Without the keyword the same object admits an undeclared member, so
        // the two runs differ in the closure alone and not in anything the
        // merge decided.
        $open = [
            'allOf' => [
                ['type' => 'object', 'properties' => ['id' => ['type' => 'integer']], 'minProperties' => 2],
            ],
        ];
        $extras = 0;
        foreach (Gen::sample($compiler->compile($open), count: 60, seed: 181) as $value) {
            $extras += count($value) - 1;
        }
        Assert::true($extras > 0, 'a closed object was generated as an open one');

        // A sibling of `allOf` joins the conjunction, so the closure sees the
        // members it declares as evaluated (#153).
        $sibling = ['allOf' => [['type' => 'object']], 'properties' => ['id' => ['type' => 'integer']], 'required' => ['id'], 'unevaluatedProperties' => false, 'description' => 'annotated'];
        foreach (Gen::sample($compiler->compile($sibling), count: 40, seed: 181) as $value) {
            Assert::same(array_keys((array) $value), ['id']);
            Assert::true($check->accepts((object) $value, $sibling, SchemaDialect::OpenApi31));
        }

        // A branch that closes the object on its own is refused too — the
        // merge would have to decide which of the two closures wins.
        Expect::exception(UnsupportedGeneration::class)
            ->withMessage('Unsupported OpenAPI schema generation: unevaluated keywords inside allOf branches are outside the constructive subset');
        $compiler->compile(['allOf' => [['unevaluatedProperties' => false]], 'unevaluatedProperties' => false]);
    }

    public function anAllOfCannotMoveItemsAcrossASiblingTuple(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        // Two branches disagreeing about where the tuple ends cannot be
        // merged into one array: the head of one is not the head of the other.
        Expect::exception(UnsupportedGeneration::class)
            ->withMessage('Unsupported OpenAPI schema generation: allOf items cannot be moved across sibling prefixItems');
        $compiler->compile([
            'allOf' => [
                ['type' => 'array', 'prefixItems' => [['type' => 'integer'], ['type' => 'string']]],
                ['items' => false],
            ],
        ]);

        // Branches that agree keep the tuple, and the merged array answers it.
        $check = new SchemaCheck();
        $schema = [
            'allOf' => [
                ['type' => 'array', 'prefixItems' => [['type' => 'integer'], ['type' => 'string']], 'minItems' => 2, 'maxItems' => 2, 'unevaluatedItems' => false],
            ],
        ];
        foreach (Gen::sample($compiler->compile($schema), count: 20, seed: 191) as $value) {
            Assert::same($value, [$value[0], $value[1]]);
            Assert::true($check->accepts($value, $schema, SchemaDialect::OpenApi31));
        }
    }

    public function aNotLeavesAtLeastOneValueOfTheEnumItNarrows(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        // Two of three values survive, so the filter keeps the schema and the
        // generator only ever answers with one of them.
        $narrowed = $compiler->compile(['enum' => ['x', 'y', 'z'], 'not' => ['enum' => ['x']]]);
        $values = array_unique(Gen::sample($narrowed, count: 40, seed: 193));
        sort($values);
        Assert::same($values, ['y', 'z']);

        // The `not` may list more than one value, and an enum whose values are
        // written as a map (which JSON forbids, but a hand-built schema can
        // carry) is re-indexed before the comparison.
        foreach (Gen::sample($compiler->compile(['enum' => ['x', 'y', 'z'], 'not' => ['enum' => ['x', 'y']]]), count: 40, seed: 197) as $value) {
            Assert::same($value, 'z');
        }

        // A `not` beside a `const` narrows nothing, so the constant stands.
        foreach (range(1, 10) as $seed) {
            Assert::same($compiler->compile(['const' => 'x', 'not' => ['const' => 'y']])->generate(new Random($seed))->value, 'x');
        }

        // A `not` that forbids a type the source does not declare at all
        // changes nothing, and the values keep their declared type.
        foreach (Gen::sample($compiler->compile(['type' => 'integer', 'not' => ['type' => 'boolean']]), count: 20, seed: 199) as $value) {
            Assert::true(is_int($value));
        }
    }

    public function everyRefusalMessageIsTheOneTheCallerIsShown(): void
    {
        $compiler = new SchemaArbitraryCompiler();

        // `propertyNames` is a filter on the names an object may carry, and a
        // declared one it filters out is refused rather than silently dropped.
        Expect::exception(UnsupportedGeneration::class)
            ->withMessage('Unsupported OpenAPI schema generation: propertyNames excludes a declared property');
        $compiler->compile([
            'type' => 'object',
            'properties' => ['id' => ['type' => 'integer'], 'Tag' => ['type' => 'string']],
            'propertyNames' => ['pattern' => '^[a-z]+$'],
        ]);
    }

    public function aDependentBudgetOverflowIsRefusedByName(): void
    {
        // The enumeration has a budget, and a document past it is told so
        // rather than generating an exponential number of combinations.
        Expect::exception(UnsupportedGeneration::class)
            ->withMessage('Unsupported OpenAPI schema generation: dependent keywords exceed the eight-trigger generation budget');
        (new SchemaArbitraryCompiler())->compile([
            'type' => 'object',
            'properties' => array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i'], ['type' => 'string']),
            'dependentRequired' => array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i'], []),
        ]);
    }

    public function aForeignDirectionMemberUnderADependentKeywordIsRefusedByName(): void
    {
        // A dependent keyword beside a property the other direction owns has
        // no constructible answer: the member is never sent, and the trigger
        // it keys on can therefore never be there.
        Expect::exception(UnsupportedGeneration::class)
            ->withMessage('Unsupported OpenAPI schema generation: dependent keywords with foreign-direction properties are outside the constructive subset');
        (new SchemaArbitraryCompiler(direction: SchemaDirection::Request))->compile([
            'type' => 'object',
            'properties' => [
                'kind' => ['type' => 'string'],
                'detail' => ['type' => 'string', 'readOnly' => true],
            ],
            'dependentSchemas' => ['kind' => ['required' => ['detail']]],
        ]);
    }

    /**
     * Each half of a guard chain is a refusal the caller can hit on its own,
     * so each is provoked on its own: a chain tested only through one of its
     * branches cannot tell the branches apart.
     *
     * @param array<string, mixed> $schema
     */
    #[DataProvider('refusedShapes')]
    public function aRefusedShapeIsRefusedWhateverElseItCarries(array $schema, string $refusal): void
    {
        Expect::exception(UnsupportedGeneration::class)
            ->withMessage('Unsupported OpenAPI schema generation: ' . $refusal);
        (new SchemaArbitraryCompiler())->compile($schema);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refusedShapes(): iterable
    {
        // An unevaluated keyword beside a conditional or a union is outside
        // the constructive subset — one refusal, six ways to ask for it.
        foreach (['unevaluatedProperties' => ['type' => 'object'], 'unevaluatedItems' => ['type' => 'array']] as $keyword => $subschema) {
            foreach (['if' => true, 'anyOf' => [[]], 'oneOf' => [[]]] as $applicator => $value) {
                yield $keyword . ' beside ' . $applicator => [
                    ['type' => $keyword === 'unevaluatedItems' ? 'array' : 'object'] + [$keyword => $subschema, $applicator => $value],
                    'unevaluated keywords with conditional or union applicators are outside the constructive subset',
                ];
            }
        }

        // A dependent keyword needs a plain object: each of the six ways of
        // not being one is refused by the same message.
        foreach (['patternProperties' => ['^a' => ['type' => 'string']], 'if' => true, 'allOf' => [[]], 'anyOf' => [[]], 'oneOf' => [[]]] as $keyword => $value) {
            yield 'dependentRequired beside ' . $keyword => [
                ['type' => 'object', 'properties' => ['a' => ['type' => 'string']], 'dependentRequired' => ['a' => []], $keyword => $value],
                'dependent keywords require a plain object schema',
            ];
        }
        yield 'dependentRequired on a non-object' => [
            ['type' => 'string', 'dependentRequired' => ['a' => []]],
            'dependent keywords require a plain object schema',
        ];
    }

    /**
     * A schema may name no type at all and still say what it is: each of
     * these keywords answers on its own, and a document carrying one is
     * generated as the type it implies.
     *
     * @param array<string, mixed> $schema
     */
    #[DataProvider('typeInference')]
    public function aStructuralKeywordIsEnoughToSayWhatTheSchemaIs(array $schema, string $expected): void
    {
        foreach (Gen::sample((new SchemaArbitraryCompiler())->compile($schema), count: 20, seed: 179) as $value) {
            Assert::true(is_array($value));
            Assert::true($expected === 'object' ? !array_is_list($value) || $value === [] : array_is_list($value));
        }
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function typeInference(): iterable
    {
        // A dependent keyword needs its trigger declared, so the object these
        // produce is carried by `properties` and it is `dependentRequired`
        // alone that answers the question of what type the schema is.
        yield 'dependentRequired' => [[
            'properties' => ['a' => ['type' => 'integer']],
            'dependentRequired' => ['a' => []],
        ], 'object'];
        yield 'dependentSchemas' => [[
            'properties' => ['a' => ['type' => 'integer']],
            'dependentSchemas' => ['a' => ['maxProperties' => 1]],
        ], 'object'];
        yield 'unevaluatedProperties' => [['unevaluatedProperties' => true], 'object'];
        yield 'properties' => [['properties' => ['id' => ['type' => 'integer']]], 'object'];
        yield 'items' => [['items' => ['type' => 'integer']], 'array'];
        yield 'prefixItems' => [['prefixItems' => [['type' => 'integer']]], 'array'];
        yield 'contains' => [['contains' => ['type' => 'integer']], 'array'];

        // Each is asked for alone: one keyword of the pair would answer just
        // as well, and the pair would then prove nothing about the other.
        yield 'dependentRequired with a declared trigger' => [[
            'properties' => ['a' => ['type' => 'integer'], 'b' => ['type' => 'integer']],
            'dependentRequired' => ['a' => ['b']],
        ], 'object'];
    }
}
