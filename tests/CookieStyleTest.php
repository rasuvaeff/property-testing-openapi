<?php

declare(strict_types=1);

namespace Rasuvaeff\PropertyTesting\OpenApi\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\MultipartWriter;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\ParameterTargets;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\Negative\TextWitness;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSchemas;
use Rasuvaeff\PropertyTesting\OpenApi\Internal\ParameterSerializer;
use Rasuvaeff\PropertyTesting\OpenApi\InvalidCase;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeRequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\Psr15Transport;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\UnsupportedGeneration;
use Rasuvaeff\PropertyTesting\Random;
use Testo\Assert;
use Testo\Codecov\Covers;
use Testo\Data\DataProvider;
use Testo\Expect;
use Testo\Test;

/**
 * A cookie of several pairs, and `style: cookie` (OAS 3.2), which escapes
 * nothing. The verdict on a generated request is always the contract's.
 */
#[Test]
#[Covers(ParameterSerializer::class)]
#[Covers(ParameterSchemas::class)]
#[Covers(ParameterTargets::class)]
#[Covers(TextWitness::class)]
#[Covers(RequestCaseArbitrary::class)]
#[Covers(RequestMaterializer::class)]
#[Covers(MultipartWriter::class)]
#[Covers(NegativeRequestCaseArbitrary::class)]
final class CookieStyleTest
{
    #[DataProvider('schemaProvider')]
    public function aGeneratedCookieIsReadBackAsItWasDrawn(string $version, string $style, array $schema): void
    {
        $contract = $this->contract($version, $style, $schema);
        $operation = $contract->operation('c.get');
        $factory = new Psr17Factory();
        $materializer = new RequestMaterializer($factory, $factory);
        $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);

