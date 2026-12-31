# property-testing-openapi

[![Latest Stable Version](https://poser.pugx.org/rasuvaeff/property-testing-openapi/v)](https://packagist.org/packages/rasuvaeff/property-testing-openapi)
[![Total Downloads](https://poser.pugx.org/rasuvaeff/property-testing-openapi/downloads)](https://packagist.org/packages/rasuvaeff/property-testing-openapi)
[![Build](https://github.com/rasuvaeff/property-testing-openapi/actions/workflows/build.yml/badge.svg)](https://github.com/rasuvaeff/property-testing-openapi/actions/workflows/build.yml)
[![Static analysis](https://github.com/rasuvaeff/property-testing-openapi/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/rasuvaeff/property-testing-openapi/actions/workflows/static-analysis.yml)
[![Psalm level](https://img.shields.io/badge/psalm-level_1-blue.svg)](https://github.com/rasuvaeff/property-testing-openapi/actions/workflows/static-analysis.yml)
[![License](https://img.shields.io/badge/license-BSD--3--Clause-blue.svg)](LICENSE.md)

[English version](README.md)

Генераторы data-only OpenAPI request cases и materialization в PSR-7 для
`rasuvaeff/property-testing-core` и `rasuvaeff/openapi-contract`.

Текущий pre-release срез генерирует корректные scalar, array и object значения
из поддерживаемого подмножества JSON Schema, materialize-ит OpenAPI 3 parameter
styles и JSON, form-urlencoded или multipart request body, после чего request проверяется contract validator
до передачи transport.

> Используете AI-ассистента? [llms.txt](llms.txt) — компактный
> самодостаточный API-справочник пакета.

## Требования

- PHP 8.3 – 8.6
- `ext-mbstring`
- `rasuvaeff/openapi-contract` ^0.23 и `rasuvaeff/property-testing-core` ^1.0
- реализации `psr/http-message`, `psr/http-factory` и
  `psr/http-server-handler`: PSR-17 factory материализует запросы, а
  `ContractSuite` гоняет PSR-15 handler в процессе
- `ext-redis` или `predis/predis` — только для общего регрессионного корпуса
  `PROPERTY_DB=redis://…` (suggest, не require)

## Установка

```bash
composer require --dev rasuvaeff/property-testing-openapi
```

Пакету нужна реализация PSR-17; примеры используют `nyholm/psr7`
(`composer require --dev nyholm/psr7`) и его `Psr17Factory`, любая другая
работает так же.

## Быстрый старт

Документ, PSR-15 handler приложения и один тест PHPUnit:

```bash
composer require --dev rasuvaeff/property-testing-openapi phpunit/phpunit nyholm/psr7
```

`openapi.json`:

```json
{
    "openapi": "3.1.0",
    "info": {"title": "Pets", "version": "1.0.0"},
    "paths": {
        "/pets/{id}": {
            "get": {
                "operationId": "pets.get",
                "parameters": [
                    {"name": "id", "in": "path", "required": true, "schema": {"type": "integer", "minimum": 1}}
                ],
                "responses": {
                    "200": {
                        "description": "A pet",
                        "content": {"application/json": {"schema": {
                            "type": "object",
                            "required": ["id", "name"],
                            "properties": {"id": {"type": "integer"}, "name": {"type": "string"}}
                        }}}
                    },
                    "400": {"description": "Not a pet id"}
                }
            }
        }
    }
}
```

`tests/ApiContractTest.php`:

```php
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
```

```bash
vendor/bin/phpunit tests
```

Каждая безопасная операция документа становится тестом на 100 сгенерированных
запросов: верные обязаны получить описанный ответ, а неверные не должны
заканчиваться ошибкой сервера. Верните `"name":null` вместо `"Rex"`, и тест
упадёт с наименьшим запросом, на котором это видно, нарушенным ключевым словом
схемы и командой `curl`. Для `POST` и других небезопасных методов нужен
`allowUnsafeOperations()`.

Операция, для которой запрос построить нельзя, отклоняется с указанием
причины; `generationCoverage()` перечисляет такие операции до прогона
([Покрытие генерации](#покрытие-генерации)).

## Генерация и materialization

```php
use Nyholm\Psr7\Factory\Psr17Factory;
use Rasuvaeff\OpenApiContract\Contract;
use Rasuvaeff\PropertyTesting\OpenApi\RequestCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\RequestMaterializer;
use Rasuvaeff\PropertyTesting\Random;

$contract = Contract::fromArray($document);
$operation = $contract->operation('pets.get');
$case = (new RequestCaseArbitrary())->forOperation($operation)->generate(new Random(42))->value;
$request = (new RequestMaterializer(new Psr17Factory(), new Psr17Factory()))->materialize($operation, $case);

$contract->validateRequest($request)->assertValid();
```

Case (`CaseData`, объявлен один раз psalm-типом на `ContractSuite` и
импортируется отовсюду) — JSON-compatible associative array с
`operationKey`, раздельными `path`, `query`, `headers`, `cookies`, `body`
(или `null`) и `misuse` (`null` для валидного кейса). Каждая `@api`-точка
входа, принимающая кейс — `checkValid()`, `checkNegative()`, `reproduce()`,
`redact()`, `RequestMaterializer::materialize()` — отвергает кейс без
ключа как `InvalidCase`, называя ключ. Form body хранит logical value,
а multipart body - deterministic boundary и data-only parts; binary payload
представлен как base64. Части multipart — только скаляры и binary: вложенные
объекты и массивы падают как `UnsupportedGeneration`; content type части —
умолчание OAS для схемы элемента, если Encoding Object не задал свой.
Часть под JSON media type несёт JSON-кодировку значения; `text/*` и
`application/octet-stream` — значение как есть; любой другой media type
части падает fail-closed. Заголовок, который Encoding Object требует у
части, несёт её `example`, `default` или литерал `x-openapi` — что первым
допускает его схема, — а иначе значение, взятое из этой схемы; обязательный
заголовок части, для которого значение не построить, падает fail-closed.
Required parameters и
request bodies присутствуют всегда; для optional parameters и JSON body
генерируются обе ветви - presence и absence. В нём нет credentials, поэтому
case можно сохранять в property corpus.

### `deepObject`

Query-параметр со `style: deepObject` и свойство формы, у которого этот стиль
указан в `encoding`, могут содержать списки, вложенные объекты и объединения,
как их пишет документ Stripe:

| Значение | На проводе |
|---|---|
| `['a', 'b']` | `expand[0]=a&expand[1]=b` |
| `['gt' => '5']` или `'5'` (объединение) | `created[gt]=5` или `created=5` |
| `[['price' => 'p', 'quantity' => 2]]` | `items[0][price]=p&items[0][quantity]=2` |

В `query` каждый лист — строка на любой глубине; форма хранит логические
значения. У трёх вещей нет собственной пары, и они не генерируются: пустой
список или объект внутри значения, член с пустым именем или со скобкой в имени
и строка, которая прочиталась бы как число или boolean, потому что схема
допускает на этом месте и то и другое. Multipart-часть в этом стиле отвергается.

### OpenAPI 3.2

- **`in: querystring`** — вся строка запроса как одно значение. Генерируется
  как тело запроса с тем media type, который объявлен в `content`: JSON, форма
  или текст под любым другим media type (строковая схема). В кейсе появляется
  ещё один ключ, `querystring: {name, mediaType, encoding: 'json'|'form'|'raw',
  value}`; его нет, если операция такой параметр не объявляет или кейс
  опустил необязательный. Отправленное значение никогда не даёт пустую строку
  запроса: контракт читает её как отсутствующий параметр.
- **`style: cookie`** — имя и значение идут как есть. Обычные строки
  генерируются из символов, допустимых в значении cookie, без `%` и `+`,
  которые PHP декодирует в `$_COOKIE`. Член enum, const или pattern сохраняет
  свои символы и отвергается только за `;`, управляющий символ или пробел на
  краю.
- **`QUERY`** считается безопасным методом; метод из `additionalOperations` —
  нет, ему нужен `allowUnsafeOperations()`.
- **`dataValue`** в Example Object читается так же, как `value`.
- **Последовательности** — `application/jsonl`, `application/x-ndjson`,
  `application/ndjson`, `application/json-seq`, `*+json-seq` и
  `text/event-stream`, в запросах и ответах. Тело кейса —
  `{mediaType, encoding: 'sequence', value}`, где `value` — список элементов;
  соблюдаются и `schema`, и `itemSchema`. В запросе всегда есть хотя бы один
  элемент: пустой payload контракт читает как отсутствие тела; ответ может быть
  пустым. У события всегда есть `data`, а кроме него только `event`, `id` и
  `retry`: остальные необязательные члены опускаются, обязательный отвергается.
  Тело с одной лишь строковой схемой — сырой текст.
- **Multipart по позициям** — тело `multipart/*`, кроме `multipart/form-data`,
  у которого есть `itemSchema`, или схема-массив, или
  `prefixEncoding`/`itemEncoding` без схемы. Тело — `encoding: 'multipart'` с
  `positional: true`; часть названа своей позицией (`"0"`, `"1"`), пишется без
  `Content-Disposition` и всегда с `Content-Type`.
- **`Set-Cookie`** со схемой-массивом отправляется по одной строке заголовка на
  значение.

Последовательность или multipart по позициям, схема которых отвергнута, рядом с
другим media type пропускается и попадает в отчёт `OperationCoverage`; операция
отвергается, только если другого тела нет.

Ошибки в значениях (`type`, `enum`, `const`, `boundary`, `length`, `format`,
`pattern`) портят первый элемент последовательности, если тело запроса
обязательно и JSON-тело не объявлено; `misuse.name` — член элемента или `$` для
элемента целиком. `json-syntax` строится только для JSON-последовательностей.
Элементы после `prefixItems`, части по позициям, `additional-properties` и
`media-type` не покрыты.

Query-credentials нельзя совместить с параметром `querystring`: всё, что к нему
дописано, становится частью его значения, поэтому `materialize()` бросает
`UnsupportedGeneration`.

Значение заголовка генерируется так, как его читает валидатор: как
отправлено, с обрезанными пробелами по краям. Генерируемые строки остаются
в printable ASCII без пробела; член enum или const оценивается целиком,
поэтому пробел внутри (`New York`) и obs-text (`žluť`) сохраняются, а член с
пробелом на краю, управляющим символом или — в списочном/объектном
заголовке — запятой отбрасывается; заголовок, ни один член которого
отправить нельзя, отвергается при компиляции. Path- или header-`pattern`,
ни одна строка которого не переживает провод, тоже отвергается при
компиляции; `+` в query остаётся `%2B` под `allowReserved` (сырой плюс —
пробел для любого читателя). Свойство стиля `form` с exploded object-схемой
генерируется без необъявленных членов: его плоские пары несут только
объявленные.

У пустого массива или объекта нет form-style представления на проводе
(RFC 6570 считает его неопределённым), поэтому materializer опускает такой
parameter или form-свойство, а генератор строит required array/object
parameters и required form-свойства непустыми.

Для object schemas поддерживаются `minProperties`, `maxProperties` и boolean-
или schema-valued `additionalProperties` в пределах generation budget.

Request target строится по первому effective server операции (приоритет
operation > path > root, server variables подставлены значениями по умолчанию
на стороне `openapi-contract`): относительный server вроде `/api/v1` даёт
path-only URI, который остаётся host-agnostic, абсолютный — абсолютный URI
(`https://api.example.com:8443/v2/pets/42`). `withBaseUri()` подменяет
объявленный server явным `scheme://host[:port][/base]` или root-relative
`/base` для окружения потребителя; последнее слово остаётся за контрактом:
абсолютный override, противоречащий всем объявленным servers, не матчится
молча, а даёт `request.server.mismatch` при валидации. Credentials
применяются после выбора URI и не могут изменить scheme или host.

```php
$local = (new RequestMaterializer($factory, $factory))->withBaseUri('/v1');
```

Конструктивное подмножество `not` поддерживает исключения через `const`, `enum`
и `type`; остальные negative assertions остаются fail-closed с
`UnsupportedGeneration`.

Параметры генерируются для провода. OAS 3.0 `nullable` из схемы параметра
убирается («null» optional-параметра — это его ветвь отсутствия, а required
его нести не может) вместе с `null`-членами `enum` и ветвью
`{type: "null"}` в `anyOf`/`oneOf` OAS 3.1: `anyOf: [{type: array}, {type: "null"}]`
отправляется как массив. Исключение — объединение объекта и `null`: контракт читает
его как одно значение, поэтому отправляется только `null`. Path-параметр никогда не
покидает свой сегмент шаблона: каждая строка его значения генерируется
непустой и без `/` и `\`, непереносимые члены `enum` отбрасываются, а format
`uri`/`uri-reference`/`url` падает fail-closed. Request body генерируется по
request-направлению схемы — `readOnly`-свойства уходят из `properties` и
`required` так же, как их отбрасывает валидатор контракта, — и примеры из
документа теряют `readOnly`-члены тем же способом.

### Поддерживаемые keywords схемы

| Keyword | Генерация |
|---|---|
| `type` (один или список), `const`, `enum`, `nullable` (OAS 3.0) | поддержано; список типов — взвешенное объединение; член `enum` и `const` проверяются по соседним keywords (`{integer, maximum: 5, enum: [1, 100]}` даёт только `1`), а `const` или `enum`, от которых они ничего не оставляют, падают fail-closed |
| аннотации: `description`, `title`, `$comment`, `deprecated`, `example`, `examples`, `default`, `externalDocs`, `xml`, `discriminator`, `x-*` | ничего не ограничивают: схема из одних аннотаций допускает любое значение, как `{}` |
| `minimum`, `maximum`, `exclusiveMinimum`/`exclusiveMaximum` (boolean из OAS 3.0 и число из OAS 3.1), `multipleOf` | поддержано; числовая исключающая граница рядом с включающей выполняется более тесной из двух, а integer над дробной исключающей границей начинается со следующего целого (`exclusiveMinimum: 0.5` даёт от 1); необъявленная граница — ±1000, а граница, объявленная только с одной стороны и лежащая за этим окном, берёт другую сторону в 2000 от себя (`minimum: 1900` даёт 1900–3900); дробная граница у integer округляется внутрь, открытая граница отступает на соседний double; float пишется на провод так, как его пишет `json_encode`, а десятичное кратное — как десятичное число, которое оно означает (`64.1`, никогда `64.10000000000001`), — так его судит контракт с 0.12.1; граница настолько широкая, что кратным нужно больше 15 значащих цифр, которые double передаёт точно, падает fail-closed |
| `minLength`, `maxLength` (не более 64, или не более `minLength`, если он больше), `pattern` (подмножество PCRE) | поддержано |
| `format`: `uuid`, `email`, `ipv4`, `ipv6`, `hostname`, `uri`, `uri-reference`, `url`, `date`, `date-time`, `time`, `duration`, `password` (аннотация) | поддержано; окно длины, которое format не может удовлетворить, или `pattern` вместе с проверяемым format падают fail-closed |
| любой другой `format`, который контракт считает аннотацией (`phone`, `byte`, `binary`, собственный формат документа) | поддержано как обычная строка, в том числе с `pattern` — ответ даёт `SchemaCheck::assertsFormat()` из `openapi-contract`, а не список здесь; формат, который контракт проверяет, а генератора для него в пакете нет (`iri`, `idn-email`, `json-pointer`, `regex`, …), падает fail-closed |
| `items`, `minItems`, `maxItems` (не более 16, или не более `minItems`, если он больше), `uniqueItems` | поддержано; `uniqueItems` над конечным доменом элементов меньше `minItems` падает fail-closed |
| `properties`, `patternProperties`, `propertyNames`, `required`, `minProperties`, `maxProperties` (не более 16, или не более `minProperties`, если он больше), `additionalProperties` (boolean или схема) | поддержано; обязательный член, который никто не описал, берёт значение из `additionalProperties`; ключи pattern генерируются из объявленных regex, значения удовлетворяют всем совпавшим схемам, кардинальность выполняется по построению |
| `readOnly` (requests), `writeOnly` (responses) | отбрасываются по направлению |
| `anyOf`, `oneOf` (доказуемо непересекающиеся ветви — по объявленному типу, или объекты, различимые попарно: член, который требует один из них, не имеет общих значений с тем же членом другого, запрещён там или может быть там опущен; в том числе через `allOf` и `$ref` в `$defs`, а `discriminator` рядом влияет только на отчёт об ошибке, как его читает контракт; либо одна ветвь `integer` рядом с одной `number`: значение остаётся, только если его допускает ровно одна, а `multipleOf` number-ветви судит собственный `SchemaCheck::isMultipleOf()` контракта); утверждения рядом с ними входят в каждую ветвь, поэтому `anyOf: [{required: [a]}, {required: [b]}]` рядом с `properties` работает; `allOf` (сливаемые ветви: аннотации переносятся, а не сливаются; утверждение рядом с `allOf` — `nullable` OAS 3.0 или поднятый `type` в форме, в которую контракт компилирует 3.1 `$ref` с соседями, — входит в конъюнкцию; одна и та же граница `minimum`/`maximum`/длины/количества в двух ветвях выполняется более строгой; ветвь, ограничивающая `additionalProperties`, обязана объявлять все свойства соседей) | поддержано; пустое значение `anyOf`/`oneOf`/`if`, ветви которого объявляют object и не объявляют array, кодируется как `{}` |
| `not` с `const`, `enum` или `type` | поддержано; `not`, исключающий каждый объявленный тип, падает fail-closed; пустой `[]` берёт тип (array или object) из схемы, поэтому `not: {type: object}` никогда не пропускает `{}` |
| `$defs` + локальный `$ref` (`#/$defs/…`) — скомпилированная контрактом форма схемы, ссылающейся на саму себя: дерево, чьи `children` тоже деревья | поддерживается; def разворачивается на три уровня под корнем и заканчивается листом, который опускает рекурсивный член (необязательное свойство пропущено, массив, которому можно быть пустым, пуст, ветка выбора пропущена, nullable-значение равно `null`); определения, которые ссылаются друг на друга так широко, что разворачивание каждого пути не закончилось бы (любой ответ Stripe), разворачиваются на один уровень, а в их списках не больше двух элементов либо `minItems`; def, единственный путь вниз которого — обязательный член, равный самому def, не имеет конечного экземпляра и fail-closed; `$ref` куда-либо кроме собственных `$defs` схемы — fail-closed |
| `if`/`then`/`else` (включая boolean schemas и вложенные conditionals) | поддержано; значения конструктивно строятся для обеих достижимых веток и проверяются собственным `SchemaCheck` контракта; невыполнимая ветка пропускается, а conditional без единой производимой ветки падает fail-closed |
| `prefixItems` с `items`/`minItems`/`maxItems`, `contains` с `minContains`/`maxContains`, `unevaluatedItems` | поддержано для ограниченных конструктивных массивов; `contains` строит matching-элементы по построению, `prefixItems` — каждую позицию tuple; сочетания с `uniqueItems` или конфликтующими applicator падают fail-closed |
| `dependentRequired`, `dependentSchemas`, `unevaluatedProperties` | поддержано для ограниченных обычных object; комбинации присутствия строятся явно, closure становится политикой дополнительных свойств; conditional/union/pattern вне этого подмножества падают fail-closed |

Каждая невыполнимая комбинация, которую компилятор способен распознать,
отвергается при компиляции; то, что остаётся вероятностным (`pattern`, редко
попадающий в окно длины), всплывает как `GenerationExhausted` из бюджета
генератора.

## Credentials для security

Security requirements наследуются операциями; явный пустой список `security`
означает anonymous access, а пустой requirement object (`{}`) - anonymous
alternative. `SecuritySelector` пробует alternatives в порядке
документа через `CredentialsProviderInterface`; provider может отклонить одну
alternative исключением `CredentialsUnavailable`:

```php
$selection = (new SecuritySelector())->select($operation, $credentials);
$request = (new RequestMaterializer($requests, $streams))->materialize(
    $operation,
    $case,
    $selection['credentials'] ?? null,
);
```

`Credentials` принимает обычную строку или список строк для каждого значения
header, query и cookie. Публичные maps нормализуются в списки. Credentials
применяются только во время materialization, поэтому секреты не попадают в
case и сохранённые property examples:

```php
$credentials = new Credentials(
    headers: ['Authorization' => 'Bearer token'],
    query: ['tenant' => ['public', 'fallback']],
);
```

`NegativeRequestCaseArbitrary` предоставляет конструктивные negative-категории.
`forOperation()` удаляет один обязательный query, header, cookie, querystring или body
и записывает `misuse.kind = 'missing-required'`. Path-параметр целью не
бывает: его пропуск оставляет в request target литерал шаблона, который
`string`-схема принимает, так что отсутствие ненаблюдаемо. Это единственная категория,
которой нужен обязательный компонент: каждая категория значений ниже
записывает неверное значение в кейс, поэтому необязательный параметр,
который валидный кейс опустил, в негативном присутствует и проверяется по
своей схеме ровно как обязательный; параметры перебираются в порядке
объявления.
В параметре `querystring` категории значений ломают один член верхнего уровня
формы или JSON-объекта (`misuse.name` — имя члена) либо всё значение, если это
JSON-скаляр, JSON-список или текст (`misuse.name` — имя параметра).
`typeMismatchForOperation()` заменяет один scalar-параметр типа
`integer`/`number`/`boolean`/`null` заведомо неверным wire-значением и записывает
`misuse.kind = 'type'`. `enumMismatchForOperation()` аналогично выбирает
значение вне scalar enum и записывает `misuse.kind = 'enum'`, а
`constMismatchForOperation()` — значение, отличное от scalar
`const`, с `misuse.kind = 'const'`.
`boundaryMismatchForOperation()` заменяет один
`integer`/`number`-параметр wire-значением сразу за границей
`minimum`/`maximum` (с учётом exclusive границ, boolean или числовых) и записывает
`misuse.kind = 'boundary'`.
`lengthMismatchForOperation()` заменяет один string-параметр
значением с длиной сразу за границей `minLength`/`maxLength` и записывает
`misuse.kind = 'length'`.
`formatMismatchForOperation()` заменяет один string-параметр
фиксированным значением, доказуемо нарушающим его `format`, и записывает
`misuse.kind = 'format'`. Witness есть для одиннадцати форматов — `uuid`,
`email`, `ipv4`, `ipv6`, `hostname`, `uri`, `uri-reference`, `date`,
`date-time`, `time`, `duration`; `url` среди них сознательно нет, потому что
validation backend его не ассертит. Формат, который контракт считает
аннотацией (`phone`, `byte`, собственный), опровергать нечем, и он не
называется. Формат, который контракт проверяет, но witness'а для него нет
(`iri`, `idn-email`, …), случая не даёт: отказ называет его по имени, так что
ограничение, оставшееся непроверенным из-за отсутствия witness'а, видно, а не
молчит, — и правильный ответ на это issue в этом репозитории, а не правка
документа.
`patternMismatchForOperation()` заменяет один string-параметр
найденным поиском значением, доказуемо нарушающим его `pattern`, и записывает
`misuse.kind = 'pattern'`. Оракул — сам pattern: ограниченные кандидаты
(образцы из алфавита и мутации принятого значения) проверяются `preg_match()`
с тем же regex, который компилирует validation backend. Witness остаётся
внутри окна `minLength`/`maxLength`, а ошибка PCRE или исчерпанный бюджет
кандидатов/времени отвергаются fail-closed, без угадывания.

Каждая категория значений *проверяется*, а не заявляется. Кандидат-witness
оставляется, только если схема свойства его отвергает, а та же схема без
ключевых слов категории — принимает; проверка идёт через
`Contract::accepts()`, то есть witness судят те же правила, которые будут
судить сгенерированный запрос. Категория, у которой ни один кандидат не прошёл
проверку, для этой цели неконструируема — и операция просто не получает случая
такого вида вместо случая, чьё имя врёт о том, какое утверждение отвергло
запрос.

Два следствия стоит знать. `format` рядом с границей
`minLength`/`maxLength` теперь даёт случай всякий раз, когда фиксированный
witness помещается в окно, — самая частая строковая форма в реальном документе
раньше не получала ни `format`-случая, ни `length`. И witness, который
нарушил бы второе ключевое слово, отвергается даже там, где в схеме ничего не
было записано как конфликтующее: строка-маркер не может противоречить `enum`
из целых чисел, не противореча заодно типу, — поэтому категории `enum` и
`const` предлагают типизированные альтернативы, а проверка выбирает ту, что
кусает ровно один раз.

`additionalPropertyForOperation()` добавляет одно необъявленное свойство в
JSON object body со схемой `additionalProperties: false` и
записывает `misuse.kind = 'additional-properties'` с именем добавленного
свойства.
`mediaTypeMismatchForOperation()` оставляет schema-валидное JSON body, но
отправляет его с необъявленным Content-Type и записывает
`misuse.kind = 'media-type'`; операции с wildcard media types отвергаются
fail-closed.
`partContentTypeMismatchForOperation()` оставляет валидное multipart body, но
отправляет одну обязательную часть с media type, который её
`encoding.contentType` не допускает, и записывает
`misuse.kind = 'part-content-type'` с именем части; часть без объявленного
`contentType`, необязательная часть и часть с wildcard пропускаются в пользу
следующей объявленной, а операция, для которой не осталось кандидата,
отвергается fail-closed — как и body, способное поехать более чем одним media
type: его список частей определяется выбором генератора, а не документом. Это единственная категория, способная увидеть валидатор, который
читает `encoding.contentType` и игнорирует его: пренебрежение ключевым словом
fail-open, поэтому любой валидный кейс проходит в обоих случаях.
`malformedJsonForOperation()` заменяет JSON body сырым
malformed-payload (`encoding: 'raw'`) под объявленным media type и записывает
`misuse.kind = 'json-syntax'`.
Семь категорий значений тела — `bodyTypeMismatchForOperation()`,
`bodyEnumMismatchForOperation()`, `bodyConstMismatchForOperation()`,
`bodyBoundaryMismatchForOperation()`, `bodyLengthMismatchForOperation()`,
`bodyFormatMismatchForOperation()` и `bodyPatternMismatchForOperation()` —
перезаписывают одно верхнеуровневое свойство JSON body (или
его скалярный корень, названный `$`) значением, которое его схема доказуемо
отвергает, теми же witness'ами, что и параметрические категории выше (плюс
`minItems`/`maxItems` для массивов), и записывают kind параметра с
`misuse.location = 'body'` и именем свойства в `misuse.name`. Ищется схема
в направлении запроса, поэтому `readOnly`-свойство никогда не выбирается;
свойства перебираются в порядке объявления; `not`-схемы и объединения
типов пропускаются (свойство с OAS 3.0 `nullable` сохраняет кейсы, которые
дают его остальные ключевые слова — `null` допущен в дополнение к ним, а не
вместо); body, объявленное под несколькими media type, мутируется только в
JSON-варианте. Вложенные свойства пока не
достигаются.

Body не обязано быть обязательным: каждая категория, которая его ломает,
всегда его отправляет, а отправленное body проверяется. Обязательное body нужно
только для `missing-required`.

Если у операции нет JSON body, семь категорий значений и
`additionalPropertyForOperation()` ломают body
`application/x-www-form-urlencoded`. Цель — скалярное поле,
записанное одной парой, а witness — текст, как у параметра. Список, объект,
поле с `encoding` `style: deepObject` или с `contentType` и числовое имя не
трогаются. Форма, которая называет поля через `patternProperties`, не получает
лишнего свойства.

Если их не принимает ни одно body, `additionalPropertyForOperation()` и
`malformedJsonForOperation()` ломают параметр `querystring`: необъявленное поле
закрытой формы или JSON-объекта и JSON-текст, который не разбирается. В body,
которое OAS 3.2 читает по элементам, необъявленное поле попадает в первый
элемент (поток событий его отбрасывает, поэтому такого кейса у него нет), а
`partContentTypeMismatchForOperation()` меняет тип первой части multipart,
читаемого по позициям; `misuse.name` тогда равен `"0"`.

Такие request
должны отвергаться contract validation до
вызова transport; остальные negative-категории появятся только вместе с
отдельным invalidation oracle.

Неподдерживаемые schema assertions и request bodies любого другого media type
бросают `UnsupportedGeneration`; они не расширяются молча до произвольных
строк. Body `text/plain` или `application/octet-stream` отправляется как есть
(`encoding: 'raw'`, непустая UTF-8 строка): непрозрачно, если media type не
объявляет схему, иначе как строковое значение string-схемы (`format: binary`
читается как аннотация, которой он и является), а под любой другой схемой —
отказ: контракт не может судить по ней недекодированный payload. Такой body
выбирается наравне с любым другим медиатипом операции, так что операция,
принимающая JSON и `text/plain`, проверяется через оба (0.22.0; раньше raw
body генерировался, только если у операции не было JSON-, form- или
multipart-медиатипа). Raw-медиатип, схема которого отвергнута, рядом с другим
body пропускается, как нераспознанный медиатип, и отвергает операцию, только
если он единственный.
Отказ по схеме называет операцию и параметр или body, которые компилировал
(`Unsupported OpenAPI schema generation for operation "pets.list", query
parameter "limit": minLength exceeds maxLength`). Отказ бросает
`forOperation()`, а не последующий draw: media type части, которую генератор
не умеет записать, `Content-Type` или заголовок части, которые не несёт ни
одно HTTP-поле, параметр любого стиля, кроме `deepObject`, с
вложенным объектом или списком и заголовок ответа,
объявленный объектом, известны из документа.

### Исключения

Каждое исключение пакета реализует маркер-интерфейс
`OpenApiPropertyTestingException`, так что `catch (OpenApiPropertyTestingException)`
ловит всё, что пакет сообщает; SPL-родитель у каждого сохраняется.

| Исключение | Родитель | Когда |
|---|---|---|
| `UnsupportedGeneration` | `InvalidArgumentException` | документ использует возможность вне матрицы поддержки |
| `InvalidCase` | `InvalidArgumentException` | рукописный кейс не имеет экспортируемой формы, нацелен на другую операцию, или валидная/негативная проверка получила кейс другого вида |
| `InvalidConfiguration` | `InvalidArgumentException` | аргумент конфигурации некорректен: base URI, политика rejection или redaction, credentials, security requirement, число прогонов, значение `PROPERTY_*` |
| `SuiteConfigurationError` | `LogicException` | suite или transport просят работать в форме, которую конфигурация не допускает |
| `CheckFailed` | `RuntimeException` | встроенная проверка увидела нарушение контракта (`$result` хранит результат валидации) |
| `OperationPropertyFailed` | `RuntimeException` | фаза `OperationProperty::check()` фальсифицирована |
| `CredentialsUnavailable` | `RuntimeException` | credentials provider не может удовлетворить альтернативу |
| `CoverageIncomplete` | `RuntimeException` | выбранная операция не выполнила ни одного trial |

## Transports

Исполнение всегда явно задаётся пользователем. Для closure используется
`CallableTransport`, для in-process PSR-15 handler - `Psr15Transport`:

```php
use Rasuvaeff\PropertyTesting\OpenApi\Psr15Transport;

$transport = new Psr15Transport(
    $handler,
    $serverRequestFactory,
    afterRequest: static fn() => $stateResetter->reset(),
);
$response = $transport->send($request);
```

Transport не выполняет сетевой I/O за пределами переданного callable или
PSR-15 boundary. Исключение transport пробрасывается вызывающему коду без
преобразования. Необязательный hook `afterRequest` вызывается ровно один раз в
`finally`, в том числе когда handler бросает исключение. Для Yii worker передайте
через hook вызов `Yiisoft\Di\StateResetter::reset()`, переиспользуя загруженные
runner и handler; не создавайте runner для каждого сгенерированного request.

`Psr15Transport` отдаёт handler'у то, что заполнил бы SAPI: query-параметры
из URI, cookie-параметры из заголовка `Cookie`, parsed body для
`application/x-www-form-urlencoded` и `multipart/form-data` (семантика
`parse_str()` для имён, так что `tags[]` становится списком) и — когда
четвёртым и пятым аргументами конструктора переданы `StreamFactoryInterface`
и `UploadedFileFactoryInterface` — uploaded files для multipart-частей с
filename (materializer именует каждую binary-часть `filename="<part>"`). Без
фабрик файловые части не попадают в parsed body и uploaded files не
прикладываются. Тело, которое не нужно разбирать (JSON, сырые байты),
транспорт не читает вовсе: seekable-поток перематывается, non-seekable
передаётся нетронутым. Form- или multipart-тело в non-seekable потоке
буферизуется в новый seekable-поток через `StreamFactoryInterface`; без
фабрики транспорт бросает `LogicException`, а не отдаёт handler'у
исчерпанный поток.

```php
$transport = new Psr15Transport($handler, $psr17, null, $psr17, $psr17);
```

Requests материализуются против `servers` самого документа (или override из
`baseUri()`). Транспорт с настоящим сетевым I/O отправит сгенерированный
трафик туда, куда укажет недоверенный документ; чужие контракты гоняйте
только через in-process или callable transports либо прибивайте цель через
`baseUri()`.

## Suite

`ContractSuite` — framework-neutral модель suite: явный выбор операций,
transport, optional credentials и встроенные per-trial checks.

```php
use Rasuvaeff\PropertyTesting\OpenApi\ContractSuite;

$suite = ContractSuite::fromContract($contract, $requestFactory, $streamFactory)
    ->operations(['pets.get'])
    ->transport(new Psr15Transport($handler, $serverRequestFactory));

$case = $suite->validCases('pets.get')->generate(new Random(42))->value;
$suite->checkValid('pets.get', $case);
```

Ключ операции — это её `operationId` в том написании, что в документе:
`'pets.get'` выше — `operationId`, а не `<id>.<method>`. Неизвестный ключ
бросает `UnknownOperation`, и сообщение перечисляет ключи, которые в
документе есть.

Selection по умолчанию пуст. `operations()` добавляет явные operation keys,
`allSafeOperations()` — opt-in для всех GET/HEAD/QUERY операций, `exclude()` удаляет
ключи. Операция с unsafe HTTP-методом должна быть указана явно **и** включена
через `allowUnsafeOperations()`; selection с unsafe операцией без этого gate
бросает `SuiteConfigurationError`, а не фильтрует её молча.

`baseUri()` materialize-ит каждый request против явного base URI вместо
объявленного server операции — root-relative `/v1` оставляет in-process
запросы host-agnostic, когда документ объявляет production host, а абсолютный
override обязан совпадать с объявленным server, иначе `checkValid()` падает
с `request.server.mismatch` ещё до transport.

`checkValid()` materialize-ит case (применяя credentials, выбранные через
настроенный `CredentialsProviderInterface`), требует валидности request до
transport, отправляет его и падает с `CheckFailed` на 5xx статусе или
неконформном exchange. Объявленный не-JSON response (`text/plain`,
`application/octet-stream`, ...) — не нарушение: `openapi-contract` считает
его непрозрачным без схемы и проверяет сырое тело по строковой схеме;
сообщается только не-JSON media type со схемой, которую он не может
проверить, — как `response.body.unsupported`. Присутствующие
response-заголовки со `schema` тоже входят в проверку exchange:
`openapi-contract` декодирует их стилем `simple` и валидирует значение, так
что сервер, ответивший `X-RateLimit-Remaining: banana` на заголовок
`type: integer`, падает с `response.header.schema`. `checkNegative()`
требует `misuse` metadata и invalid-статус case до transport, после чего
проверяет, что invalid input не приводит к 5xx. Более строгий oracle —
opt-in `RejectionPolicy`: из OpenAPI `invalid -> 4xx` не следует:

`CheckFailed`, брошенный из-за validation result, хранит его в `$result` и
рендерит в сообщении каждое нарушение через `ValidationResultFormatter` из
`openapi-contract` — operation, code, location, instance path, spec pointer,
ограниченные expected/actual — детерминированно, с редактированием actual
для header, cookie, query и secret-подобных путей. `OperationPropertyFailed`
несёт этот текст как причину, так что упавшая фаза показывает полную
диагностику без разбора объектов:

```text
Exchange for operation "pets.get" violates the contract
OpenAPI contract validation failed with 1 violation(s)
1. code: "response.body.schema"
   operation: "pets.get"
   location: "body"
   instancePath: "/name"
   specPointer: "/components/schemas/Pet"
   expected: {"type":"string"}
   actual: null
   message: "..."
```

```php
use Rasuvaeff\PropertyTesting\OpenApi\RejectionPolicy;

$suite = $suite->rejectionPolicy(
    RejectionPolicy::rejectWith('4XX')->forOperation('legacy.get', 200),
);
```

С настроенной policy `checkNegative()` дополнительно падает, когда статус
ответа не совпадает ни с default selectors, ни с per-operation override
(точные коды или `NXX`-диапазоны).

`negativeCases()` — взвешенный выбор среди всех negative-категорий,
конструктивно поддержанных операцией; операция без единой constructible
категории бросает `UnsupportedGeneration`.

`exampleCases()` строит именованные валидные cases из собственных
`example`/`examples` документа (`DocumentExamples`): каждый parameter и
request body отдают свои именованные примеры (map `examples` из Example
Objects с `value`, а в OAS 3.2 и с `dataValue`) и один безымянный (`example`, затем `example` Schema
Object, затем первый элемент его списка `examples`). На каждое уникальное
имя примера по всем частям строится один case, плюс case с именем `example`,
если хоть одна часть объявляет безымянный пример; часть без примера под
данным именем берёт свой безымянный, а без него — значение детерминированного
базового case с фиксированным seed. Результат одинаков при любом
`PROPERTY_SEED`, JSON-compatible и не содержит credentials. Example Objects
только с `externalValue` или `serializedValue` и multipart body ничего не дают; пример, который
нельзя представить как wire value (вложенный объект в parameter), бросает
`UnsupportedGeneration`. Cases здесь не валидируются — пример, нарушающий
собственную схему, падает в `checkValid()` до transport как любой другой
case: диагностируемый дефект документа, а не молча пропущенный пример.

`reproduce()` рендерит один case как redacted curl-команду. Credentials там
не применяются никогда, поэтому секреты provider-а не могут утечь по
построению; `RedactionPolicy` дополнительно редактирует названные headers,
query-параметры, cookies и dot-separated JSON body paths поверх дефолтного
набора заголовков (`Authorization`, `Proxy-Authorization`, `Cookie`,
`Set-Cookie`), который сверяется с собственными заголовками кейса.
Cookie-параметры policy называет по одному, так что остальная часть
отрендеренной строки `Cookie` остаётся читаемой. Для параметра
`querystring` в `queryParameters` указывают имя самого параметра (скрывает всё
значение) или имена его членов верхнего уровня. Путь в теле применяется к
каждому элементу последовательности. Body preview ограничен по байтам и
никогда не режет UTF-8 последовательность пополам.

`redaction()` задаёт policy один раз на suite: её рендерит `reproduce()` по
умолчанию и через неё `OperationProperty` печатает minimal case
фальсифицированной фазы, так что секрет из заголовка `X-Api-Key`,
query-параметра или body-члена не появится ни там, ни там. `redact()`
возвращает кейс с применённой policy, форма сохранена.

```php
use Rasuvaeff\PropertyTesting\OpenApi\RedactionPolicy;

$suite = $suite->redaction(new RedactionPolicy(headers: ['X-Api-Key'], bodyPaths: ['owner.card']));

echo $suite->reproduce('pets.get', $case);                       // настроенная policy
echo $suite->reproduce('pets.get', $case, new RedactionPolicy()); // один вызов, другая policy
$printable = $suite->redact($case);
```

### Покрытие негативной фазы

`negativeCoverage()` отвечает по каждой выбранной операции, какие misuse
негативная фаза способна построить и почему не строит там, где не строит.
Ответ вычисляется из документа — ничего не генерируется.

```php
$suite->negativeCoverage();
// [
//   'verified.get' => [
//     'covered' => [
//       ['kind' => 'missing-required', 'location' => 'query', 'name' => 'email'],
//       ['kind' => 'enum',             'location' => 'query', 'name' => 'grade'],
//       ['kind' => 'format',           'location' => 'query', 'name' => 'email'],
//     ],
//     'skipped' => [
//       ['kind' => 'boundary', 'side' => 'parameter',
//        'reason' => 'Operation "verified.get" has no numeric parameter with a constructible boundary mismatch'],
//     ],
//   ],
// ]
```

Категорию определяет пара «kind + сторона» (`request`, `parameter`, `body`):
`format` — это одна категория над параметрами и другая над телом.

Это нужно потому, что зелёный сьют выглядит одинаково и когда категория
генерируется, а приложение её корректно отвергает, и когда категория никогда
не строилась, — именно так ручной тест «`per_page > maximum` → 422» удаляется
под предлогом «негативная фаза строит этот случай сама», когда она его не
строит. Заассертите перечень — и предпосылка перестанет быть невидимой:

```php
Assert::same($suite->negativeCoverage(), $expected);
```

Каждую категорию можно взять и отдельно:
`NegativeRequestCaseArbitrary::categoriesForOperation()` возвращает все
конструируемые категории по имени, в том порядке, в котором их взвешивает
`anyForOperation()` — объединение, из которого берёт `negativeCases()`. Ключ —
misuse kind, а для семи body-категорий значений — `body-` плюс kind
(`body-type` … `body-pattern`): их `misuse.kind` совпадает с параметрическими
двойниками.

```php
$negative = new NegativeRequestCaseArbitrary();
array_keys($negative->categoriesForOperation($operation));
// ['missing-required', 'type', 'additional-properties', 'media-type', 'json-syntax', 'body-type']
$any = $negative->anyForOperation($operation); // то, что берёт ContractSuite::negativeCases()
```

### Покрытие генерации

`generationCoverage()` — двойник `negativeCoverage()` для валидной фазы: для
каждой выбранной операции `supported: true` или `supported: false` с отказом,
который бросил бы `OperationProperty::check()`, — известно из документа без
единого draw, так что неподдерживаемая операция находится до прогона, а не
им.

```php
$suite->generationCoverage();
// [
//   'pets.list' => ['supported' => true, 'reason' => null],
//   'pets.scan' => ['supported' => false, 'reason' => 'Unsupported OpenAPI schema generation for operation "pets.scan", query parameter "n": format "iri" is outside the supported format subset'],
// ]
```

Сэмплирование `negativeCases()` с подсчётом `misuse` восстанавливает часть
того же ответа, но не может доказать отрицание — категория, не встретившаяся
за 300 прогонов, может появиться на 10 000, — и не говорит, почему её нет.
Причина в `skipped` говорит: неподдерживаемый `format`, wildcard-медиатип,
тело, которому нечем противоречить.

## Генерация responses

Для тестирования API-клиента без живого трафика пакет генерирует ответы,
которые документированный провайдер может вернуть — и те, которые не должен:

```php
use Rasuvaeff\PropertyTesting\OpenApi\NegativeResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseCaseArbitrary;
use Rasuvaeff\PropertyTesting\OpenApi\ResponseMaterializer;

$case = (new ResponseCaseArbitrary())->forOperation($operation, 200)->generate(new Random(42))->value;
$response = (new ResponseMaterializer($responseFactory, $streamFactory))->materialize($operation, $case);
$contract->validateResponse('payments.get', $response)->assertValid();
```

`ResponseCaseArbitrary::forOperation()` принимает явный конкретный статус;
Response Object — тот, к которому его резолвит контракт (точный код, затем
`NXX`, затем `default` — тот же выбор, что в `validateResponse()`, через
`Operation::responseFor()`). Required response headers присутствуют всегда,
optional берут обе ветви, JSON body генерируется без `writeOnly`-свойств.
`ResponseMaterializer` пишет значения заголовков `simple`-стилем, как и
request-заголовки, — как отправлено, список через запятую, — а генератор
не пускает в них управляющий символ и запятую внутри элемента, так что до
PSR-7-фабрики не доходит ни то, ни другое.
`ResponseCaseData` JSON-compatible и corpus-safe, как и request-аналог.
Медиатип `text/plain` или `application/octet-stream` в ответе получает raw
body по тем же правилам, что и request body, и выбирается наравне с первым
JSON-медиатипом, если ответ объявляет оба; misuse тела по-прежнему пишется
только поверх JSON-значения. Необъявленный статус, required header без схемы и body без
того и другого падают как `UnsupportedGeneration`. `ResponseMaterializer`
отвергает рукописный case без ключа или с ключом неверного типа через
`InvalidCase`, называя его.

`NegativeResponseCaseArbitrary` конструктивно мутирует валидный case:
`undeclared-status`, `missing-required` header и body-категории
`missing-required`, `type`, `enum`, `const`, `boundary`, `length`, `pattern`
(через тот же bounded `preg_match()`-оракул, что и у requests),
`additional-properties`, `media-type`, `json-syntax` и `format` — на
top-level свойствах объекта или на скалярном/массивном корне body
(`misuse.name` = `$`). `forOperation()` (он же `anyForOperation()`, как на
стороне requests) — взвешенное объединение всех конструируемых категорий;
`categoriesForOperation()` возвращает их по имени (header-вариант
`missing-required` — `missing-required-header`), а `coverageForOperation()`
перечисляет, что достигает каждая, и почему остальные не достигают ничего, —
как `negativeCoverage()` для requests. Каждый case доказуемо невалиден по
`Contract::validateResponse()`, `misuse` переживает shrinking, категория без
конструируемого witness падает fail-closed. Валидные cases прогоняйте через
decoder клиента (documented optional fields, enum states), невалидные —
чтобы доказать, что клиент отвергает malformed provider payload, а не
маппит его.

## Интеграция с test runner'ами

`OperationProperty` — framework-neutral runner-поверхность: операция — это
отдельный test case, а каждый сгенерированный request — property trial. Она
работает без изменений под Testo и PHPUnit, потому что ни одной стороне не
нужны framework-хуки: data provider — обычный статический метод, а проверка —
обычный вызов:

```php
use Rasuvaeff\PropertyTesting\OpenApi\OpenApiOperations;
use Rasuvaeff\PropertyTesting\OpenApi\OperationProperty;

#[Test]
final class ApiContractTest
{
    #[DataProvider('operations')]
    public function operationConforms(string $operationKey): void
    {
        OperationProperty::check(self::suite(), $operationKey, runs: 100);
    }

    /** @return iterable<string, array{string}> */
    public static function operations(): iterable
    {
        return OpenApiOperations::keys(self::suite());
    }
}
```

`check()` всегда выполняет valid-фазу, а negative-фазу — когда у операции
есть хотя бы одна конструктивная misuse-категория. Falsified-фаза бросает
`OperationPropertyFailed` с ключом операции, фазой, seed, shrunk minimal case
и redacted curl-репродьюсером. Сообщение печатает minimal case через
`redaction()`-policy suite; `$counterExample` хранит его как сгенерирован.

Валидная фаза начинается с примеров документа (`exampleCases()`): они
выполняются до replay корпуса и random-фазы при любом seed и числе прогонов,
поэтому point fault, описанный самим документом — один конкретный id, на
котором сервер падает, — находится на первом прогоне, а не по везению.
Упавший пример бросает `OperationPropertyFailed` с его именем в `$example`,
case без shrinking, `runsBeforeFailure` равным нулю и тем же curl reproducer:

```text
Operation "pets.get" failed the valid phase on document example "legacy": Operation "pets.get" responded with server error status 500
Case: {"operationKey":"pets.get","path":{"id":"7"},...}
Reproduce: curl -X GET '/pets/7?verbose=true'
```

Паритет проверяется в CI: `composer build` гоняет PHPUnit-фикстуру
(`tests/PhpUnit/`, `composer test:phpunit`) рядом с Testo-сьютом; фикстура
проходит без изменений на PHPUnit 11.5, 12 и 13.

Environment-паритет с адаптерами property-testing: `PROPERTY_RUNS`
переопределяет число прогонов, `PROPERTY_SEED` фиксирует seed, если явный
аргумент `seed:` не передан (закреплённый seed также отключает corpus
replay), а `PROPERTY_DB` задаёт directory-backed regression corpus или общий
Redis corpus. Формат DSN: `redis://host[:port][/key-prefix]`, prefix по умолчанию
`property-testing:corpus:`. Нужен `ext-redis` или `predis/predis`; соединение
открывается лениво, а неизвестные схемы завершаются fail-closed.

## Отчёт о покрытии

`OperationCoverage` отвечает на вопрос, который первый прогон оставляет
открытым: какие из выбранных операций реально выполнили хотя бы один trial.
К suite прикрепляется одна запись, которой владеет вызывающий код; каждый
trial `checkValid()`/`checkNegative()` записывает ключ операции и наблюдаемый
статус ответа, а `coverageReport()` ограничивает запись разрешённой выборкой:

```php
use Rasuvaeff\PropertyTesting\OpenApi\OperationCoverage;
use Testo\Lifecycle\AfterClass;

#[Test]
final class ApiContractTest
{
    private static ?OperationCoverage $coverage = null;

    #[DataProvider('operations')]
    public function operationConforms(string $operationKey): void
    {
        OperationProperty::check(self::suite(), $operationKey, runs: 100);
    }

    #[AfterClass]
    public static function reportCoverage(): void
    {
        $report = self::suite()->coverageReport();
        file_put_contents(__DIR__ . '/../build/openapi-coverage.json', $report->toJson());
        $report->assertComplete();
    }

    private static function suite(): ContractSuite
    {
        return ContractSuite::fromContract($contract, $factory, $factory)
            ->allSafeOperations()
            ->coverage(self::$coverage ??= new OperationCoverage())
            ->transport($transport);
    }
}
```

Запись держите в статическом свойстве: suite, пересобираемый на каждый test
case, должен её разделять, а suite, производные через дальнейшие fluent-вызовы
(`exclude()`, `transport()`), разделяют её автоматически. Под PHPUnit та же
схема использует `tearDownAfterClass()`; `composer build` гоняет и эту
fixture.

`CoverageReport` перечисляет ключи операций `selected`, `covered` и
`uncovered` в порядке выборки плюс распределение статусов по операциям —
`statuses`, например `{"pets.get": {"204": 100, "400": 100}}`, — и
рендерится в стабильный JSON через `toArray()`/`toJson()`. Операции,
выполненные вне выборки, в отчёт не попадают. 5xx считается выполненной
операцией: trial состоялся, а провал проверки — отдельный исход. `skipped`
перечисляет по операциям, что `OperationProperty` не выполнил и почему, —
негативную фазу без конструируемой категории, media type запроса, который
генератор не рисует (`ContractSuite::skippedMediaTypes()`), — и отчёт с
пропуском не считается полным. `reasons` говорит,
почему генератор отклоняет непокрытую операцию; операцию без причины построить
можно, её просто не запускали.

Gate — opt-in: `assertComplete()` бросает `CoverageIncomplete` (отчёт лежит в
`$report`), если выбранная операция ни разу не выполнила trial или пропустила
свою часть; типичная
причина — data provider, собранный из другой выборки, чем та, что под тестом.
Статусы ответов — только диагностика, никогда не gate: генератор запросов не
может заставить сервер вернуть каждый задокументированный 404 или 409. Запись
намеренно локальна для процесса; при process isolation или параллельных
worker'ах пишите по одному JSON-отчёту на процесс и сливайте списки вне
пакета.

## Политика совместимости

Что обещает номер версии начиная с 1.0.

| # | Предмет | Обещание |
|---|---|---|
| 1 | **Границы** | Публичный API — все типы с пометкой `@api`, кроме их членов с пометкой `@internal`. Всё, что `@internal`, может измениться в любом выпуске. |
| 2 | **Seed → значения** | *Вне* SemVer. Минорный выпуск может изменить то, что порождает seed, и changelog об этом говорит. Сохраняйте падение как кейс, а не как seed. |
| 3 | **Кейсы** | `CaseData` и `ResponseCaseData` в пределах мажорной версии получают только необязательные ключи: кейс, записанный версией 1.0, по-прежнему принимают материализаторы, а также `checkValid()`, `checkNegative()`, `reproduce()` и `redact()`. |
| 4 | **Что генерируется** | Минорный выпуск может генерировать то, от чего раньше отказывался, добавить вид нарушения вместе с методом или отказывать при компиляции там, где годного кейса никогда не получалось. |
| 5 | **Отчёт** | `CoverageReport::toArray()` и `toJson()` сохраняют свои ключи и могут получить новые в минорном выпуске. |
| 6 | **Тексты сообщений** | Сообщения исключений, причины пропуска и вид команды curl могут измениться в минорном выпуске. |
| 7 | **Конструкторы** | Конструкторы `@api`-классов растут только в конец, параметрами с умолчанием. Используйте именованные аргументы. |
| 8 | **Зависимости и PHP** | `openapi-contract` и `property-testing-core` требуются диапазоном `^` на одну мажорную версию; переход на их следующий мажор — мажорный выпуск здесь. Поддержка более новой PHP — патч, отказ от версии PHP — мажорный выпуск. |

## Примеры

Runnable scripts — в [examples](examples/README.md): валидные и негативные
request-кейсы, собственные examples документа как детерминированная фаза,
генерация responses, прогон suite в процессе и отчёт о покрытии. Сервер не
нужен ни одному из них.

## Разработка

```bash
make install
make build
make release-check
```

Набор гоняется под обоими runner'ами: Testo — собственные property-тесты
пакета, а PHPUnit-fixture закрепляет ту схему интеграции, которую описывает
README. `make release-check` добавляет проверку обратной совместимости и
мутационный гейт.

## Лицензия

BSD-3-Clause. См. [LICENSE.md](LICENSE.md).
