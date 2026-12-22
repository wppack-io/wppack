# Serializer component

English | [日本語](../../ja/components/serializer/README.md)

**Package:** `wppack/serializer`
**Namespace:** `WPPack\Component\Serializer\`
**Category:** Utility

An object serialization component with a Normalizer + Encoder chain, modeled on Symfony Serializer. The `JsonSerializer` of Messenger and the `SqsPayloadFactory` of Scheduler use it as their common foundation.

## Installation

```bash
composer require wppack/serializer
```

## Basic concept

### Before (duplicated normalization logic)

```php
// In Messenger JsonSerializer
private function normalizeMessage(object $message): array
{
    $ref = new \ReflectionClass($message);
    $data = [];
    foreach ($ref->getProperties(\ReflectionProperty::IS_PUBLIC) as $prop) {
        $data[$prop->getName()] = $prop->getValue($message);
    }
    return $data;
}

// In Scheduler SqsPayloadFactory — exactly the same logic
private function normalizeMessage(object $message): array
{
    $ref = new \ReflectionClass($message);
    $data = [];
    foreach ($ref->getProperties(\ReflectionProperty::IS_PUBLIC) as $prop) {
        $data[$prop->getName()] = $prop->getValue($message);
    }
    return $data;
}
```

### After (delegated to the Serializer component)

```php
use WPPack\Component\Serializer\Encoder\JsonEncoder;
use WPPack\Component\Serializer\Normalizer\BackedEnumNormalizer;
use WPPack\Component\Serializer\Normalizer\DateTimeNormalizer;
use WPPack\Component\Serializer\Normalizer\ObjectNormalizer;
use WPPack\Component\Serializer\Serializer;

$serializer = new Serializer(
    normalizers: [
        new BackedEnumNormalizer(),
        new DateTimeNormalizer(),
        new ObjectNormalizer(),
    ],
    encoders: [new JsonEncoder()],
);

// Any component can normalize with the same instance
$normalized = $serializer->normalize($message);
$restored = $serializer->denormalize($data, MyMessage::class);
```

## Architecture

```
serialize()  =  normalize()  →  encode()
deserialize()  =  decode()  →  denormalize()

┌─ Serializer ──────────────────────────────────────┐
│                                                    │
│  Normalizer chain (most specific first)            │
│  ├── BackedEnumNormalizer                          │
│  ├── DateTimeNormalizer                            │
│  └── ObjectNormalizer                              │
│                                                    │
│  Encoder chain                                     │
│  └── JsonEncoder                                   │
│                                                    │
└────────────────────────────────────────────────────┘
```

### Processing flow

1. **serialize()**: `normalize()` converts the object to an array, and `encode()` converts it to a string
2. **deserialize()**: `decode()` converts the string to an array, and `denormalize()` restores the object
3. **normalize()/denormalize()**: can also be used directly (the pattern used by Messenger and Scheduler)

## SerializerInterface

The top-level facade interface.

```php
namespace WPPack\Component\Serializer;

interface SerializerInterface
{
    public function serialize(mixed $data, string $format, array $context = []): string;
    public function deserialize(string $data, string $type, string $format, array $context = []): object;
    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|null;
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): object;
}
```

## Normalizer

### NormalizerInterface / DenormalizerInterface

The interfaces that define an individual normalization strategy.

```php
namespace WPPack\Component\Serializer\Normalizer;

interface NormalizerInterface
{
    public function normalize(mixed $data, ?string $format = null, array $context = []): array|string|int|float|bool|null;
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool;
}

interface DenormalizerInterface
{
    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed;
    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool;
}
```

### Built-in normalizers

#### ObjectNormalizer

Reflection-based object normalization. It extracts the public properties, and restores the object by passing the values to the constructor arguments with the same names. It implements `NormalizerAwareInterface` / `DenormalizerAwareInterface` and also processes nested objects recursively.

```php
use WPPack\Component\Serializer\Normalizer\ObjectNormalizer;

$normalizer = new ObjectNormalizer();

// Object → array
$data = $normalizer->normalize(new MyMessage(content: 'hello', userId: 42));
// ['content' => 'hello', 'userId' => 42]

// Array → object
$message = $normalizer->denormalize(['content' => 'hello', 'userId' => 42], MyMessage::class);
```

Restoring has the following limitations.

- Values of properties that are not constructor arguments are not restored. A class without a constructor becomes an instance in its initial state.
- If there is no value for a required argument, `NotNormalizableValueException` is thrown.
- Objects inside an array are passed as arrays. A type is restored only when the type declaration of the argument is a class.
- An argument whose type is an int-backed enum cannot be restored and results in a `\TypeError`. String-backed enums can be restored.

#### DateTimeNormalizer

Converts between `DateTimeInterface` and ISO 8601 strings. The format can be customized through `context`.

```php
use WPPack\Component\Serializer\Normalizer\DateTimeNormalizer;

$normalizer = new DateTimeNormalizer();

$normalizer->normalize(new \DateTimeImmutable('2025-01-15T10:30:00+00:00'));
// '2025-01-15T10:30:00+00:00'

$normalizer->denormalize('2025-01-15T10:30:00+00:00', \DateTimeImmutable::class);
// DateTimeImmutable object

// Custom format
$normalizer->normalize($date, context: [DateTimeNormalizer::FORMAT_KEY => 'Y-m-d']);
```

#### BackedEnumNormalizer

Converts between `BackedEnum` and scalar values.

```php
use WPPack\Component\Serializer\Normalizer\BackedEnumNormalizer;

