<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Message\RequestInterface;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\OpenApi\CallableTransport;
use Rasuvaeff\PropertyTesting\OpenApi\CheckFailed;
use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;
use Rasuvaeff\PropertyTesting\OpenApi\CoverageIncomplete;
use Rasuvaeff\PropertyTesting\OpenApi\CoverageReport;
use Rasuvaeff\PropertyTesting\OpenApi\Credentials;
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
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Expect;
use Testo\Test;

#[Test]
#[Covers(OperationProperty::class)]
#[Covers(UndeclaredMediaType::class)]
#[Covers(CaseMaps::class)]
#[Covers(OpenApiOperations::class)]
#[Covers(OperationPropertyFailed::class)]
#[Covers(BodyTargets::class)]
#[Covers(CallableTransport::class)]
#[Covers(CaseShape::class)]
#[Covers(CheckFailed::class)]
#[Covers(CompositionArbitraries::class)]
#[Covers(ConstructibleCategories::class)]
#[Covers(ContainerArbitraries::class)]
#[Covers(ContractSuite::class)]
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
#[Covers(NegativeRequestCaseArbitrary::class)]
#[Covers(NegativeResponseCaseArbitrary::class)]
#[Covers(OperationCoverage::class)]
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
#[Covers(SuiteConfigurationError::class)]
#[Covers(Unproducible::class)]
#[Covers(UnsupportedGeneration::class)]
#[Covers(WireValue::class)]
#[Covers(WitnessCheck::class)]
final class OperationPropertyTest
{
    public function conformingOperationsPassBothPhases(): void
    {
        $suite = $this->suite(static fn(Contract $contract, RequestInterface $request): Response
            => $contract->validateRequest($request)->isValid() ? new Response(204) : new Response(400));

        OperationProperty::check($suite, 'pets.get', runs: 15, seed: 17);

        Assert::true(actual: true);
    }

    public function bothPhasesFeedTheCoverageRecord(): void
    {
        $coverage = new OperationCoverage();
        $suite = $this->suite(static fn(Contract $contract, RequestInterface $request): Response
            => $contract->validateRequest($request)->isValid() ? new Response(204) : new Response(400))->coverage($coverage);

        OperationProperty::check($suite, 'pets.get', runs: 15, seed: 17);

        $report = $suite->coverageReport();
        Assert::same($report->covered, ['pets.get']);
        Assert::same(array_keys($report->statuses['pets.get']), [204, 400]);
        Assert::same($report->statuses['pets.get'][204], 15);
        Assert::same($report->statuses['pets.get'][400], 15);
        Assert::same($report->uncovered, array_values(array_diff($suite->operationKeys(), ['pets.get'])));
    }

