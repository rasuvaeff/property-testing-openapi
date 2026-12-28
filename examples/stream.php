<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\OpenApi\NegativeResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseMaterializer;
use Rasuvaeff\PropertyTesting\Random;

$contract = Contract::fromArray([
    'openapi' => '3.2.0',
    'paths' => [
        '/imports' => [
            'post' => [
                'operationId' => 'imports.run',
                'requestBody' => ['required' => true, 'content' => ['application/jsonl' => ['itemSchema' => [
                    'type' => 'object',
                    'required' => ['sku'],
                    'properties' => [
                        'sku' => ['type' => 'string', 'pattern' => '^[A-Z]{3}$'],
                        'stock' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 99],
                    ],
                ]]]],
                'responses' => ['200' => ['content' => ['text/event-stream' => ['itemSchema' => [
                    'type' => 'object',
                    'required' => ['event'],
                    'properties' => [
                        'event' => ['type' => 'string', 'enum' => ['progress', 'done']],
                        'data' => ['type' => 'string', 'pattern' => '^[0-9]{1,3}%$'],
                    ],
                ]]]]],
            ],
        ],
    ],
]);
$operation = $contract->operation('imports.run');
$factory = new Psr17Factory();

$case = (new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(7))->value;
$request = (new RequestMaterializer($factory, $factory))->materialize($operation, $case);
$contract->validateRequest($request)->assertValid();
echo "valid request:\n" . $request->getBody() . PHP_EOL;

$responses = new ResponseMaterializer($factory, $factory);
$case = (new ResponseCaseArbitrary())->forOperation($operation, 200)->generate(new Random(2))->value;
$response = $responses->materialize($operation, $case);
$contract->validateResponse('imports.run', $response)->assertValid();
echo "valid response:\n" . $response->getBody() . PHP_EOL;

foreach ((new NegativeResponseCaseArbitrary())->categoriesForOperation($operation, 200) as $category) {
    $case = $category->generate(new Random(4))->value;
    $result = $contract->validateResponse('imports.run', $responses->materialize($operation, $case));
    if ($result->isValid()) {
        throw new RuntimeException('An invalid case was accepted');
    }
    echo sprintf('%s at %s "%s": %s', $case['misuse']['kind'], $case['misuse']['location'], $case['misuse']['name'], $result->violations[0]->instancePath) . PHP_EOL;
}
