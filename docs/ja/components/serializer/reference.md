# Serializer リファレンス

[English](../../../components/serializer/reference.md) | 日本語

インターフェース、クラス、例外の一覧です。使い方は [Serializer](README.md) を参照してください。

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

## NormalizerInterface と DenormalizerInterface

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

## EncoderInterface と DecoderInterface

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

`JsonEncoder` は、両方のインターフェースを実装しています。エンコードには `wp_json_encode()`（`JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE`）、デコードには `json_decode()` を使用します。

```php
use WPPack\Component\Serializer\Encoder\JsonEncoder;

$encoder = new JsonEncoder();

$encoder->encode(['key' => 'é'], 'json');      // '{"key":"é"}'
$encoder->decode('{"key":"value"}', 'json');   // ['key' => 'value']
```

## クラス

| クラス | 説明 |
|---|---|
| `Serializer` | ノーマライザーとエンコーダーを使用して、値を変換する |
| `Normalizer\ObjectNormalizer` | オブジェクトと配列の変換 |
| `Normalizer\DateTimeNormalizer` | 日時のオブジェクトと文字列の変換 |
| `Normalizer\BackedEnumNormalizer` | enum と値の変換 |
| `Normalizer\NormalizerAwareInterface`、`Normalizer\NormalizerAwareTrait` | ノーマライザーで `Serializer` を受け取る |
| `Normalizer\DenormalizerAwareInterface`、`Normalizer\DenormalizerAwareTrait` | 復元の処理で `Serializer` を受け取る |
| `Encoder\JsonEncoder` | 配列と JSON の変換 |

## 例外

名前空間は `WPPack\Component\Serializer\Exception` です。すべて `ExceptionInterface` を実装しています。

| 例外 | 条件 |
|---|---|
| `NotNormalizableValueException` | 値に対応するノーマライザーがない、または値を変換、復元できない |
| `NotEncodableValueException` | 値をエンコード、デコードできない |
| `InvalidArgumentException` | 形式に対応するエンコーダーまたはデコーダーがない |
