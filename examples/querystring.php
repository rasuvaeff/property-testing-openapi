<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeRequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\Random;

$contract = Contract::fromArray([
    'openapi' => '3.2.0',
    'paths' => [
        '/pets' => [
            'query' => [
                'operationId' => 'pets.search',
                'parameters' => [[
                    'name' => 'filter',
                    'in' => 'querystring',
                    'required' => true,
                    'content' => ['application/json' => ['schema' => [
                        'type' => 'object',
                        'required' => ['status'],
                        'additionalProperties' => false,
                        'properties' => [
                            'status' => ['type' => 'string', 'enum' => ['available', 'sold']],
                            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                        ],
                    ]]],
                ]],
                'responses' => ['200' => []],
            ],
        ],
    ],
]);
$operation = $contract->operation('pets.search');
$factory = new Psr17Factory();
$materializer = new RequestMaterializer($factory, $factory);

$case = (new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(42))->value;
$request = $materializer->materialize($operation, $case);
$contract->validateRequest($request)->assertValid();
echo 'valid: ' . $request->getMethod() . ' ' . rawurldecode($request->getRequestTarget()) . PHP_EOL;

foreach ((new NegativeRequestCaseArbitrary())->categoriesForOperation($operation) as $category) {
    $case = $category->generate(new Random(42))->value;
    $request = $materializer->materialize($operation, $case);
    if ($contract->validateRequest($request)->isValid()) {
        throw new RuntimeException('An invalid case was accepted');
    }
    echo sprintf('%s at %s "%s": %s', $case['misuse']['kind'], $case['misuse']['location'], $case['misuse']['name'], rawurldecode($request->getRequestTarget())) . PHP_EOL;
}
