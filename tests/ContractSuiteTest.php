<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\OpenApiContract\UnknownOperation;
use Rasuvaeff\OpenApiContract\ValidationResult;
use Rasuvaeff\OpenApiContract\Violation;
use Rasuvaeff\PropertyTesting\Classify;
use Rasuvaeff\PropertyTesting\OpenApi\CallableTransport;
use Rasuvaeff\PropertyTesting\OpenApi\CheckFailed;
use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;
use Rasuvaeff\PropertyTesting\OpenApi\CoverageIncomplete;
use Rasuvaeff\PropertyTesting\OpenApi\CoverageReport;
use Rasuvaeff\PropertyTesting\OpenApi\Credentials;
use Rasuvaeff\PropertyTesting\OpenApi\CredentialsProviderInterface;
use Rasuvaeff\PropertyTesting\OpenApi\CredentialsUnavailable;
use Rasuvaeff\PropertyTesting\OpenApi\DocumentExamples;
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
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\TextWitness;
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
use Rasuvaeff\PropertyTesting\OpenApi\Tests\Support\ZooContracts;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Property;
use Rasuvaeff\PropertyTesting\Random;
use Rasuvaeff\Understudy\Arg;
use Rasuvaeff\Understudy\Understudy;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

use function Rasuvaeff\Understudy\expect;
use function Rasuvaeff\Understudy\verify;

#[Test]
#[Covers(ContractSuite::class)]
#[Covers(UndeclaredMediaType::class)]
#[Covers(CaseMaps::class)]
#[Covers(CheckFailed::class)]
#[Covers(SuiteConfigurationError::class)]
#[Covers(NegativeRequestCaseArbitrary::class)]
#[Covers(BodyTargets::class)]
#[Covers(CallableTransport::class)]
#[Covers(CaseShape::class)]
#[Covers(CompositionArbitraries::class)]
#[Covers(ConstructibleCategories::class)]
#[Covers(ContainerArbitraries::class)]
#[Covers(CorpusFromEnv::class)]
#[Covers(CoverageIncomplete::class)]
#[Covers(CoverageReport::class)]
#[Covers(Credentials::class)]
#[Covers(CredentialsUnavailable::class)]
#[Covers(Definitions::class)]
#[Covers(DirectionalSchemas::class)]
#[Covers(DocumentExamples::class)]
#[Covers(FormatRefusal::class)]
#[Covers(InvalidCase::class)]
#[Covers(JsonBodyEncoder::class)]
#[Covers(JsonBodyWitness::class)]
#[Covers(LazyPhpRedisCorpusClient::class)]
#[Covers(MediaType::class)]
#[Covers(MultipartParser::class)]
#[Covers(NegativeResponseCaseArbitrary::class)]
#[Covers(OpenApiOperations::class)]
#[Covers(OperationCoverage::class)]
#[Covers(OperationProperty::class)]
#[Covers(OperationPropertyFailed::class)]
#[Covers(ParameterSchemas::class)]
#[Covers(ParameterSerializer::class)]
#[Covers(ParameterTargets::class)]
#[Covers(TextWitness::class)]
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
#[Covers(ScalarArbitraries::class)]
#[Covers(SchemaArbitraryCompiler::class)]
#[Covers(SchemaFacts::class)]
#[Covers(SchemaProbe::class)]
#[Covers(SchemaShape::class)]
#[Covers(SecurityRequirement::class)]
#[Covers(SecuritySelector::class)]
#[Covers(Unproducible::class)]
#[Covers(UnsupportedGeneration::class)]
#[Covers(WireValue::class)]
#[Covers(WitnessCheck::class)]
final class ContractSuiteTest
{
    public function defaultSelectionIsEmpty(): void
    {
        Assert::same($this->suite()->operationKeys(), []);
    }

    public function operationsValidatesUnknownKeys(): void
    {
        Expect::exception(UnknownOperation::class)->withMessage('Operation "pets.rename" is not present in the OpenAPI document; the key is the operationId, available: pets.list, pets.create, pets.get, secure.get');

        $this->suite()->operations(['pets.rename']);
    }

    public function allSafeOperationsSelectsOnlyGetAndHead(): void
    {
        Assert::same($this->suite()->allSafeOperations()->operationKeys(), ['pets.list', 'pets.get', 'secure.get']);
    }

    public function excludeRemovesAnOperationFromTheSelection(): void
    {
        $suite = $this->suite()->allSafeOperations()->exclude(['pets.list', 'secure.get']);

        Assert::same($suite->operationKeys(), ['pets.get']);
    }

    public function fluentConfigurationDoesNotMutateTheOriginalSuite(): void
    {
        $original = $this->suite();
        $selected = $original->operations(['pets.get']);
        Assert::same($selected->operationKeys(), ['pets.get']);
        Assert::same($original->operationKeys(), []);

        $safe = $original->allSafeOperations();
        Assert::same($safe->operationKeys(), ['pets.list', 'pets.get', 'secure.get']);
        Assert::same($original->operationKeys(), []);

        $excluded = $selected->exclude(['pets.get']);
        Assert::same($excluded->operationKeys(), []);
        Assert::same($selected->operationKeys(), ['pets.get']);

        $unsafeBase = $this->suite()->operations(['pets.create']);
        $unsafe = $unsafeBase->allowUnsafeOperations();
        Assert::same($unsafe->operationKeys(), ['pets.create']);
        Expect::exception(SuiteConfigurationError::class);
        $unsafeBase->operationKeys();
    }