    public function skipsTheNegativePhaseWithoutAConstructibleCategory(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/ping' => ['get' => ['operationId' => 'ping', 'responses' => ['204' => []]]]],
        ]);
        $factory = new Psr17Factory();
        $suite = ContractSuite::fromContract($contract, $factory, $factory)
            ->operations(['ping'])
            ->transport(new CallableTransport(static fn(): Response => new Response(204)));

        OperationProperty::check($suite, 'ping', runs: 3, seed: 5);

        Assert::true(actual: true);
    }

    /**
     * A skipped phase and an undrawn media type are recorded, and a report
     * with a skip is not complete (#185).
     */
    public function recordsSkippedPhasesAndMediaTypesIntoTheCoverage(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/ping' => ['post' => ['operationId' => 'ping', 'responses' => ['204' => []], 'requestBody' => ['content' => [
                'application/json' => ['schema' => []],
                'application/xml' => ['schema' => ['type' => 'object']],
            ]]]]],
        ]);
        $factory = new Psr17Factory();
        $coverage = new OperationCoverage();
        $suite = ContractSuite::fromContract($contract, $factory, $factory)
            ->allowUnsafeOperations()
            ->operations(['ping'])
            ->coverage($coverage)
            ->transport(new CallableTransport(static fn(): Response => new Response(204)));

        Assert::same($suite->skippedMediaTypes('ping'), ['application/xml' => 'media type is not generated']);

        OperationProperty::check($suite, 'ping', runs: 3, seed: 5);
        $report = $suite->coverageReport();

        Assert::same($report->covered, ['ping']);
        Assert::same(array_keys($report->skipped['ping'] ?? []), ['request body "application/xml"', 'negative phase']);
        Assert::false($report->isComplete());
        Assert::same($report->skipped['ping']['negative phase'] ?? null, 'Operation "ping" supports no constructible negative case category');
        Expect::exception(CoverageIncomplete::class)->withMessage('Operation coverage is incomplete: operation "ping" skipped request body "application/xml": media type is not generated; operation "ping" skipped negative phase: Operation "ping" supports no constructible negative case category');
        $report->assertComplete();
    }

    public function reportsAFalsifiedValidPhaseWithAReproducer(): void
    {
        $suite = $this->suite(static fn(): Response => new Response(500));

        try {
            OperationProperty::check($suite, 'pets.get', runs: 10, seed: 17);
            Assert::true(actual: false, message: 'Expected a falsified valid phase');
        } catch (OperationPropertyFailed $failure) {
            Assert::same($failure->phase, 'valid');
            Assert::same($failure->operationKey, 'pets.get');
            Assert::string($failure->getMessage())->contains('failed the valid phase');
            Assert::same(strtok($failure->getMessage(), "\n"), sprintf(
                'Operation "pets.get" failed the valid phase after %d run(s) (seed 17): Operation "pets.get" responded with server error status 500',
                $failure->counterExample->runsBeforeFailure,
            ));
            Assert::string($failure->getMessage())->contains('curl');
            Assert::string($failure->reproducer)->contains('/pets/');
            Assert::same($failure->counterExample->seed, 17);
            Assert::same($failure->getCode(), 0);
        }
    }

    /**
     * A secret the policy names is printed neither in the reproducer nor in
     * the minimal case of the message; the counterexample keeps the case as
     * generated (#124).
     */
    public function printsTheMinimalCaseThroughTheSuiteRedactionPolicy(): void
    {
        $suite = $this->suite(static fn(): Response => new Response(500), [
            ['name' => 'X-Api-Key', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'const' => 'sk-live-secret']],
            ['name' => 'token', 'in' => 'query', 'required' => true, 'schema' => ['type' => 'string', 'const' => 'tok-secret']],
            ['name' => 'X-Trace', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string', 'const' => 'a/b']],
        ])->redaction(new RedactionPolicy(headers: ['X-Api-Key'], queryParameters: ['token']));

        try {
            OperationProperty::check($suite, 'pets.get', runs: 5, seed: 23);
            Assert::true(actual: false, message: 'Expected a falsified valid phase');
        } catch (OperationPropertyFailed $failure) {
            Assert::string($failure->getMessage())->notContains('sk-live-secret')->notContains('tok-secret');
            Assert::string($failure->getMessage())->contains('"X-Api-Key":"[redacted]"')->contains('"token":"[redacted]"')->contains('"X-Trace":"a/b"');
            Assert::string($failure->reproducer)->notContains('sk-live-secret')->notContains('tok-secret');
            $shrunk = $failure->counterExample->shrunkArguments['case'] ?? null;
            Assert::true(is_array($shrunk));
            Assert::same($shrunk['headers']['X-Api-Key'] ?? null, 'sk-live-secret');
        }
    }

    public function printsAFailedExampleThroughTheSuiteRedactionPolicy(): void
    {
        $suite = $this->suite(static fn(): Response => new Response(500), [
            ['name' => 'X-Api-Key', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string'], 'example' => 'sk-live-secret'],
        ])->redaction(new RedactionPolicy(headers: ['X-Api-Key']));

        try {
            OperationProperty::check($suite, 'pets.get', runs: 5, seed: 23);
            Assert::true(actual: false, message: 'Expected a falsified valid phase');
        } catch (OperationPropertyFailed $failure) {
            Assert::same($failure->example, 'example');
            Assert::string($failure->getMessage())->notContains('sk-live-secret')->contains('"X-Api-Key":"[redacted]"');
            Assert::same($failure->counterExample->shrunkArguments['case']['headers']['X-Api-Key'] ?? null, 'sk-live-secret');
        }
    }

    public function reportsAFalsifiedNegativePhase(): void
    {
        $suite = $this->suite(static function (Contract $contract, RequestInterface $request): Response {
            $valid = $contract->validateRequest($request)->isValid();

            return $valid ? new Response(204) : new Response(500);
        });

        try {
            OperationProperty::check($suite, 'pets.get', runs: 10, seed: 19);
            Assert::true(actual: false, message: 'Expected a falsified negative phase');
        } catch (OperationPropertyFailed $failure) {
            Assert::same($failure->phase, 'negative');
            Assert::string($failure->getMessage())->contains('failed the negative phase');
        }
    }

    public function runsDocumentExamplesBeforeTheRandomPhaseUnderEverySeed(): void
    {
        foreach ([1, 2, 3] as $seed) {
            $seen = [];
            $suite = $this->pointFaultSuite(withExample: true, seen: $seen);

            try {
                OperationProperty::check($suite, 'pets.get', runs: 3, seed: $seed);
                Assert::true(actual: false, message: 'Expected the document example to find the point fault');
            } catch (OperationPropertyFailed $failure) {
                Assert::same($failure->example, 'example');
                Assert::same($failure->phase, 'valid');
                Assert::same($failure->counterExample->runsBeforeFailure, 0);
                Assert::same($failure->counterExample->seed, 0);
                Assert::same($failure->counterExample->shrunkArguments['case']['path'] ?? null, ['id' => '7']);
                Assert::same($failure->counterExample->originalArguments, $failure->counterExample->shrunkArguments);
                Assert::string($failure->getMessage())->contains('Case: {"operationKey":"pets.get","path":{"id":"7"},"query":[],"headers":{"X-Trace":"t/1"}');
                Assert::same(strtok($failure->getMessage(), "\n"), 'Operation "pets.get" failed the valid phase on document example "example": Operation "pets.get" responded with server error status 500');
                Assert::string($failure->getMessage())->contains('Reproduce: curl');
                Assert::string($failure->reproducer)->contains('/pets/7');
                Assert::instanceOf($failure->getPrevious(), \Rasuvaeff\PropertyTesting\ExampleViolationException::class);
            }

            Assert::same($seen, ['/pets/7']);
        }
    }

    public function theRandomPhaseAloneMissesThePointFaultWithinASmallBudget(): void
    {
        $seen = [];
        $suite = $this->pointFaultSuite(withExample: false, seen: $seen);

        OperationProperty::check($suite, 'pets.get', runs: 3, seed: 17);

        Assert::false(in_array('/pets/7', $seen, strict: true));
    }

    public function reportsAnExampleThatViolatesItsOwnSchemaAsADocumentDefect(): void
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/pets' => ['post' => [
                'operationId' => 'pets.create',
                'requestBody' => ['required' => true, 'content' => ['application/json' => [
                    'schema' => ['type' => 'object', 'required' => ['name'], 'properties' => ['name' => ['type' => 'string']]],
                    'examples' => ['404' => ['value' => ['name' => 404]]],
                ]]],
                'responses' => ['201' => []],
            ]]],
        ]);
        $factory = new Psr17Factory();
        $sent = false;
        $suite = ContractSuite::fromContract($contract, $factory, $factory)
            ->operations(['pets.create'])
            ->allowUnsafeOperations()
            ->transport(new CallableTransport(static function () use (&$sent): Response {
                $sent = true;

                return new Response(204);
            }));

        try {
            OperationProperty::check($suite, 'pets.create', runs: 2, seed: 5);
            Assert::true(actual: false, message: 'Expected the invalid example to be reported');
        } catch (OperationPropertyFailed $failure) {
            Assert::same($failure->example, '404');
            Assert::string($failure->getMessage())->contains('on document example "404": Generated request for operation "pets.create" is invalid before transport');
        }

        Assert::false($sent);
    }

    /** @param list<string> $seen */
    private function pointFaultSuite(bool $withExample, array &$seen): ContractSuite
    {
        $id = ['type' => 'integer', 'minimum' => 1, 'maximum' => 1000];
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/pets/{id}' => ['get' => [
                'operationId' => 'pets.get',
                'parameters' => [
                    ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => $id] + ($withExample ? ['example' => 7] : []),
                    ['name' => 'X-Trace', 'in' => 'header', 'required' => true, 'schema' => ['type' => 'string'], 'example' => 't/1'],
                ],
                'responses' => ['204' => []],
            ]]],
        ]);
        $factory = new Psr17Factory();

        return ContractSuite::fromContract($contract, $factory, $factory)
            ->operations(['pets.get'])
            ->transport(new CallableTransport(static function (RequestInterface $request) use (&$seen): Response {
                $seen[] = $request->getUri()->getPath();

                return $request->getUri()->getPath() === '/pets/7' ? new Response(500) : new Response(204);
            }));
    }

    public function honorsTheRunsAndSeedEnvironment(): void
    {
        $calls = 0;
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => ['/ping' => ['get' => ['operationId' => 'ping', 'responses' => ['204' => []]]]],
        ]);
        $factory = new Psr17Factory();
        $suite = ContractSuite::fromContract($contract, $factory, $factory)
            ->operations(['ping'])
            ->transport(new CallableTransport(static function () use (&$calls): Response {
                ++$calls;

                return new Response(204);
            }));

        putenv('PROPERTY_RUNS=5');

        try {
            OperationProperty::check($suite, 'ping', runs: 50);
        } finally {
            putenv('PROPERTY_RUNS');
        }

        Assert::same($calls, 5);
    }

    public function rejectsMalformedEnvironmentValues(): void
    {
        $suite = $this->suite(static fn(): Response => new Response(204));

        foreach ([
            'PROPERTY_RUNS=zero' => 'PROPERTY_RUNS must be a positive integer, got "zero"',
            'PROPERTY_RUNS=x5' => 'PROPERTY_RUNS must be a positive integer, got "x5"',
            'PROPERTY_SEED=x5' => 'PROPERTY_SEED must be an integer, got "x5"',
            'PROPERTY_DB=rediss://127.0.0.1' => 'PROPERTY_DB uses an unsupported scheme "rediss://"; use redis:// for a shared corpus or a plain directory path for a local one',
        ] as $env => $message) {
            putenv($env);

            try {
                OperationProperty::check($suite, 'pets.get', runs: 1);
                Assert::true(actual: false, message: 'Expected a configuration exception');
            } catch (\InvalidArgumentException|SuiteConfigurationError $failure) {
                Assert::same($failure->getMessage(), $message);
            } finally {
                putenv(strtok($env, '='));
            }
        }
    }

    public function acceptsDirectoryCorporaWithEmbeddedSchemeLikeSegments(): void
    {
        $directory = sys_get_temp_dir() . '/openapi-op-' . bin2hex(random_bytes(4)) . '/a://b';
        $suite = $this->suite(static fn(Contract $contract, RequestInterface $request): Response
            => $contract->validateRequest($request)->isValid() ? new Response(204) : new Response(400));

        putenv('PROPERTY_DB=' . $directory);

        try {
            OperationProperty::check($suite, 'pets.get', runs: 2, seed: 3);
        } finally {
            putenv('PROPERTY_DB');
        }

        Assert::true(actual: true);
    }

    public function acceptsARedisCorpusWithoutConnectingWhenTheSeedIsPinned(): void
    {
        $suite = $this->suite(static fn(Contract $contract, RequestInterface $request): Response
            => $contract->validateRequest($request)->isValid() ? new Response(204) : new Response(400));

        putenv('PROPERTY_DB=redis://127.0.0.1:6399/openapi-tests:');

        try {
            OperationProperty::check($suite, 'pets.get', runs: 2, seed: 3);
        } finally {
            putenv('PROPERTY_DB');
        }

        Assert::true(actual: true);
    }

    public function replaysTheCorpusOnlyWithoutAPinnedSeed(): void
    {
        $directory = sys_get_temp_dir() . '/openapi-op-replay-' . bin2hex(random_bytes(4));
        $failing = $this->suite(static fn(): Response => new Response(500));

        putenv('PROPERTY_DB=' . $directory);

        try {
            try {
                OperationProperty::check($failing, 'pets.get', runs: 3);
                Assert::true(actual: false, message: 'Expected a falsified valid phase');
            } catch (OperationPropertyFailed) {
                Assert::true(actual: true);
            }

            try {
                OperationProperty::check($failing, 'pets.get', runs: 3);
                Assert::true(actual: false, message: 'Expected a corpus replay failure');
            } catch (\Rasuvaeff\PropertyTesting\RegressionViolationException) {
                Assert::true(actual: true);
            }

            try {
                OperationProperty::check($failing, 'pets.get', runs: 3, seed: 23);
                Assert::true(actual: false, message: 'Expected a falsified valid phase');
            } catch (OperationPropertyFailed $failure) {
                Assert::same($failure->counterExample->seed, 23);
            }
        } finally {
            putenv('PROPERTY_DB');
            $this->removeDirectory($directory);
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        $entries = scandir($directory);
        foreach (is_array($entries) ? $entries : [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                unlink($directory . '/' . $entry);
            }
        }
        rmdir($directory);
    }

    public function storesFalsificationsInTheDirectoryCorpus(): void
    {
        $directory = sys_get_temp_dir() . '/openapi-operation-property-' . bin2hex(random_bytes(4));
        $suite = $this->suite(static fn(): Response => new Response(500));

        putenv('PROPERTY_DB=' . $directory);

        try {
            OperationProperty::check($suite, 'pets.get', runs: 5);
            Assert::true(actual: false, message: 'Expected a falsified valid phase');
        } catch (OperationPropertyFailed) {
            $stored = glob($directory . '/*.json');
            Assert::true(is_array($stored) && $stored !== []);
        } finally {
            putenv('PROPERTY_DB');
            $this->removeDirectory($directory);
        }
    }

    public function refusesARunBudgetBelowOne(): void
    {
        Expect::exception(\InvalidArgumentException::class)->withMessage('Runs must be greater than or equal to 1');

        OperationProperty::check($this->suite(static fn(): Response => new Response(204)), 'pets.get', runs: 0);
    }

    /** A well-formed `PROPERTY_SEED` is read as the integer seed. */
    public function acceptsANumericSeedFromTheEnvironment(): void
    {
        $calls = 0;
        $suite = $this->suite(static function () use (&$calls): Response {
            ++$calls;

            return new Response(204);
        });
        putenv('PROPERTY_SEED=-7');

        try {
            OperationProperty::check($suite, 'pets.get', runs: 2);
        } finally {
            putenv('PROPERTY_SEED');
        }

        Assert::true($calls >= 2);
    }

    public function enumeratesTheSuiteSelectionAsNamedTuples(): void
    {
        $suite = $this->suite(static fn(): Response => new Response(204));

        Assert::same(iterator_to_array(OpenApiOperations::keys($suite)), ['pets.get' => ['pets.get']]);
    }

    /** @param callable(Contract, RequestInterface): Response $handler */
    /** @param list<array<string, mixed>> $parameters */
    private function suite(callable $handler, array $parameters = []): ContractSuite
    {
        $contract = Contract::fromArray([
            'openapi' => '3.1.0',
            'paths' => [
                '/pets/{id}' => [
                    'get' => [
                        'operationId' => 'pets.get',
                        'parameters' => [
                            ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10]],
                            ...$parameters,
                        ],
                        'responses' => ['204' => [], '400' => []],
                    ],
                ],
            ],
        ]);
        $factory = new Psr17Factory();

        return ContractSuite::fromContract($contract, $factory, $factory)
            ->operations(['pets.get'])
            ->transport(new CallableTransport(static fn(RequestInterface $request): Response => $handler($contract, $request)));
    }
}
