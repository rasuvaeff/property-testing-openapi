<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi;

use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\OpenApiContract\Operation;
use Rasuvaeff\OpenApiContract\UnknownOperation;
use Rasuvaeff\PropertyTesting\ArbitraryInterface;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\CaseShape;

/**
 * Framework-neutral suite model: explicit operation selection, transport,
 * credentials, and the built-in per-trial checks.
 *
 * The default selection is empty; every executed operation is either listed
 * explicitly or added by the {@see allSafeOperations()} opt-in. An unsafe
 * HTTP method additionally requires {@see allowUnsafeOperations()} —
 * a selection that names an unsafe operation without that gate fails closed
 * instead of silently filtering it out.
 *
 * The case shape is declared here once and imported everywhere else
 * (`@psalm-import-type CaseData from ContractSuite`); a case that does not
 * have it is refused at every `@api` entry point with {@see InvalidCase}
 * naming the missing key (#128). A valid case carries `misuse: null`, a
 * negative one the misuse it was built with. `querystring` is there only when
 * the operation declares such a parameter (OAS 3.2) and the case sends it.
 * A `deepObject` query parameter may nest lists and objects to any depth; every
 * leaf is a string, as everywhere else in a parameter.
 *
 * @psalm-type ParameterMap = array<string, string|list<string>|array<string, string>>
 * @psalm-type QueryMap = array<string, string|array<array-key, mixed>>
 * @psalm-type PartData = array{name: string, value: string, encoding: 'text'|'base64', contentType: string, headers: array<string, string>}
 * @psalm-type BodyData = array{boundary?: string, encoding: 'form'|'json'|'multipart'|'raw'|'sequence', mediaType: string, parts?: list<PartData>, positional?: bool, value?: mixed}
 * @psalm-type QueryStringData = array{name: string, mediaType: string, encoding: 'form'|'json'|'raw', value: mixed}
 * @psalm-type MisuseData = array{kind: non-empty-string, location: non-empty-string, name: string}
 * @psalm-type CaseData = array{
 *     operationKey: string,
 *     path: ParameterMap,
 *     query: QueryMap,
 *     headers: ParameterMap,
 *     cookies: ParameterMap,
 *     body: null|BodyData,
 *     misuse: null|MisuseData,
 *     querystring?: QueryStringData,
 * }
 *
 * @psalm-import-type CoverageData from NegativeRequestCaseArbitrary
 *
 * @api
 */
final class ContractSuite
{
    private const array SAFE_METHODS = ['GET', 'HEAD', 'QUERY'];

    /** @var list<string> */
    private array $selected = [];

    /** @var list<string> */
    private array $excluded = [];

    private bool $unsafeAllowed = false;

    private ?TransportInterface $transport = null;

    private ?CredentialsProviderInterface $credentials = null;

    private ?RejectionPolicy $rejectionPolicy = null;

    private ?OperationCoverage $coverage = null;

    private ?RedactionPolicy $redaction = null;

    private function __construct(
        private readonly Contract $contract,
        private RequestMaterializer $materializer,
        private readonly RequestCaseArbitrary $valid = new RequestCaseArbitrary(),
        private readonly NegativeRequestCaseArbitrary $negative = new NegativeRequestCaseArbitrary(),
        private readonly DocumentExamples $examples = new DocumentExamples(),
    ) {}

    public static function fromContract(Contract $contract, RequestFactoryInterface $requests, StreamFactoryInterface $streams): self
    {
        return new self($contract, new RequestMaterializer($requests, $streams));
    }

    /** @param list<string> $operationKeys */
    public function operations(array $operationKeys): self
    {
        $suite = clone $this;
        foreach ($operationKeys as $key) {
            $this->documented($key);
            $suite->selected[] = $key;
        }

        return $suite;
    }

    /**
     * Adds every operation of the document with a safe method to the
     * selection: GET, HEAD and QUERY (OAS 3.2). A method listed under
     * `additionalOperations` is not one: nothing here knows what it does.
     */
    public function allSafeOperations(): self
    {
        $suite = clone $this;
        foreach ($this->contract->operations() as $operation) {
            if (in_array($operation->method, self::SAFE_METHODS, strict: true)) {
                $suite->selected[] = $operation->key;
            }
        }

        return $suite;
    }