enum Status: string {
    case Active = 'active';
    case Inactive = 'inactive';
}

$normalizer = new BackedEnumNormalizer();

$normalizer->normalize(Status::Active);  // 'active'
$normalizer->denormalize('active', Status::class);  // Status::Active
```

A value that is not defined in the enum causes PHP to throw a `\ValueError`.

### Normalizer order

Normalizers are evaluated in the order they are passed to the `Serializer` constructor. Put normalizers that handle specific types first.

```php
$serializer = new Serializer(
    normalizers: [
        new BackedEnumNormalizer(),   // most specific (BackedEnum only)
        new DateTimeNormalizer(),     // DateTime types only
        new ObjectNormalizer(),       // fallback (any object)
    ],
    encoders: [new JsonEncoder()],
);
```

### NormalizerAware / DenormalizerAware

To process nested objects, implement `NormalizerAwareInterface` / `DenormalizerAwareInterface`. `Serializer` calls `setNormalizer()` / `setDenormalizer()` automatically.

```php
use WPPack\Component\Serializer\Normalizer\NormalizerAwareInterface;
use WPPack\Component\Serializer\Normalizer\NormalizerAwareTrait;
use WPPack\Component\Serializer\Normalizer\NormalizerInterface;

final class MyNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        // Delegate nested objects to the chain
        return [
            'child' => $this->normalizer->normalize($data->child, $format, $context),
        ];
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof MyParent;
    }
}
```

## Encoder

### EncoderInterface / DecoderInterface

The interfaces for format conversion.

```php
namespace WPPack\Component\Serializer\Encoder;

interface EncoderInterface
{
    public function encode(mixed $data, string $format, array $context = []): string;
    public function supportsEncoding(string $format, array $context = []): bool;
}

interface DecoderInterface
{
    public function decode(string $data, string $format, array $context = []): mixed;
    public function supportsDecoding(string $format, array $context = []): bool;
}
```

### JsonEncoder

A wrapper around `wp_json_encode()` / `json_decode()`. Encoding uses `JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE`.

```php
use WPPack\Component\Serializer\Encoder\JsonEncoder;

$encoder = new JsonEncoder();

$json = $encoder->encode(['key' => 'café'], 'json');
// '{"key":"café"}'

$data = $encoder->decode('{"key":"value"}', 'json');
// ['key' => 'value']
```

## Examples

### Full serialization / deserialization

```php
$serializer = new Serializer(
    normalizers: [new BackedEnumNormalizer(), new DateTimeNormalizer(), new ObjectNormalizer()],
    encoders: [new JsonEncoder()],
);

// Object → JSON string
$json = $serializer->serialize($myObject, 'json');

// JSON string → object
$object = $serializer->deserialize($json, MyClass::class, 'json');
```

### Normalization only (Messenger/Scheduler pattern)

```php
// Object → array (the caller does the JSON encoding)
$normalized = $serializer->normalize($message);

// Array → object
$message = $serializer->denormalize($data, MyMessage::class);
```

## Messenger / Scheduler integration

### Messenger JsonSerializer

```php
use WPPack\Component\Messenger\Serializer\JsonSerializer;

// Creates a Serializer internally by default (the three built-in normalizers + JsonEncoder)
$jsonSerializer = new JsonSerializer();

// A custom Serializer can be injected
$jsonSerializer = new JsonSerializer($customSerializer);
```

### Scheduler SqsPayloadFactory

```php
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

// Creates a Serializer internally by default
$factory = new SqsPayloadFactory();

// A custom Serializer can be injected
$factory = new SqsPayloadFactory($customSerializer);
```

## Exceptions

| Exception | Description |
|------|------|
| `NotNormalizableValueException` | The value cannot be normalized/denormalized |
| `NotEncodableValueException` | The value cannot be encoded/decoded |
| `InvalidArgumentException` | Invalid argument (for example, no matching encoder) |

## Main classes

| Class | Description |
|-------|------|
| `SerializerInterface` | Top-level facade interface |
| `Serializer` | Orchestrates the normalizer/encoder chains |
| `Normalizer\NormalizerInterface` | Normalization interface |
| `Normalizer\DenormalizerInterface` | Denormalization interface |
| `Normalizer\ObjectNormalizer` | Reflection-based object normalization |
| `Normalizer\DateTimeNormalizer` | DateTime ↔ ISO 8601 string |
| `Normalizer\BackedEnumNormalizer` | BackedEnum ↔ scalar value |
| `Normalizer\NormalizerAwareInterface` | Interface for delegating nested normalization |
| `Normalizer\DenormalizerAwareInterface` | Interface for delegating nested denormalization |
| `Normalizer\NormalizerAwareTrait` | Default implementation of NormalizerAware |
| `Normalizer\DenormalizerAwareTrait` | Default implementation of DenormalizerAware |
| `Encoder\EncoderInterface` | Encoding interface |
| `Encoder\DecoderInterface` | Decoding interface |
| `Encoder\JsonEncoder` | JSON encoder/decoder |
| `Exception\ExceptionInterface` | Common interface of the exceptions in this component |

## Dependencies

### Required
- **php ^8.2**
- **WordPress** — uses `wp_json_encode()`

### Used by
- **wppack/messenger** — `JsonSerializer` depends on `wppack/serializer`
- **wppack/eventbridge-scheduler** — `SqsPayloadFactory` depends on `wppack/serializer`
- **wppack/sqs-messenger** / **wppack/azure-mailer** / **wppack/sendgrid-mailer** — use `JsonEncoder`