    public function rejectionPolicyConfigurationDoesNotMutateTheOriginalSuite(): void
    {
        $original = $this->suite()->operations(['pets.get'])->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(200)));
        $provider = Understudy::for(CredentialsProviderInterface::class);
        $withCredentials = $original->credentials($provider);
        $configured = $withCredentials->rejectionPolicy(RejectionPolicy::rejectWith('4XX'));
        $case = $original->negativeCases('pets.get')->generate(new Random(73))->value;

        $original->checkNegative('pets.get', $case);
        $withCredentials->checkNegative('pets.get', $case);
        Expect::exception(CheckFailed::class);
        $configured->checkNegative('pets.get', $case);
    }

    public function transportConfigurationDoesNotMutateTheOriginalSuite(): void
    {
        $original = $this->suite()->operations(['pets.get']);
        $configured = $original->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(204)));
        $case = $configured->validCases('pets.get')->generate(new Random(79))->value;

        $configured->checkValid('pets.get', $case);
        Expect::exception(SuiteConfigurationError::class);
        $original->checkValid('pets.get', $case);
    }

    public function credentialsConfigurationDoesNotMutateTheOriginalSuite(): void
    {
        $original = $this->suite()->operations(['secure.get']);
        $provider = Understudy::for(CredentialsProviderInterface::class);
        expect(fn() => $provider->provide(Arg::any()))->returns(new Credentials(headers: ['X-Api-Key' => ['token']]));
        $configured = $original->credentials($provider)->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(204)));
        $case = $configured->validCases('secure.get')->generate(new Random(83))->value;

        try {
            $original->checkValid('secure.get', $case);
            Assert::true(actual: false);
        } catch (CredentialsUnavailable) {
            Assert::true(actual: true);
        }

        $configured->checkValid('secure.get', $case);
    }

    public function checkFailedRendersEveryViolationAndKeepsTheStructuredResult(): void
    {
        $result = new ValidationResult([
            new Violation(code: 'request.invalid', operation: 'pets.get', location: 'query', instancePath: 'q', specPointer: '/paths/pets', expected: 'string', actual: 1, message: 'bad query'),
            new Violation(code: 'response.body.schema', operation: 'pets.get', location: 'body', instancePath: '/name', specPointer: '/components/schemas/Pet', expected: ['type' => 'string'], actual: null, message: 'bad body'),
        ]);

        $exchange = CheckFailed::exchangeViolations('pets.get', $result);
        $request = CheckFailed::invalidGeneratedRequest('pets.get', $result);

        Assert::same($exchange->result, $result);
        Assert::same($request->result, $result);
        Assert::same($exchange->getMessage(), implode("\n", [
            'Exchange for operation "pets.get" violates the contract',
            'OpenAPI contract validation failed with 2 violation(s)',
            '1. code: "request.invalid"',
            '   operation: "pets.get"',
            '   location: "query"',
            '   instancePath: "q"',
            '   specPointer: "/paths/pets"',
            '   expected: "string"',
            '   actual: 1',
            '   message: "bad query"',
            '2. code: "response.body.schema"',
            '   operation: "pets.get"',
            '   location: "body"',
            '   instancePath: "/name"',
            '   specPointer: "/components/schemas/Pet"',
            '   expected: {"type":"string"}',
            '   actual: null',   // a body member renders its actual since openapi-contract 0.15; wholesale redaction stays for a whole-body violation at "$" and a cookie
            '   message: "bad body"',
        ]));
        Assert::same(strtok($request->getMessage(), "\n"), 'Generated request for operation "pets.get" is invalid before transport');
        Assert::string($request->getMessage())->contains('2. code: "response.body.schema"');
        Assert::same(CheckFailed::serverError('pets.get', 503)->result, null);
        Assert::same(CheckFailed::exchangeViolations('pets.get', new ValidationResult())->getMessage(), 'Exchange for operation "pets.get" violates the contract');
    }

    public function unsafeSelectionFailsClosedWithoutTheGate(): void
    {
        $suite = $this->suite()->operations(['pets.create']);

        Expect::exception(SuiteConfigurationError::class);
        $suite->operationKeys();
    }

    public function allowUnsafeOperationsAdmitsAnExplicitUnsafeOperation(): void
    {
        $suite = $this->suite()->operations(['pets.create'])->allowUnsafeOperations();

        Assert::same($suite->operationKeys(), ['pets.create']);
    }

    public function checkValidRunsTheExchangeThroughTheTransport(): void
    {
        $calls = 0;
        $suite = $this->suite()->operations(['pets.get'])->transport(new CallableTransport(static function (RequestInterface $request) use (&$calls): ResponseInterface {
            ++$calls;

            return new Response(204);
        }));
        $case = $suite->validCases('pets.get')->generate(new Random(5))->value;

        $suite->checkValid('pets.get', $case);

        Assert::same($calls, 1);
    }

    public function checkValidRejectsAServerErrorResponse(): void
    {
        $suite = $this->suite()->operations(['pets.get'])->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(500)));
        $case = $suite->validCases('pets.get')->generate(new Random(7))->value;

        Expect::exception(CheckFailed::class);
        $suite->checkValid('pets.get', $case);
    }

    public function checkValidRejectsExactlyStatus500(): void
    {
        $suite = $this->suite()->operations(['pets.get'])
            ->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(500)));
        $case = $suite->validCases('pets.get')->generate(new Random(71))->value;

        try {
            $suite->checkValid('pets.get', $case);
            Assert::true(actual: false);
        } catch (CheckFailed $exception) {
            Assert::same($exception->getMessage(), 'Operation "pets.get" responded with server error status 500');
        }
    }

    public function checkValidRejectsANonConformingResponse(): void
    {
        $suite = $this->suite()->operations(['pets.get'])->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(418)));
        $case = $suite->validCases('pets.get')->generate(new Random(11))->value;

        Expect::exception(CheckFailed::class);
        $suite->checkValid('pets.get', $case);
    }

    public function checkValidRequiresATransport(): void
    {
        $suite = $this->suite()->operations(['pets.get']);
        $case = $suite->validCases('pets.get')->generate(new Random(13))->value;

        Expect::exception(SuiteConfigurationError::class);
        $suite->checkValid('pets.get', $case);
    }

    public function checkValidRejectsAMisuseCase(): void
    {
        $suite = $this->suite()->operations(['pets.get']);
        $case = $suite->validCases('pets.get')->generate(new Random(17))->value;
        $case['misuse'] = ['kind' => 'type', 'location' => 'path', 'name' => 'id'];

        Expect::exception(\InvalidArgumentException::class);
        $suite->checkValid('pets.get', $case);
    }

    public function checkValidRejectsAnUnselectedOperation(): void
    {
        $suite = $this->suite()->operations(['pets.list']);

        Expect::exception(SuiteConfigurationError::class);
        $suite->checkValid('pets.get', [
            'operationKey' => 'pets.get',
            'path' => [],
            'query' => [],
            'headers' => [],
            'cookies' => [],
            'body' => null,
            'misuse' => null,
        ]);
    }

    public function checkNegativeAcceptsARejectionWithoutServerError(): void
    {
        $calls = 0;
        $suite = $this->suite()->operations(['pets.get'])->transport(new CallableTransport(static function (RequestInterface $request) use (&$calls): ResponseInterface {
            ++$calls;

            return new Response(400);
        }));
        $case = $suite->negativeCases('pets.get')->generate(new Random(19))->value;

        $suite->checkNegative('pets.get', $case);

        Assert::same($calls, 1);
    }

    public function checkNegativeRejectsAServerErrorResponse(): void
    {
        $suite = $this->suite()->operations(['pets.get'])->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(500)));
        $case = $suite->negativeCases('pets.get')->generate(new Random(23))->value;

        Expect::exception(CheckFailed::class);
        $suite->checkNegative('pets.get', $case);
    }

    public function checkNegativeRequiresMisuseMetadata(): void
    {
        $suite = $this->suite()->operations(['pets.get']);
        $case = $suite->validCases('pets.get')->generate(new Random(29))->value;

        Expect::exception(\InvalidArgumentException::class);
        $suite->checkNegative('pets.get', $case);
    }

    public function checkNegativeRejectsAnUnexpectedlyValidCase(): void
    {
        $suite = $this->suite()->operations(['pets.get']);
        $case = $suite->validCases('pets.get')->generate(new Random(31))->value;
        $case['misuse'] = ['kind' => 'type', 'location' => 'path', 'name' => 'id'];

        Expect::exception(CheckFailed::class);
        $suite->checkNegative('pets.get', $case);
    }

    public function rejectionPolicyAcceptsAConformingRejection(): void
    {
        $calls = 0;
        $suite = $this->suite()->operations(['pets.get'])
            ->rejectionPolicy(RejectionPolicy::rejectWith('4XX'))
            ->transport(new CallableTransport(static function (RequestInterface $request) use (&$calls): ResponseInterface {
                ++$calls;

                return new Response(422);
            }));
        $case = $suite->negativeCases('pets.get')->generate(new Random(47))->value;

        $suite->checkNegative('pets.get', $case);

        Assert::same($calls, 1);
    }

    public function rejectionPolicyRejectsAnAcceptedInvalidRequest(): void
    {
        $suite = $this->suite()->operations(['pets.get'])
            ->rejectionPolicy(RejectionPolicy::rejectWith('4XX'))
            ->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(200)));
        $case = $suite->negativeCases('pets.get')->generate(new Random(53))->value;

        Expect::exception(CheckFailed::class);
        $suite->checkNegative('pets.get', $case);
    }

    public function reproduceRendersACurlWithoutCredentials(): void
    {
        $provider = Understudy::for(CredentialsProviderInterface::class);
        $suite = $this->suite()->operations(['secure.get'])->credentials($provider);
        $case = $suite->validCases('secure.get')->generate(new Random(59))->value;

        $curl = $suite->reproduce('secure.get', $case);

        Assert::string($curl)->contains("curl -X GET '/secure'");
        Assert::false(str_contains($curl, 'X-Api-Key'));
        verify(fn() => $provider->provide(Arg::any()), never: true);
    }

    public function negativeCasesFailClosedWithoutAConstructibleCategory(): void
    {
        $suite = $this->suite()->operations(['pets.list']);

        Expect::exception(UnsupportedGeneration::class);
        $suite->negativeCases('pets.list');
    }

    public function negativeCasesCombineConstructibleCategories(): void
    {
        $suite = $this->suite()->operations(['pets.get']);
        $kinds = [];
        // The only required component is the path parameter, which cannot be
        // omitted into invalidity (#118): two categories remain.
        foreach (range(1, 24) as $seed) {
            $case = $suite->negativeCases('pets.get')->generate(new Random($seed))->value;

            Assert::true(in_array($case['misuse']['kind'], ['type', 'boundary'], strict: true));
            $kinds[$case['misuse']['kind']] = true;
        }

        Assert::true(count($kinds) > 1);
    }

    /**
     * The weighted union offers the part-content-type category, and the case
     * it draws is rejected the way every other negative case is. Registration
     * is what puts a fail-open keyword in front of a transport instead of only
     * in front of the validator: without it the suite is silent about
     * `encoding.contentType` even where the document declares one.
     */
    /**
     * The weighted union offers every body value category for a body that
     * declares one constrained property per category, and each case it draws
     * is rejected the way every other negative case is (#94).
     */
    public function negativeCasesOfferTheBodyValueCategories(): void
    {
        $suite = ZooContracts::suiteFor('profiles.create');
        $cases = $suite->negativeCases('profiles.create');
        $seen = [];
        foreach (range(1, 200) as $seed) {
            $case = $cases->generate(new Random($seed))->value;
            if ($case['misuse']['location'] === 'body') {
                $seen[$case['misuse']['kind']] ??= $case;
            }
        }

        foreach (['type', 'enum', 'const', 'boundary', 'length', 'format', 'pattern'] as $kind) {
            Assert::true(isset($seen[$kind]), 'kind "' . $kind . '" was never drawn');
            $suite->checkNegative('profiles.create', $seen[$kind]);
        }
    }

    public function negativeCasesOfferThePartContentTypeCategory(): void
    {
        $suite = ZooContracts::suiteFor('encoded.create');
        $seen = null;
        foreach (range(1, 40) as $seed) {
            $case = $suite->negativeCases('encoded.create')->generate(new Random($seed))->value;
            if ($case['misuse']['kind'] === 'part-content-type') {
                $seen = $case;
                break;
            }
        }

        Assert::true($seen !== null);
        $suite->checkNegative('encoded.create', $seen ?? []);
    }

    public function credentialsAreAppliedToTheMaterializedRequest(): void
    {
        $provider = Understudy::for(CredentialsProviderInterface::class);
        expect(fn() => $provider->provide(Arg::any()))->returns(new Credentials(headers: ['X-Api-Key' => ['secret-token']]));
        $calls = 0;
        $suite = $this->suite()
            ->operations(['secure.get'])
            ->credentials($provider)
            ->transport(new CallableTransport(static function (RequestInterface $request) use (&$calls): ResponseInterface {
                ++$calls;
                Assert::same($request->getHeaderLine('X-Api-Key'), 'secret-token');

                return new Response(204);
            }));
        $case = $suite->validCases('secure.get')->generate(new Random(37))->value;

        $suite->checkValid('secure.get', $case);

        Assert::same($calls, 1);
    }

    public function securedOperationWithoutAProviderFailsClosed(): void
    {
        $suite = $this->suite()->operations(['secure.get'])->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(204)));
        $case = $suite->validCases('secure.get')->generate(new Random(43))->value;

        Expect::exception(CredentialsUnavailable::class);
        $suite->checkValid('secure.get', $case);
    }

    public function recordsExercisedOperationsAndObservedStatusesIntoTheCoverageRecord(): void
    {
        $coverage = new OperationCoverage();
        $suite = $this->suite()
            ->operations(['pets.list', 'pets.get', 'secure.get'])
            ->coverage($coverage)
            ->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface
                => $request->getUri()->getPath() === '/pets' ? new Response(204) : new Response(400)));

        $suite->checkValid('pets.list', $suite->validCases('pets.list')->generate(new Random(1))->value);
        $suite->checkValid('pets.list', $suite->validCases('pets.list')->generate(new Random(2))->value);
        $suite->checkNegative('pets.get', $suite->negativeCases('pets.get')->generate(new Random(3))->value);

        $report = $suite->coverageReport();
        Assert::same($report->selected, ['pets.list', 'pets.get', 'secure.get']);
        Assert::same($report->covered, ['pets.list', 'pets.get']);
        Assert::same($report->uncovered, ['secure.get']);
        Assert::same($report->statuses, ['pets.list' => [204 => 2], 'pets.get' => [400 => 1]]);
    }

    public function recordsAServerErrorAsAnExercisedOperation(): void
    {
        $coverage = new OperationCoverage();
        $suite = $this->suite()
            ->operations(['pets.get'])
            ->coverage($coverage)
            ->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(503)));

        try {
            $suite->checkValid('pets.get', $suite->validCases('pets.get')->generate(new Random(5))->value);
            Assert::true(actual: false, message: 'Expected CheckFailed');
        } catch (CheckFailed) {
        }

        Assert::same($suite->coverageReport()->statuses, ['pets.get' => [503 => 1]]);
    }

    public function derivedSuitesShareTheCoverageRecordAndReportTheirOwnSelection(): void
    {
        $coverage = new OperationCoverage();
        $base = $this->suite()
            ->allSafeOperations()
            ->coverage($coverage)
            ->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(204)));
        $narrow = $base->exclude(['secure.get']);

        $narrow->checkValid('pets.list', $narrow->validCases('pets.list')->generate(new Random(7))->value);

        Assert::same($narrow->coverageReport()->uncovered, ['pets.get']);
        Assert::same($base->coverageReport()->uncovered, ['pets.get', 'secure.get']);
        Assert::same($coverage->exercised(), ['pets.list']);
    }

    public function coverageConfigurationDoesNotMutateTheOriginalSuite(): void
    {
        $original = $this->suite()->operations(['pets.get']);
        $configured = $original->coverage(new OperationCoverage());

        Assert::same($configured->coverageReport()->uncovered, ['pets.get']);
        Expect::exception(SuiteConfigurationError::class);
        $original->coverageReport();
    }

    public function coverageReportRequiresAConfiguredRecord(): void
    {
        Expect::exception(SuiteConfigurationError::class);

        $this->suite()->operations(['pets.get'])->coverageReport();
    }

    public function checksRunWithoutACoverageRecord(): void
    {
        $suite = $this->suite()
            ->operations(['pets.get'])
            ->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(204)));

        $suite->checkValid('pets.get', $suite->validCases('pets.get')->generate(new Random(11))->value);

        Assert::true(actual: true);
    }

    /**
     * The coverage listing is computed from the document, not sampled: it
     * says which `(kind, location, name)` the negative phase can reach and
     * why it reaches nothing where it cannot. A green suite looks identical
     * whether a category is generating or was never constructed, which is
     * what made two hand-written negative tests deletable on a false premise
     * (#101).
     */
    public function negativeCoverageListsWhatThePhaseReaches(): void
    {
        $factory = new Psr17Factory();
        $coverage = ContractSuite::fromContract(ZooContracts::contract(), $factory, $factory)->operations(['verified.get'])->negativeCoverage();

        Assert::same(array_keys($coverage), ['verified.get']);
        Assert::same($coverage['verified.get']['covered'], [
            ['kind' => 'missing-required', 'location' => 'query', 'name' => 'email'],
            ['kind' => 'missing-required', 'location' => 'query', 'name' => 'grade'],
            ['kind' => 'enum', 'location' => 'query', 'name' => 'grade'],
            ['kind' => 'format', 'location' => 'query', 'name' => 'email'],
        ]);

        // Nothing was drawn to learn that, and the categories the operation
        // does not admit each carry the refusal that explains them.
        $skipped = [];
        foreach ($coverage['verified.get']['skipped'] as $entry) {
            $skipped[] = $entry['side'] . ':' . $entry['kind'];
        }

        // A kind names one category over the parameters and another over the
        // body, so the side is part of the identity: `format` is reached over
        // the parameters here and unreachable over a body this operation does
        // not declare.
        Assert::true(in_array('parameter:boundary', $skipped, strict: true));
        Assert::false(in_array('parameter:format', $skipped, strict: true));
        Assert::true(in_array('body:format', $skipped, strict: true));
    }

    /**
     * An operation that admits no misuse at all reports an empty `covered`
     * rather than raising — a document owner asking what is covered is asking
     * precisely about that case.
     */
    public function generationCoverageNamesTheRefusalOfEveryUnsupportedOperation(): void
    {
        $factory = new Psr17Factory();
        $contract = Contract::fromArray(['openapi' => '3.1.0', 'paths' => [
            '/ok' => ['get' => ['operationId' => 'ok', 'responses' => ['204' => []]]],
            '/no' => ['get' => [
                'operationId' => 'no',
                'parameters' => [['name' => 'n', 'in' => 'query', 'schema' => ['type' => 'string', 'minLength' => 3, 'maxLength' => 2]]],
                'responses' => ['204' => []],
            ]],
        ]]);

        $coverage = ContractSuite::fromContract($contract, $factory, $factory)->operations(['ok', 'no'])->generationCoverage();

        Assert::same($coverage, [
            'ok' => ['supported' => true, 'reason' => null],
            'no' => ['supported' => false, 'reason' => 'Unsupported OpenAPI schema generation for operation "no", query parameter "n": minLength exceeds maxLength or the generation budget'],
        ]);
    }

    public function generationCoverageCoversOnlyTheSelection(): void
    {
        Assert::same($this->suite()->operations(['pets.list'])->generationCoverage(), ['pets.list' => ['supported' => true, 'reason' => null]]);
    }

    public function everyZooOperationIsSupported(): void
    {
        foreach ([ZooContracts::suite(), ZooContracts::legacySuite(), ZooContracts::modernSuite()] as $suite) {
            Assert::same(array_filter($suite->generationCoverage(), static fn(array $operation): bool => !$operation['supported']), []);
        }
    }

    public function negativeCoverageIsEmptyForAnOperationWithNoMisuse(): void
    {
        $factory = new Psr17Factory();
        $coverage = ContractSuite::fromContract(ZooContracts::contract(), $factory, $factory)->operations(['health.get'])->negativeCoverage();

        Assert::same($coverage['health.get']['covered'], []);
        Assert::same($coverage['health.get']['skipped'][0]['kind'], 'missing-required');
        Assert::string($coverage['health.get']['skipped'][0]['reason'])->contains('no required request component whose absence is observable to invalidate');
    }

    /**
     * A format this package holds no witness for is named in the reason, so
     * the constraint going untested is visible rather than silent (#103).
     */
    public function negativeCoverageNamesAnUnsupportedFormat(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'info' => ['title' => 'Hosts', 'version' => '1.0.0'],
            'paths' => ['/hosts' => ['get' => [
                'operationId' => 'hosts.get',
                'parameters' => [['name' => 'host', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'format' => 'iri']]],
                'responses' => ['204' => ['description' => 'ok']],
            ]]],
        ]);
        $factory = new Psr17Factory();
        $coverage = ContractSuite::fromContract($contract, $factory, $factory)->operations(['hosts.get'])->negativeCoverage();

        $format = array_values(array_filter($coverage['hosts.get']['skipped'], static fn(array $entry): bool => $entry['kind'] === 'format' && $entry['side'] === 'parameter'));

        Assert::same(count($format), 1);
        Assert::string($format[0]['reason'])->contains('no witness is held for format "iri"');
    }

    /**
     * An operation declared and not listed is checked by nothing here, and the
     * corpus recorded for the contract holds its description and no request.
     */
    public function everyZooOperationIsDrawnOrRefused(): void
    {
        $declared = [];
        foreach ([ZooContracts::contract(), ZooContracts::legacy(), ZooContracts::modern()] as $contract) {
            foreach ($contract->operations() as $operation) {
                $declared[] = $operation->key;
            }
        }
        $listed = [...ZooContracts::VALID_OPERATIONS, ...ZooContracts::REFUSED_OPERATIONS];
        sort($declared);
        sort($listed);

        Assert::same($declared, $listed);
    }

    /**
     * The zoo: every schema feature the valid phase has to get right runs
     * end to end — materialize, validate before transport, transport, validate
     * the exchange — with the contract as the oracle.
     *
     * @param array{key: string, case: array<string, mixed>} $tagged
     */
    // The Classify::cover gates below are absolute fractions of a mixed
    // population: each names a condition only one of the zoo's operations can
    // satisfy, so every operation added to the zoo dilutes all of them. With
    // 19 operations one of them is drawn about 1/19 of the time, and a
    // condition holding on half of those draws tops out near 2.6% — a gate at
    // 1.0% then sits only three standard deviations under its own mean, which
    // is a flake per few hundred runs, and that is how "history present"
    // landed on 4/450 once. Raising `runs` does not fix it: the threshold
    // scales with the run count too, so the ratio stays put and only the
    // spread narrows. Setting each threshold at roughly a third of what the
    // dilution allows does fix it, and still fails loudly on the thing the
    // gate is for — a branch reached zero times. The run count follows the
    // zoo too: 900 runs over 32 operations became 1100 over the 39 the zoo
    // has since #152, and the half-an-operation gates went from 0.5% to 0.4%
    // to stay as many standard deviations under their mean as they were.
    // 0.21.0 brought the zoo to 45 operations, and the runs to 1300 with it,
    // so each operation is still drawn about as often as at 1100 over 39;
    // 0.22.0 to 47 and 1400. Operations are not drawn evenly — the element
    // generator biases toward the ends of the list — and at 1400 runs the
    // half-an-operation gates at 0.4% landed on 4 and 5 cases in two local
    // runs out of five, so they are 0.2% (3 cases) now: still red on a
    // branch reached zero times, no longer red on an unlucky seed.
    // 0.25.0 brought 52 operations and 1550 runs, where 0.2% became 4 cases.
    // Over 18 seeds each half-an-operation branch was drawn 14-15 times on
    // average and 5 at the least, and one run in the suite drew 2, so those
    // gates are 0.1% (2 cases).
    // 0.28.0 brought 59 operations and 1650 runs, 0.29.0 61 and 1750, 0.30.0 62 and 1780,
    // 1.0.0 63 and 1810. The one
    // gate still at 1.0% was more than half of what an operation gets by then
    // (1.6%) and landed on 16 of 1650, so it is a third of it like the rest.
    #[Property(runs: 1810, generators: [ZooContracts::class, 'taggedCase'])]
    public function zooValidCasesPassTheBuiltInChecks(array $tagged): void
    {
        $key = $tagged['key'];
        /** @var array{operationKey: string, path: array<string, string|list<string>|array<string, string>>, query: array<string, string|list<string>|array<string, string>>, headers: array<string, string|list<string>|array<string, string>>, cookies: array<string, string|list<string>|array<string, string>>, body: null|array{boundary?: string, encoding: 'form'|'json'|'multipart'|'raw', mediaType: string, parts?: list<array{name: string, value: string, encoding: 'text'|'base64', contentType: string, headers: array<string, string>}>, value?: mixed}, misuse: null, querystring?: array{name: string, mediaType: string, encoding: 'form'|'json'|'raw', value: mixed}} $case */
        $case = $tagged['case'];
        foreach (ZooContracts::VALID_OPERATIONS as $operation) {
            Classify::when(condition: $key === $operation, label: $operation);
        }
        $suite = ZooContracts::suiteFor($key);

        $suite->checkValid($key, $case);

        if ($key === 'strings.get') {
            $key1 = $case['path']['key'];
            Assert::true(is_string($key1) && $key1 !== '' && !str_contains($key1, '/') && !str_contains($key1, '\\'));
            Classify::cover(condition: is_string($key1) && preg_match('/[^\x20-\x7e]/', $key1) === 1, label: 'non-ASCII path key', minPercent: 0.5);
            $tags = $case['path']['tag'];
            Assert::true(is_array($tags) && $tags !== []);
            foreach (is_array($tags) ? $tags : [] as $tag) {
                Assert::true(is_string($tag) && $tag !== '' && !str_contains($tag, '/') && !str_contains($tag, '\\'));
            }
        }
        if ($key === 'uploads.create') {
            $parts = $case['body']['parts'] ?? null;
            // A required array property means at least one part, and a
            // multipart entity with no parts at all is not one.
            Assert::true(is_array($parts) && $parts !== []);
        }
        if ($key === 'dual.create') {
            $mediaType = $case['body']['mediaType'] ?? null;
            Assert::true($mediaType === 'application/json' || $mediaType === 'application/x-www-form-urlencoded');
            Classify::cover(condition: $mediaType === 'application/json', label: 'dual body as json', minPercent: 0.1);
            Classify::cover(condition: $mediaType === 'application/x-www-form-urlencoded', label: 'dual body as form', minPercent: 0.1);
        }
        if ($key === 'memos.create') {
            $encoding = $case['body']['encoding'] ?? null;
            Assert::true($encoding === 'json' || $encoding === 'raw');
            Classify::cover(condition: $encoding === 'json', label: 'memo body as json', minPercent: 0.1);
            Classify::cover(condition: $encoding === 'raw', label: 'memo body as text', minPercent: 0.1);
        }
        if ($key === 'contacts.create') {
            Assert::same(preg_match('/^[A-Z]{2}-[0-9]{3}$/', (string) ($case['query']['sku'] ?? '')), 1);
        }
        if ($key === 'reports.get' || $key === 'lookups.get') {
            Assert::true(isset($case['querystring']));
        }
        if ($key === 'filters.query') {
            Classify::cover(condition: isset($case['querystring']), label: 'json querystring present', minPercent: 0.1);
            Classify::cover(condition: !isset($case['querystring']), label: 'json querystring absent', minPercent: 0.1);
        }
        if ($key === 'parties.create') {
            $value = $case['body']['value'];
            Classify::cover(condition: isset($value['contact']['email']), label: 'contact by email', minPercent: 0.1);
            // A quarter of about 29 cases: two were missed once, one is all it asks.
            Classify::cover(condition: !isset($value['contact']['email']), label: 'contact by phone', minPercent: 0.05);
            Classify::cover(condition: isset($value['role']['slug']), label: 'role by slug', minPercent: 0.1);
            Classify::cover(condition: !isset($value['role']['slug']), label: 'role by login', minPercent: 0.1);
        }
        if ($key === 'charges.list') {
            Assert::true(is_array($case['query']['filter']['owner'] ?? null));
        }
        if ($key === 'enum.get') {
            Assert::same($case['path']['mode'], 'ok');
        }
        if ($key === 'users.create') {
            $value = $case['body']['value'] ?? null;
            Assert::true(is_array($value) && !array_key_exists('id', $value));
            Assert::true(is_array($value) && is_array($value['profile']) && !array_key_exists('createdAt', $value['profile']));
            foreach (is_array($value) && is_array($value['history'] ?? null) ? $value['history'] : [] as $entry) {
                Assert::true(is_array($entry) && !array_key_exists('at', $entry));
            }
            Classify::cover(condition: is_array($value) && array_key_exists('history', $value), label: 'history present', minPercent: 0.1);
        }
        if ($key === 'search.get') {
            Assert::true(in_array($case['path']['scope'], ['all', 'mine'], strict: true));
            Assert::true($case['query']['limit'] !== 'null');
            Classify::cover(condition: array_key_exists('cursor', $case['query']), label: 'nullable cursor present', minPercent: 0.1);
            Classify::cover(condition: !array_key_exists('cursor', $case['query']), label: 'nullable cursor absent', minPercent: 0.1);
        }
    }

    /**
     * One fixed case per zoo operation runs before the random phase, so
     * every operation is exercised deterministically under any seed.
     *
     * @return iterable<string, array{array{key: string, case: array<string, mixed>}}>
     */
    public static function zooValidCasesPassTheBuiltInChecksExamples(): iterable
    {
        foreach (ZooContracts::taggedExamples() as $key => $tagged) {
            yield $key => [$tagged];
        }
    }

    /**
     * The configured policy is what `redact()` applies and what
     * `reproduce()` renders by default; the wire-level check of the
     * reproducer under a declared secret is in `OperationPropertyTest` (#124).
     */
    public function appliesTheConfiguredRedactionPolicy(): void
    {
        $suite = $this->suite()->operations(['pets.get'])->redaction(new RedactionPolicy(queryParameters: ['limit']));
        $case = ['operationKey' => 'pets.get', 'path' => ['id' => '3'], 'query' => ['limit' => '7'], 'headers' => ['Authorization' => 'Bearer x', 'X-Trace' => 't1'], 'cookies' => [], 'body' => null, 'misuse' => null];

        Assert::same($suite->redact($case), ['operationKey' => 'pets.get', 'path' => ['id' => '3'], 'query' => ['limit' => '[redacted]'], 'headers' => ['Authorization' => '[redacted]', 'X-Trace' => 't1'], 'cookies' => [], 'body' => null, 'misuse' => null]);
        Assert::same($this->suite()->operations(['pets.get'])->redact($case)['query'], ['limit' => '7']);
        Assert::same($suite->reproduce('pets.get', $case), "curl -X GET '/pets/3'");
    }

    /**
     * The configured policy is what `reproduce()` renders by default, an
     * explicit one wins for that call, and no policy at all leaves the
     * default header set only (#124).
     */
    public function reproduceRendersThroughTheConfiguredPolicyUnlessOneIsGiven(): void
    {
        $factory = new Psr17Factory();
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/pets' => ['get' => [
                'operationId' => 'pets.list',
                'parameters' => [
                    ['name' => 'limit', 'in' => 'query', 'schema' => ['type' => 'integer']],
                    ['name' => 'X-Api-Key', 'in' => 'header', 'schema' => ['type' => 'string']],
                ],
                'responses' => ['204' => []],
            ]]],
        ]);
        $case = ['operationKey' => 'pets.list', 'path' => [], 'query' => ['limit' => '7'], 'headers' => ['X-Api-Key' => 'sk-live'], 'cookies' => [], 'body' => null, 'misuse' => null];
        $bare = ContractSuite::fromContract($contract, $factory, $factory)->operations(['pets.list']);
        $configured = $bare->redaction(new RedactionPolicy(headers: ['X-Api-Key'], queryParameters: ['limit']));

        Assert::same($bare->reproduce('pets.list', $case), "curl -X GET '/pets?limit=7' -H 'X-Api-Key: sk-live'");
        Assert::same($configured->reproduce('pets.list', $case), "curl -X GET '/pets?limit=%5Bredacted%5D' -H 'X-Api-Key: [redacted]'");
        Assert::same($configured->reproduce('pets.list', $case, new RedactionPolicy(headers: ['X-Api-Key'])), "curl -X GET '/pets?limit=7' -H 'X-Api-Key: [redacted]'");
        Assert::same($bare->reproduce('pets.list', $case, new RedactionPolicy(queryParameters: ['limit'])), "curl -X GET '/pets?limit=%5Bredacted%5D' -H 'X-Api-Key: sk-live'");
    }

    /**
     * Every entry point that takes a case checks its shape first (#128).
     */
    #[DataProvider('caseEntryPointProvider')]
    public function everyCaseEntryPointRefusesACaseWithoutMisuse(\Closure $entry): void
    {
        Expect::exception(InvalidCase::class)->withMessage('Case is missing the "misuse" key');

        $suite = $this->suite()->operations(['pets.get'])->transport(new CallableTransport(static fn(): Response => new Response(204)));
        $case = ['operationKey' => 'pets.get', 'path' => ['id' => '3'], 'query' => [], 'headers' => [], 'cookies' => [], 'body' => null];

        $entry($suite, $case);
    }

    public static function caseEntryPointProvider(): iterable
    {
        yield 'checkValid' => [static fn(ContractSuite $suite, array $case) => $suite->checkValid('pets.get', $case)];
        yield 'checkNegative' => [static fn(ContractSuite $suite, array $case) => $suite->checkNegative('pets.get', $case)];
        yield 'reproduce' => [static fn(ContractSuite $suite, array $case) => $suite->reproduce('pets.get', $case)];
        yield 'redact' => [static fn(ContractSuite $suite, array $case) => $suite->redact($case)];
    }

    public function zooOperationsTheGeneratorCannotServeFailClosedAtSelection(): void
    {
        $factory = new Psr17Factory();
        $suite = ContractSuite::fromContract(ZooContracts::contract(), $factory, $factory)
            ->operations(ZooContracts::REFUSED_OPERATIONS)
            ->allowUnsafeOperations();

        foreach ([
            'uuid.get' => 'for operation "uuid.get", path parameter "id": format "uuid" cannot satisfy the length window',
            'links.get' => 'for operation "links.get", path parameter "href": path parameter format "uri" always carries a slash',
            'conflict.create' => 'for operation "conflict.create", request body "application/json": allOf branch bounding additionalProperties cannot admit sibling property "b"',
        ] as $key => $message) {
            try {
                $suite->validCases($key);
                Assert::true(actual: false, message: 'Expected unsupported generation exception');
            } catch (UnsupportedGeneration $exception) {
                Assert::same($exception->getMessage(), 'Unsupported OpenAPI schema generation ' . $message);
            }
        }
    }

    public function zooExampleCasesDropReadOnlyMembersAndPassTheChecks(): void
    {
        $suite = ZooContracts::suite();

        $examples = $suite->exampleCases('users.create');

        Assert::same(array_keys($examples), ['example']);
        $value = $examples['example']['body']['value'] ?? null;
        Assert::same($value, ['name' => 'Ann', 'profile' => ['slug' => 'ann'], 'history' => [['note' => 'hi']]]);
        $suite->checkValid('users.create', $examples['example']);
    }

    public function zooDeclaredNonJsonResponsesAreNotViolations(): void
    {
        $suite = ZooContracts::suite();

        foreach (['health.get', 'version.get', 'files.get'] as $key) {
            $suite->checkValid($key, $suite->validCases($key)->generate(new Random(3))->value);
        }

        $tooLong = ZooContracts::suite()->transport(new CallableTransport(static fn(RequestInterface $request): ResponseInterface => new Response(200, ['Content-Type' => 'text/plain'], 'v1.2.3-longer')));

        try {
            $tooLong->checkValid('version.get', $tooLong->validCases('version.get')->generate(new Random(3))->value);
            Assert::true(actual: false, message: 'Expected a check failure');
        } catch (CheckFailed $failure) {
            Assert::same($failure->result?->violations[0]->code, 'response.body.schema');
        }
    }

    private function suite(): ContractSuite
    {
        $factory = new Psr17Factory();

        return ContractSuite::fromContract($this->contract(), $factory, $factory);
    }

    private function contract(): Contract
    {
        return Contract::fromArray([
            'openapi' => '3.1.0',
            'components' => [
                'securitySchemes' => [
                    'api' => ['type' => 'apiKey', 'in' => 'header', 'name' => 'X-Api-Key'],
                ],
            ],
            'paths' => [
                '/pets' => [
                    'get' => [
                        'operationId' => 'pets.list',
                        'responses' => ['204' => []],
                    ],
                    'post' => [
                        'operationId' => 'pets.create',
                        'responses' => ['201' => []],
                    ],
                ],
                '/pets/{id}' => [
                    'get' => [
                        'operationId' => 'pets.get',
                        'parameters' => [[
                            'name' => 'id', 'in' => 'path', 'required' => true,
                            'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                        ]],
                        'responses' => ['204' => []],
                    ],
                ],
                '/secure' => [
                    'get' => [
                        'operationId' => 'secure.get',
                        'security' => [['api' => []]],
                        'responses' => ['204' => []],
                    ],
                ],
            ],
        ]);
    }


    public function exampleCasesRequireASelectedOperation(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/pets/{id}' => ['get' => [
                'operationId' => 'pets.get',
                'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer'], 'example' => 3]],
                'responses' => ['204' => []],
            ]]],
        ]);
        $factory = new Psr17Factory();
        $suite = ContractSuite::fromContract($contract, $factory, $factory);

        Assert::same(array_keys($suite->operations(['pets.get'])->exampleCases('pets.get')), ['example']);

        Expect::exception(SuiteConfigurationError::class);

        $suite->exampleCases('pets.get');
    }

    public function baseUriOverrideKeepsInProcessRequestsHostAgnostic(): void
    {
        $contract = $this->absoluteServerContract();
        $seen = [];
        $factory = new Psr17Factory();
        $suite = ContractSuite::fromContract($contract, $factory, $factory)
            ->operations(['pets.get'])
            ->baseUri('/v1')
            ->transport(new CallableTransport(static function (RequestInterface $request) use (&$seen): ResponseInterface {
                $seen[] = (string) $request->getUri();

                return new Response(204);
            }));

        $suite->checkValid('pets.get', ['operationKey' => 'pets.get', 'path' => ['id' => '7'], 'query' => [], 'headers' => [], 'cookies' => [], 'body' => null, 'misuse' => null]);

        Assert::same($seen, ['/v1/pets/7']);
    }

    public function baseUriLeavesTheOriginalSuiteUntouched(): void
    {
        $contract = $this->absoluteServerContract();
        $seen = [];
        $factory = new Psr17Factory();
        $transport = new CallableTransport(static function (RequestInterface $request) use (&$seen): ResponseInterface {
            $seen[] = (string) $request->getUri();

            return new Response(204);
        });
        $original = ContractSuite::fromContract($contract, $factory, $factory)->operations(['pets.get'])->transport($transport);
        $original->baseUri('/v1');

        $original->checkValid('pets.get', ['operationKey' => 'pets.get', 'path' => ['id' => '7'], 'query' => [], 'headers' => [], 'cookies' => [], 'body' => null, 'misuse' => null]);

        Assert::same($seen, ['https://api.example.com/v1/pets/7']);
    }

    public function anAbsoluteBaseUriContradictingTheContractFailsClosedBeforeTransport(): void
    {
        $contract = $this->absoluteServerContract();
        $factory = new Psr17Factory();
        $sent = false;
        $suite = ContractSuite::fromContract($contract, $factory, $factory)
            ->operations(['pets.get'])
            ->baseUri('http://localhost:8080/v1')
            ->transport(new CallableTransport(static function () use (&$sent): ResponseInterface {
                $sent = true;

                return new Response(204);
            }));

        try {
            $suite->checkValid('pets.get', ['operationKey' => 'pets.get', 'path' => ['id' => '7'], 'query' => [], 'headers' => [], 'cookies' => [], 'body' => null, 'misuse' => null]);
            Assert::true(actual: false, message: 'Expected the mismatching base URI to fail closed');
        } catch (CheckFailed $failure) {
            Assert::string($failure->getMessage())->contains('request.server.mismatch');
        }

        Assert::false($sent);
    }

    private function absoluteServerContract(): Contract
    {
        return Contract::fromArray([
            'openapi' => '3.1.0',
            'servers' => [['url' => 'https://api.example.com/v1']],
            'paths' => [
                '/pets/{id}' => [
                    'get' => [
                        'operationId' => 'pets.get',
                        'parameters' => [['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']]],
                        'responses' => ['204' => []],
                    ],
                ],
            ],
        ]);
    }
}
