# Serializer

English | [日本語](../../ja/components/serializer/README.md)

Converts objects to arrays or JSON and restores them. It has the same structure as the Serializer of Symfony. [Messenger](../messenger/README.md) and the [EventBridge backend of Scheduler](../scheduler/eventbridge/README.md) use it to convert their messages.

```mermaid
flowchart LR
    object["Object"] -->|"normalize()"| array["Array"]
    array -->|"encode"| json["JSON"]
    json -->|"decode"| array
    array -->|"denormalize()"| object
```

`serialize()` does both steps from the object to JSON, and `deserialize()` both steps back.

## Where to start

| Goal | Page |
|---|---|
| Convert an object to JSON and restore it | [Convert objects](#convert-objects) on this page |
| Check which types can be restored | [Supported types](#supported-types) on this page |
| Add your own conversion | [Add a normalizer](#add-a-normalizer) on this page |
| Change the conversion in Messenger and Scheduler | [Use it in Messenger and Scheduler](#use-it-in-messenger-and-scheduler) on this page |
| Look up the interfaces, classes and exceptions | [Reference](reference.md) |

## Installation

```bash
composer require wppack/serializer
```

## Convert objects

Pass `Serializer` the normalizers, which convert between objects and arrays, and the encoders, which convert between arrays and strings.

```php
use WPPack\Component\Serializer\Encoder\JsonEncoder;
use WPPack\Component\Serializer\Normalizer\BackedEnumNormalizer;
use WPPack\Component\Serializer\Normalizer\DateTimeNormalizer;
use WPPack\Component\Serializer\Normalizer\ObjectNormalizer;
use WPPack\Component\Serializer\Serializer;

final readonly class OrderMessage
{
    public function __construct(
        public int $orderId,
        public \DateTimeImmutable $createdAt,
    ) {}
}

$serializer = new Serializer(
    normalizers: [
        new BackedEnumNormalizer(),
        new DateTimeNormalizer(),
        new ObjectNormalizer(),
    ],
    encoders: [new JsonEncoder()],
);

$message = new OrderMessage(42, new \DateTimeImmutable('2025-01-15T10:30:00+00:00'));

// Object and JSON
$json = $serializer->serialize($message, 'json');
// {"orderId":42,"createdAt":"2025-01-15T10:30:00+00:00"}
$restored = $serializer->deserialize($json, OrderMessage::class, 'json');

// Object and array
$data = $serializer->normalize($message);
$restored = $serializer->denormalize($data, OrderMessage::class);
```

The normalizers are asked in the given order, and the first one that supports the value is used. `ObjectNormalizer` supports every object, so put it last.

## Supported types

| Normalizer | Type | Converted value |
|---|---|---|
| `BackedEnumNormalizer` | Enums with values (`BackedEnum`) | The value of the enum |
| `DateTimeNormalizer` | `DateTimeImmutable`, `DateTime`, `DateTimeInterface` | A string in ISO 8601 format |
| `ObjectNormalizer` | Every object | An array of the public properties |

### ObjectNormalizer

It converts the public properties to an array and restores the object by passing them to the constructor arguments of the same name. Objects in the properties are converted by the other normalizers.

Restoring has these limits.

- Properties without a constructor argument are not restored. For a class without a constructor, a new instance in its initial state is returned.
- If the value of a required argument is missing, a `NotNormalizableValueException` is thrown.
- Objects inside an array are passed as arrays. They are restored only if the type of the argument is a class.

### DateTimeNormalizer

`DateTimeNormalizer::FORMAT_KEY` changes the format.

```php
$serializer->normalize($date, context: [DateTimeNormalizer::FORMAT_KEY => 'Y-m-d']); // '2025-01-15'
```

### BackedEnumNormalizer

Restoring a value that the enum does not define throws a `\ValueError`.

```php
enum Status: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}

$serializer->normalize(Status::Active);               // 'active'
$serializer->denormalize('active', Status::class);    // Status::Active
```

## Add a normalizer

Implement `NormalizerInterface` to convert objects to arrays, and `DenormalizerInterface` to restore them.

To convert another object within the conversion, implement `NormalizerAwareInterface` and use `NormalizerAwareTrait`. `$this->normalizer` is then the `Serializer`. For restoring, use `DenormalizerAwareInterface` and `DenormalizerAwareTrait`.

```php
use WPPack\Component\Serializer\Normalizer\NormalizerAwareInterface;
use WPPack\Component\Serializer\Normalizer\NormalizerAwareTrait;
use WPPack\Component\Serializer\Normalizer\NormalizerInterface;

final class MyNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        return [
            // The child object is converted by the normalizer that supports it
            'child' => $this->normalizer->normalize($data->child, $format, $context),
        ];
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof MyParent;
    }
}
```

## Use it in Messenger and Scheduler

`JsonSerializer` of Messenger and `SqsPayloadFactory` of the EventBridge backend use the three built-in normalizers and `JsonEncoder`. You can pass your own `Serializer` instead.

```php
use WPPack\Component\Messenger\Serializer\JsonSerializer;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$jsonSerializer = new JsonSerializer($customSerializer);
$payloadFactory = new SqsPayloadFactory($customSerializer);
```