    /** @param list<string> $operationKeys */
    public function exclude(array $operationKeys): self
    {
        $suite = clone $this;
        foreach ($operationKeys as $key) {
            $suite->excluded[] = $key;
        }

        return $suite;
    }

    public function allowUnsafeOperations(): self
    {
        $suite = clone $this;
        $suite->unsafeAllowed = true;

        return $suite;
    }

    /**
     * Materializes every request against this base URI instead of the
     * operation's declared server. A root-relative override keeps the request
     * host-agnostic for in-process transports; an absolute one must agree
     * with a declared server, or the built-in checks fail closed with
     * `request.server.mismatch` before transport.
     */
    public function baseUri(string $baseUri): self
    {
        $suite = clone $this;
        $suite->materializer = $this->materializer->withBaseUri($baseUri);

        return $suite;
    }

    public function transport(TransportInterface $transport): self
    {
        $suite = clone $this;
        $suite->transport = $transport;

        return $suite;
    }

    public function credentials(CredentialsProviderInterface $provider): self
    {
        $suite = clone $this;
        $suite->credentials = $provider;

        return $suite;
    }

    /**
     * Opt-in negative oracle: without a policy an accepted invalid request is
     * not a contract bug, only a 5xx is.
     */
    public function rejectionPolicy(RejectionPolicy $policy): self
    {
        $suite = clone $this;
        $suite->rejectionPolicy = $policy;

        return $suite;
    }

    /**
     * Records every exercised operation and observed response status into a
     * caller-owned {@see OperationCoverage}. Suites derived from this one by
     * further fluent calls share the same record.
     */
    public function coverage(OperationCoverage $coverage): self
    {
        $suite = clone $this;
        $suite->coverage = $coverage;

        return $suite;
    }

    /**
     * The redaction policy every rendering of a case goes through: the curl
     * reproducer of {@see reproduce()} and the minimal case
     * {@see OperationProperty} prints when a phase is falsified. Without it
     * only the default header set (`Authorization`, `Proxy-Authorization`,
     * `Cookie`, `Set-Cookie`) is redacted, and a secret the document carries in a
     * query parameter, a cookie, an `X-Api-Key` header or a body member is
     * printed as generated (#124).
     */
    public function redaction(RedactionPolicy $policy): self
    {
        $suite = clone $this;
        $suite->redaction = $policy;

        return $suite;
    }

    /**
     * @internal {@see OperationProperty} records what a run did not exercise
     *
     * Records into the configured {@see OperationCoverage}, if any, a part
     * of an operation the run did not exercise; {@see OperationProperty}
     * calls it for a skipped negative phase and for every request media
     * type the generator does not draw.
     */
    public function recordSkip(string $operationKey, string $part, string $reason): void
    {
        $this->coverage?->skip($operationKey, $part, $reason);
    }

    /**
     * Request media types of a selected operation the valid phase never
     * draws, with the reason ({@see RequestCaseArbitrary::skippedMediaTypes()}).
     *
     * @return array<string, string>
     */
    public function skippedMediaTypes(string $operationKey): array
    {
        return $this->valid->skippedMediaTypes($this->requireSelected($operationKey));
    }

    /**
     * The configured coverage record restricted to the resolved selection.
     * An operation the generator refuses is reported with the refusal.
     */
    public function coverageReport(): CoverageReport
    {
        if (!$this->coverage instanceof OperationCoverage) {
            throw new SuiteConfigurationError('No coverage record is configured; call coverage() before requesting a report');
        }

        return $this->coverage->report($this->operationKeys(), $this->refusal(...));
    }

    /**
     * The resolved selection in insertion order, with the unsafe gate applied.
     *
     * @return list<string>
     */
    public function operationKeys(): array
    {
        $keys = [];
        foreach ($this->selected as $key) {
            if (in_array($key, $this->excluded, strict: true) || in_array($key, $keys, strict: true)) {
                continue;
            }
            $operation = $this->documented($key);
            if (!$this->unsafeAllowed && !in_array($operation->method, self::SAFE_METHODS, strict: true)) {
                throw new SuiteConfigurationError(sprintf('Operation "%s" uses unsafe method %s; call allowUnsafeOperations() to include it', $key, $operation->method));
            }
            $keys[] = $key;
        }

        return $keys;
    }

