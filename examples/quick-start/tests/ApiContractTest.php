<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;
use Rasuvaeff\PropertyTesting\OpenApi\OpenApiOperations;
use Rasuvaeff\PropertyTesting\OpenApi\OperationProperty;
use Rasuvaeff\PropertyTesting\OpenApi\Psr15Transport;

final class ApiContractTest extends TestCase
{
    #[DataProvider('operations')]
    #[DoesNotPerformAssertions]
    public function testOperationConforms(string $operationKey): void
    {
        OperationProperty::check(self::suite(), $operationKey, runs: 100);
    }

    /** @return iterable<string, array{string}> */
    public static function operations(): iterable
    {
        return OpenApiOperations::keys(self::suite());
    }

    private static function suite(): ContractSuite
    {
        // Your application: any PSR-15 request handler.
        $application = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $id = basename($request->getUri()->getPath());
                if (preg_match('/^[1-9][0-9]*\z/', $id) !== 1) {
                    return new Response(400);
                }

                return new Response(200, ['Content-Type' => 'application/json'], '{"id":' . $id . ',"name":"Rex"}');
            }
        };
        $psr17 = new Psr17Factory();

        return ContractSuite::fromContract(Contract::fromFile(__DIR__ . '/../openapi.json'), $psr17, $psr17)
            ->allSafeOperations()
            ->transport(new Psr15Transport($application, $psr17));
    }
}
