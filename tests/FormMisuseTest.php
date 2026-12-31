<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\OpenApiContract\SchemaDialect;
use Rasuvaeff\OpenApiContract\Violation;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\BodyTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\FormTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\SentBody;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\TextWitness;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeRequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Test;

/**
 * Misuses of an `application/x-www-form-urlencoded` body. The verdict on a
 * generated request is always the contract's.
 */
#[Test]
#[Covers(NegativeRequestCaseArbitrary::class)]
#[Covers(BodyTargets::class)]
#[Covers(FormTargets::class)]
#[Covers(SentBody::class)]
#[Covers(TextWitness::class)]
final class FormMisuseTest
{
    private const string FORM = 'application/x-www-form-urlencoded';

    private const array MEMBERS = [
        'k' => ['type' => 'string', 'enum' => ['a', 'b']],
        'c' => ['type' => 'string', 'const' => 'x'],
        'n' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 5],
        's' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 4],
        'd' => ['type' => 'string', 'format' => 'date'],
        'p' => ['type' => 'string', 'pattern' => '^[a-z]+$'],
        'l' => ['type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 3]],
        'o' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['z' => ['type' => 'string', 'maxLength' => 3]]],
    ];

    private const array VALUES = ['body-type', 'body-enum', 'body-const', 'body-boundary', 'body-length', 'body-format', 'body-pattern'];

    /** @param list<string> $kinds */
    #[DataProvider('formProvider')]
    public function everyMisuseIsRejectedInTheBody(array $definition, bool $required, array $kinds): void
    {
        $contract = $this->contract([self::FORM => $definition], $required);
        $operation = $contract->operation('f.post');
        $categories = (new NegativeRequestCaseArbitrary())->categoriesForOperation($operation);

        Assert::same(array_keys($categories), $kinds);
        foreach ($categories as $kind => $category) {
            for ($seed = 1; $seed <= 15; ++$seed) {
                $case = $category->generate(new Random($seed))->value;

                Assert::same($case['misuse']['location'], 'body');
                // A member the form does not declare is reported at the form.
                Assert::same($this->violations($contract, $operation, $case), [str_starts_with((string) $kind, 'body-') ? 'body $.' . $case['misuse']['name'] : 'body $']);
            }
        }
    }

    public static function formProvider(): iterable
    {
        $closed = ['type' => 'object', 'required' => ['k'], 'additionalProperties' => false, 'properties' => self::MEMBERS];
        yield 'required' => [['schema' => $closed], true, ['missing-required', 'additional-properties', ...self::VALUES]];
        yield 'optional' => [['schema' => $closed], false, ['additional-properties', ...self::VALUES]];
        yield 'open' => [['schema' => array_diff_key($closed, ['additionalProperties' => true])], false, self::VALUES];
        yield 'closed without members' => [['schema' => ['type' => 'object', 'additionalProperties' => false]], false, ['additional-properties']];
        yield 'members named by a pattern' => [
            ['schema' => ['type' => 'object', 'additionalProperties' => false, 'patternProperties' => ['^x' => ['type' => 'string']]]],
            false,
            [],
        ];
        yield 'nothing to break' => [['schema' => ['type' => 'object', 'properties' => ['s' => ['type' => 'string']]]], false, []];
        yield 'a type union' => [
            ['schema' => ['type' => 'object', 'properties' => ['u' => ['type' => ['integer', 'boolean']], 'v' => ['type' => ['integer', 'string'], 'maximum' => 3]]]],
            false,
            ['body-boundary'],
        ];
        yield 'beside a deepObject' => [
            ['schema' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer'], 'o' => self::MEMBERS['o']]], 'encoding' => ['o' => ['style' => 'deepObject', 'explode' => true]]],
            false,
            ['body-type'],
        ];
    }

    /** Only the broken member differs from a valid form, and the target moves between the members. */
    public function theMisuseIsWrittenOverOneMemberOfAValidForm(): void
    {
        $contract = $this->contract([self::FORM => ['schema' => [
            'type' => 'object',
            'required' => ['a', 'b'],
            'properties' => ['a' => ['type' => 'integer', 'maximum' => 3], 'b' => ['type' => 'integer', 'maximum' => 3], 'c' => ['type' => 'integer', 'maximum' => 3]],
        ]]], required: false);
        $category = (new NegativeRequestCaseArbitrary())->bodyBoundaryMismatchForOperation($contract->operation('f.post'));
        $names = [];
        for ($seed = 1; $seed <= 40; ++$seed) {
            $case = $category->generate(new Random($seed))->value;
            $name = $case['misuse']['name'];
            $names[$name] = true;

            Assert::same($case['misuse'], ['kind' => 'boundary', 'location' => 'body', 'name' => $name]);
            Assert::same([$case['body']['mediaType'], $case['body']['encoding'], $case['body']['value'][$name]], [self::FORM, 'form', '4']);
            foreach (array_diff_key($case['body']['value'], [$name => true]) as $value) {
                Assert::true(is_int($value) && $value <= 3);
            }
            Assert::same(array_diff(['a', 'b'], array_keys($case['body']['value'])), []);
        }
        ksort($names);
        Assert::same(array_keys($names), ['a', 'b', 'c']);
    }

    public function anUndeclaredMemberIsAddedToAValidForm(): void
    {
        $contract = $this->contract([self::FORM => ['schema' => ['type' => 'object', 'required' => ['a'], 'additionalProperties' => false, 'properties' => ['a' => ['type' => 'string', 'enum' => ['x']]]]]], required: false);
        $case = (new NegativeRequestCaseArbitrary())->additionalPropertyForOperation($contract->operation('f.post'))->generate(new Random(1))->value;

        Assert::same($case['body'], ['mediaType' => self::FORM, 'encoding' => 'form', 'value' => ['a' => 'x', '__openapi_extra_property__' => 'true']]);
        Assert::same($case['misuse'], ['kind' => 'additional-properties', 'location' => 'body', 'name' => '__openapi_extra_property__']);
    }

    /** What travels otherwise than as one pair of text is no target; the next member is. */
    public function aMemberThatIsNotOnePairOfTextIsLeftAlone(): void
    {
        $bounded = ['type' => 'integer', 'maximum' => 3];
        $operation = $this->contract([self::FORM => [
            'schema' => ['type' => 'object', 'properties' => [
                'json' => $bounded,
                'deep' => $bounded,
                '12' => $bounded,
                'secret' => ['readOnly' => true] + $bounded,
                'plain' => $bounded,
                'styled' => $bounded,
            ]],
            'encoding' => ['json' => ['contentType' => 'application/json'], 'deep' => ['style' => 'deepObject', 'explode' => true], 'styled' => ['style' => 'form', 'explode' => false]],
        ]])->operation('f.post');

        Assert::same((new BodyTargets())->bodyWitness($operation, 'boundary'), [
            'mediaType' => self::FORM,
            'targets' => [['name' => 'plain', 'invalid' => '4'], ['name' => 'styled', 'invalid' => '4']],
        ]);
    }

    /** A JSON body takes the misuses before a form does, required or not. */
    public function aJsonBodyGoesFirst(): void
    {
        $content = [
            self::FORM => ['schema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => ['f' => ['type' => 'integer']]]],
            'application/json' => ['schema' => ['type' => 'object', 'properties' => ['j' => ['type' => 'boolean']]]],
        ];
        foreach ([true, false] as $required) {
            $operation = $this->contract($content, $required)->operation('f.post');
            $categories = (new NegativeRequestCaseArbitrary())->categoriesForOperation($operation);

            Assert::null((new BodyTargets())->formBody(SentBody::of($operation)));
            Assert::false(isset($categories['additional-properties']));
            Assert::same($categories['body-type']->generate(new Random(1))->value['misuse']['name'], 'j');
        }
    }

    /** Whatever a body is, a misuse of it sends it. */
    #[DataProvider('optionalProvider')]
    public function anOptionalBodyIsSentAndRefused(array $content, array $kinds): void
    {
        $contract = $this->contract($content, required: false);
        $operation = $contract->operation('f.post');
        $negative = new NegativeRequestCaseArbitrary();
        $categories = $negative->categoriesForOperation($operation);

        Assert::same(array_keys($categories), $kinds);
        $covered = array_map(static fn(array $target): string => $target['location'], $negative->coverageForOperation($operation)['covered']);
        Assert::same(array_values(array_unique($covered)), ['body']);
        foreach ($categories as $category) {
            for ($seed = 1; $seed <= 15; ++$seed) {
                $case = $category->generate(new Random($seed))->value;

                Assert::true($case['body'] !== null);
                Assert::true($this->violations($contract, $operation, $case) !== []);
            }
        }
    }

    public static function optionalProvider(): iterable
    {
        $schema = ['type' => 'object', 'required' => ['n'], 'additionalProperties' => false, 'properties' => ['n' => ['type' => 'integer', 'minimum' => 1]]];
        yield 'json' => [['application/json' => ['schema' => $schema]], ['additional-properties', 'media-type', 'json-syntax', 'body-type', 'body-boundary']];
        yield 'json beside a form' => [['application/json' => ['schema' => $schema], self::FORM => ['schema' => $schema]], ['additional-properties', 'media-type', 'json-syntax', 'body-type', 'body-boundary']];
        yield 'multipart' => [['multipart/form-data' => ['schema' => $schema, 'encoding' => ['n' => ['contentType' => 'text/plain']]]], ['part-content-type']];
    }

    /** The media type is read without its case and parameters, past the ones before it. */
    public function theFormIsFoundByItsNormalizedMediaType(): void
    {
        $spelled = 'Application/X-WWW-Form-Urlencoded; charset=utf-8';
        $operation = $this->contract(['text/plain' => ['schema' => ['type' => 'string']], $spelled => ['schema' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer']]]]])->operation('f.post');

        Assert::same((new BodyTargets())->bodyWitness($operation, 'type')['mediaType'], $spelled);
        for ($seed = 1; $seed <= 10; ++$seed) {
            Assert::same((new NegativeRequestCaseArbitrary())->bodyTypeMismatchForOperation($operation)->generate(new Random($seed))->value['body']['mediaType'], $spelled);
        }
    }

    #[DataProvider('unreadableProvider')]
    public function aFormWithoutAnObjectSchemaHasNoTargets(mixed $definition): void
    {
        $operation = new Operation(
            key: 'f.post',
            operationId: 'f.post',
            method: 'POST',
            path: '/f',
            parameters: [],
            requestBody: ['content' => [self::FORM => $definition]],
            responses: [],
            security: [],
        );

        Assert::null((new BodyTargets())->formBody($operation));
    }

    public static function unreadableProvider(): iterable
    {
        yield 'no schema' => [[]];
        yield 'a boolean schema' => [['schema' => true]];
        yield 'an empty schema' => [['schema' => []]];
        yield 'a list' => [['schema' => [['type' => 'object']]]];
        yield 'a scalar' => [['schema' => ['type' => 'string']]];
        yield 'no definition' => ['nothing'];
    }

    public function aFormThatCannotBeGeneratedIsRefusedByName(): void
    {
        $operation = new Operation(
            key: 'f.post',
            operationId: 'f.post',
            method: 'POST',
            path: '/f',
            parameters: [],
            requestBody: ['content' => [self::FORM => ['schema' => ['type' => 'object', 'properties' => ['n' => ['type' => 'integer']]], 'encoding' => ['n' => ['explode' => 'yes']]]]],
            responses: [],
            security: [],
        );
        $message = null;

        try {
            (new NegativeRequestCaseArbitrary())->bodyTypeMismatchForOperation($operation);
        } catch (UnsupportedGeneration $refusal) {
            $message = $refusal->getMessage();
        }

        Assert::string((string) $message)->contains('f.post');
        Assert::string((string) $message)->contains('request body "' . self::FORM . '"');
    }

    /** Nothing but the obligation changes, and an operation without the need of it is itself. */
    public function theOperationKeepsEverythingElse(): void
    {
        $operation = $this->contract([self::FORM => ['schema' => ['type' => 'object']]], required: false, extra: [
            'summary' => 's',
            'description' => 'd',
            'tags' => ['t'],
            'parameters' => [['name' => 'q', 'in' => 'query', 'schema' => ['type' => 'string']]],
            'security' => [['key' => []]],
        ])->operation('f.post');
        $sent = SentBody::of($operation);
        $expected = get_object_vars($operation);
        $expected['requestBody'] = array_replace($expected['requestBody'], ['required' => true]);

        Assert::same(get_object_vars($sent), $expected);
        Assert::same(SentBody::of($sent), $sent);
        $bodyless = new Operation(key: 'g', operationId: 'g', method: 'GET', path: '/g');
        Assert::same(SentBody::of($bodyless), $bodyless);
        $webhook = new Operation(key: 'w', operationId: null, method: 'POST', path: '', requestBody: ['content' => []], dialect: SchemaDialect::OpenApi30, webhook: 'w');
        Assert::same([SentBody::of($webhook)->dialect, SentBody::of($webhook)->webhook], [SchemaDialect::OpenApi30, 'w']);
        Assert::same(SentBody::of($webhook)->requestBody, ['content' => [], 'required' => true]);
    }

    /** @param array<string, mixed> $content */
    private function contract(array $content, bool $required = true, array $extra = []): Contract
    {
        return Contract::fromArray(['openapi' => '3.1.0', 'paths' => ['/f' => ['post' => [
            'operationId' => 'f.post',
            'requestBody' => ['required' => $required, 'content' => $content],
            'responses' => ['204' => ['description' => 'ok']],
            ...$extra,
        ]]], 'servers' => [['url' => 'https://api.example.test']], 'components' => ['securitySchemes' => ['key' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Key']]]]);
    }

    /**
     * @param array<string, mixed> $case
     * @return list<string> where the violations are, each place once
     */
    private function violations(Contract $contract, Operation $operation, array $case): array
    {
        $factory = new Psr17Factory();

        return array_values(array_unique(array_map(
            static fn(Violation $violation): string => $violation->location . ' ' . $violation->instancePath,
            $contract->validateRequest((new RequestMaterializer($factory, $factory))->materialize($operation, $case))->violations,
        )));
    }
}