    /** @return ArbitraryInterface<CaseData> */
    public function validCases(string $operationKey): ArbitraryInterface
    {
        return $this->valid->forOperation($this->requireSelected($operationKey));
    }

    /**
     * Named valid cases derived from the document's `example`/`examples`
     * declarations (see {@see DocumentExamples}); empty when the operation
     * declares none. {@see OperationProperty} runs them before the random
     * phase; each one is still checked with {@see checkValid()}.
     *
     * @return array<string, CaseData>
     */
    public function exampleCases(string $operationKey): array
    {
        return $this->examples->forOperation($this->requireSelected($operationKey));
    }

    /**
     * Weighted choice among every negative category the operation supports
     * constructively; an operation with no constructible category fails
     * closed with {@see UnsupportedGeneration}.
     *
     * @return ArbitraryInterface<CaseData>
     */
    public function negativeCases(string $operationKey): ArbitraryInterface
    {
        return $this->negative->anyForOperation($this->requireSelected($operationKey));
    }

    /**
     * What the negative phase covers for each selected operation, and why it
     * covers nothing where it does not — computed from the document, without
     * drawing a single case.
     *
     * A category is either constructible for an operation or silently absent,
     * and until this existed nothing told the two apart. That matters most in
     * the situation where someone is deciding whether a hand-written negative
     * test is still needed: a green suite looks identical whether a category
     * is generating and the application is correctly rejecting it, or the
     * category was never constructed at all. Sampling `negativeCases()` and
     * tallying `misuse` recovers part of the answer, but it cannot prove a
     * negative and cannot say *why* a category is missing.
     *
     * `covered` lists one entry per `(kind, location, name)` the phase can
     * reach; `skipped` carries the refusal each unreachable category would
     * have raised, which names its cause — an unsupported `format`, a
     * wildcard media type, a body no witness can contradict.
     *
     * It is meant to be asserted:
     *
     * ```php
     * Assert::same($suite->negativeCoverage(), $expected);
     * ```
     *
     * so a constraint that stops being exercised fails the suite instead of
     * going quiet (#101).
     *
     * @return array<string, CoverageData>
     */
    public function negativeCoverage(): array
    {
        $coverage = [];
        foreach ($this->operationKeys() as $key) {
            $coverage[$key] = $this->negative->coverageForOperation($this->contract->operation($key));
        }

        return $coverage;
    }

    /**
     * Whether the valid phase can generate each selected operation, decided
     * from the document without drawing a case: `supported: true`, or
     * `supported: false` with the refusal {@see OperationProperty::check()} would raise
     * for it. A forty-operation document no longer has to be run operation by
     * operation to learn which ones the generator cannot reach (#171).
     *
     * ```php
     * Assert::same(array_filter($suite->generationCoverage(), static fn(array $o): bool => !$o['supported']), []);
     * ```
     *
     * @return array<string, array{supported: true, reason: null}|array{supported: false, reason: string}>
     */
    public function generationCoverage(): array
    {
        /** @var array<string, array{supported: true, reason: null}|array{supported: false, reason: string}> $coverage */
        $coverage = [];
        foreach ($this->operationKeys() as $key) {
            $reason = $this->refusal($key);
            $coverage[$key] = $reason === null ? ['supported' => true, 'reason' => null] : ['supported' => false, 'reason' => $reason];
        }

        return $coverage;
    }

    /** Why the valid phase cannot generate the operation, or `null`. */
    private function refusal(string $key): ?string
    {
        try {
            $this->valid->forOperation($this->contract->operation($key));
        } catch (UnsupportedGeneration $refusal) {
            return $refusal->getMessage();
        }

        return null;
    }

    /**
     * Runs the built-in checks for one valid trial: the materialized request
     * must validate before transport, the response must not be a 5xx, and the
     * whole exchange must conform to the contract.
     *
     * @param CaseData $case
     */
    public function checkValid(string $operationKey, array $case): void
    {
        CaseShape::assert($case);
        if ($case['misuse'] !== null) {
            throw new InvalidCase('A valid check requires a case without misuse metadata');
        }
        $operation = $this->requireSelected($operationKey);
        $request = $this->materialize($operation, $case);

        $result = $this->contract->validateRequest($request);
        if (!$result->isValid()) {
            throw CheckFailed::invalidGeneratedRequest($operation->key, $result);
        }

        $response = $this->send($operation, $request);
        if ($response->getStatusCode() >= 500) {
            throw CheckFailed::serverError($operation->key, $response->getStatusCode());
        }

        $exchange = $this->contract->validateExchange($request, $response);
        if (!$exchange->isValid()) {
            throw CheckFailed::exchangeViolations($operation->key, $exchange);
        }
    }

