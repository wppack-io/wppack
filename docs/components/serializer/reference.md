# Serializer reference

English | [日本語](../../ja/components/serializer/reference.md)

Lists of the interfaces, classes and exceptions. See [Serializer](README.md) for usage.

## SerializerInterface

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

## NormalizerInterface and DenormalizerInterface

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

## EncoderInterface and DecoderInterface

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

`JsonEncoder` implements both. It encodes with `wp_json_encode()` (`JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE`) and decodes with `json_decode()`.

```php
use WPPack\Component\Serializer\Encoder\JsonEncoder;

$encoder = new JsonEncoder();

$encoder->encode(['key' => 'é'], 'json');      // '{"key":"é"}'
$encoder->decode('{"key":"value"}', 'json');   // ['key' => 'value']
```

## Classes

| Class | Description |
|---|---|
| `Serializer` | Converts values with the normalizers and encoders |
| `Normalizer\ObjectNormalizer` | Converts between objects and arrays |
| `Normalizer\DateTimeNormalizer` | Converts between date objects and strings |
| `Normalizer\BackedEnumNormalizer` | Converts between enums and their values |
| `Normalizer\NormalizerAwareInterface`, `Normalizer\NormalizerAwareTrait` | Give a normalizer access to the `Serializer` |
| `Normalizer\DenormalizerAwareInterface`, `Normalizer\DenormalizerAwareTrait` | Give a denormalizer access to the `Serializer` |
| `Encoder\JsonEncoder` | Converts between arrays and JSON |

## Exceptions

The namespace is `WPPack\Component\Serializer\Exception`. All of them implement `ExceptionInterface`.

| Exception | Condition |
|---|---|
| `NotNormalizableValueException` | No normalizer supports the value, or the value cannot be converted or restored |
| `NotEncodableValueException` | The value cannot be encoded or decoded |
| `InvalidArgumentException` | No encoder or decoder supports the format |