        for ($seed = 1; $seed <= 60; ++$seed) {
            $request = $materializer->materialize($operation, $arbitrary->generate(new Random($seed))->value);

            Assert::same($contract->validateRequest($request)->violations, []);
        }
    }

    public static function schemaProvider(): iterable
    {
        $list = ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 2];
        $object = ['type' => 'object', 'required' => ['r', 'g'], 'additionalProperties' => false, 'properties' => ['r' => ['type' => 'integer'], 'g' => ['type' => 'string', 'minLength' => 1]]];
        yield 'exploded form list, 3.0' => ['3.0.3', 'form', $list];
        yield 'exploded form list' => ['3.1.0', 'form', $list];
        yield 'exploded form object' => ['3.1.0', 'form', $object];
        yield 'cookie list' => ['3.2.0', 'cookie', $list];
        yield 'cookie object' => ['3.2.0', 'cookie', $object];
        yield 'cookie string' => ['3.2.0', 'cookie', ['type' => 'string', 'minLength' => 3, 'maxLength' => 20]];
        yield 'cookie enum' => ['3.2.0', 'cookie', ['type' => 'string', 'enum' => ['a;b', ' x', 'a b', '%20', '']]];
        yield 'cookie pattern' => ['3.2.0', 'cookie', ['type' => 'string', 'pattern' => '^[a;]{2}$']];
    }

    public function plainStringsStayInsideWhatEveryReaderKeeps(): void
    {
        $operation = $this->contract('3.2.0', 'cookie', ['type' => 'string', 'minLength' => 20, 'maxLength' => 60])->operation('c.get');
        $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);
        for ($seed = 1; $seed <= 60; ++$seed) {
            $value = $arbitrary->generate(new Random($seed))->value['cookies']['c'];

            Assert::same(urldecode($value), $value);
            Assert::same(preg_match('/\A[\x21\x23-\x2b\x2d-\x3a\x3c-\x5b\x5d-\x7e]*\z/', $value), 1);
        }
    }

    /** The application reads the cookie the case recorded, decoding included. */
    public function theApplicationReceivesTheRecordedCookie(): void
    {
        $operation = $this->contract('3.2.0', 'cookie', ['type' => 'string', 'minLength' => 1, 'maxLength' => 20])->operation('c.get');
        $arbitrary = (new RequestCaseArbitrary())->forOperation($operation);
        $factory = new Psr17Factory();
        $handler = new class implements RequestHandlerInterface {
            public ?ServerRequestInterface $seen = null;

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->seen = $request;

                return new Response(204);
            }
        };
        for ($seed = 1; $seed <= 40; ++$seed) {
            $case = $arbitrary->generate(new Random($seed))->value;
            (new Psr15Transport($handler, $factory))->send((new RequestMaterializer($factory, $factory))->materialize($operation, $case));

            Assert::same($handler->seen?->getCookieParams(), $case['cookies']);
        }
    }

    public function anEnumLosesTheMembersNoCookieCarries(): void
    {
        $schemas = new ParameterSchemas();

        Assert::same($schemas->forLocation(['enum' => ['a;b', ' x', 'x ', "a\n", 'a b', '%', 'é', '', 1]], 'cookie', 'cookie'), ['enum' => ['a b', '%', 'é', '', 1]]);
        Assert::same($schemas->forLocation(['enum' => ['a;b']], 'cookie', 'form'), ['enum' => ['a;b']]);
        Assert::same(ParameterSchemas::separatorOf('cookie', 'form'), null);
        Assert::same(ParameterSchemas::separatorOf('cookie', 'cookie'), ' ",;\\%+');
        Assert::same(ParameterSchemas::separatorOf('query', 'cookie'), null);
    }

    #[DataProvider('safetyProvider')]
    public function judgesAWholeValue(mixed $value, bool $expected): void
    {
        Assert::same(ParameterSchemas::isCookieSafe($value), $expected);
    }

    public static function safetyProvider(): iterable
    {
        yield 'list' => [['a', 'b'], true];
        yield 'list with a separator' => [['a', 'b;'], false];
        yield 'map' => [['a' => 'b'], true];
        yield 'map with a bad key' => [['a;' => 'b'], false];
        yield 'map with an equals sign in a key' => [['a=' => 'b'], false];
        yield 'equals sign in a value' => ['a=b', true];
        yield 'delete character' => ["a\x7f", false];
        yield 'number' => [1.5, true];
    }

    #[DataProvider('refusedProvider')]
    public function whatNoCookieCarriesIsRefusedWhenCompiled(array $schema, string $message): void
    {
        $operation = $this->contract('3.2.0', 'cookie', $schema)->operation('c.get');

        Expect::exception(UnsupportedGeneration::class)->withMessageContaining($message);

        (new RequestCaseArbitrary())->forOperation($operation);
    }

    public static function refusedProvider(): iterable
    {
        yield 'const' => [['const' => 'a;b'], 'a cookie const cannot be carried by a field value as sent'];
        yield 'enum' => [['enum' => ['a;b']], 'no cookie enum member can be carried by a field value as sent'];
        yield 'pattern' => [['type' => 'string', 'pattern' => '^a;b$'], 'no value the pattern admits can be carried by a cookie'];
    }

    #[DataProvider('wireProvider')]
    public function writesPairsAsTheyAre(string|array $value, string $expected): void
    {
        Assert::same((new ParameterSerializer())->serialize(name: 'c', value: $value, style: 'cookie', explode: true), $expected);
    }

    public static function wireProvider(): iterable
    {
        yield 'scalar' => ['a%b c', 'c=a%b c'];
        yield 'list' => [['x', 'y'], 'c=x; c=y'];
        yield 'map' => [['r' => '1', '7' => '2'], 'r=1; 7=2'];
    }

    #[DataProvider('unsendableProvider')]
    public function aHandWrittenValueNoCookieCarriesIsRefused(string $name, string|array $value): void
    {
        Expect::exception(InvalidCase::class)->withMessageContaining('cannot send as it is');

        (new ParameterSerializer())->serialize(name: $name, value: $value, style: 'cookie', explode: true);
    }

    public static function unsendableProvider(): iterable
    {
        yield 'separator' => ['c', 'a;b'];
        yield 'line break' => ['c', "a\r\nX: 1"];
        yield 'member' => ['c', ['ok', 'a;b']];
        yield 'empty name' => ['', 'a'];
        yield 'equals sign in the name' => ['a=b', 'a'];
        yield 'separator in the name' => ['a;b', 'a'];
    }

    public function aJoinedListIsRefused(): void
    {
        Expect::exception(UnsupportedGeneration::class)->withMessage('The cookie style joins a list or an object only when exploded');

        (new ParameterSerializer())->serialize(name: 'c', value: ['a'], style: 'cookie', explode: false);
    }

    /** Several pairs join with `&` in a query and with `; ` in a cookie. */
    public function theSeparatorFollowsTheLocation(): void
    {
        $serializer = new ParameterSerializer();

        Assert::same($serializer->serialize(name: 'c', value: ['1', '2'], style: 'form', explode: true), 'c=1&c=2');
        Assert::same($serializer->serialize(name: 'c', value: ['1', '&'], style: 'form', explode: true, pairSeparator: '; '), 'c=1; c=%26');
        Assert::same($serializer->serialize(name: 'c', value: ['r' => '1', 'g' => '2'], style: 'form', explode: true, pairSeparator: '; '), 'r=1; g=2');
    }

    /** The only witness the search finds here is `;;a`, which is three cookies. */
    public function aWitnessThatWouldSplitTheCookieIsNotOffered(): void
    {
        $negative = new NegativeRequestCaseArbitrary();
        $pattern = ['type' => 'string', 'pattern' => '^(?:;;|[!-:<-~]*)$'];

        Assert::true(array_key_exists('pattern', $negative->categoriesForOperation($this->contract('3.2.0', 'form', $pattern)->operation('c.get'))));
        Assert::false(array_key_exists('pattern', $negative->categoriesForOperation($this->contract('3.2.0', 'cookie', $pattern)->operation('c.get'))));
    }

    /** @param array<string, mixed> $schema */
    private function contract(string $version, string $style, array $schema): Contract
    {
        return Contract::fromArray(['openapi' => $version, 'paths' => ['/c' => ['get' => [
            'operationId' => 'c.get',
            'parameters' => [['name' => 'c', 'in' => 'cookie', 'required' => true, 'style' => $style, 'schema' => $schema]],
            'responses' => ['204' => []],
        ]]]]);
    }
}