    /**
     * Runs the built-in checks for one negative trial: the materialized
     * request must be invalid before transport, and invalid input must not
     * produce a 5xx. Any stricter rejection oracle is a separate opt-in
     * policy, not implied by OpenAPI.
     *
     * @param CaseData $case
     */
    public function checkNegative(string $operationKey, array $case): void
    {
        CaseShape::assert($case);
        if ($case['misuse'] === null) {
            throw new InvalidCase('A negative check requires a case with misuse metadata');
        }
        $operation = $this->requireSelected($operationKey);
        $request = $this->materialize($operation, $case);

        if ($this->contract->validateRequest($request)->isValid()) {
            throw CheckFailed::unexpectedlyValidRequest($operation->key);
        }

        $response = $this->send($operation, $request);
        if ($response->getStatusCode() >= 500) {
            throw CheckFailed::serverError($operation->key, $response->getStatusCode());
        }
        if ($this->rejectionPolicy instanceof RejectionPolicy && !$this->rejectionPolicy->accepts($operation->key, $response->getStatusCode())) {
            throw CheckFailed::notRejected($operation->key, $response->getStatusCode());
        }
    }

    /**
     * Redacted curl reproducer for one case of a selected operation.
     * Credentials are never applied here. The policy defaults to the one
     * configured through {@see redaction()}.
     *
     * @param CaseData $case
     */
    public function reproduce(string $operationKey, array $case, ?RedactionPolicy $policy = null): string
    {
        CaseShape::assert($case);

        return (new RequestReproducer($this->materializer))->curl($this->requireSelected($operationKey), $case, $policy ?? $this->redaction ?? new RedactionPolicy());
    }

    /**
     * The case with the configured redaction applied: the default header set
     * and everything the policy names is replaced by the redaction marker,
     * shape preserved. This is the form a failure message may print.
     *
     * @param CaseData $case
     * @return CaseData
     */
    public function redact(array $case): array
    {
        CaseShape::assert($case);

        return (new RequestReproducer($this->materializer))->redact($case, $this->redaction ?? new RedactionPolicy());
    }

    private function documented(string $key): Operation
    {
        try {
            return $this->contract->operation($key);
        } catch (UnknownOperation $e) {
            // The key is the `operationId`, not `<id>.<method>`; say which
            // ones exist instead of only which one does not (#185).
            throw new UnknownOperation(sprintf(
                'Operation "%s" is not present in the OpenAPI document; the key is the operationId, available: %s',
                $key,
                implode(', ', array_map(static fn(Operation $operation): string => $operation->key, $this->contract->operations())),
            ), previous: $e);
        }
    }

    private function requireSelected(string $operationKey): Operation
    {
        if (!in_array($operationKey, $this->operationKeys(), strict: true)) {
            throw new SuiteConfigurationError(sprintf('Operation "%s" is not part of the suite selection', $operationKey));
        }

        return $this->contract->operation($operationKey);
    }

    private function send(Operation $operation, RequestInterface $request): ResponseInterface
    {
        if (!$this->transport instanceof TransportInterface) {
            throw new SuiteConfigurationError('A transport must be configured before checks run');
        }
        $response = $this->transport->send($request);
        $this->coverage?->record($operation->key, $response->getStatusCode());

        return $response;
    }

    /** @param CaseData $case */
    private function materialize(Operation $operation, array $case): RequestInterface
    {
        return $this->materializer->materialize($operation, $case, $this->credentialsFor($operation));
    }

    private function credentialsFor(Operation $operation): ?Credentials
    {
        if ($operation->security === []) {
            return null;
        }
        $provider = $this->credentials ?? new class implements CredentialsProviderInterface {
            #[\Override]
            public function provide(SecurityRequirement $requirement): Credentials
            {
                throw new CredentialsUnavailable('No credentials provider is configured');
            }
        };
        $selection = (new SecuritySelector())->select($operation, $provider);

        return $selection === null ? null : $selection['credentials'];
    }
}
