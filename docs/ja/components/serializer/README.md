# Serializer

[English](../../../components/serializer/README.md) | 日本語

オブジェクトを配列や JSON に変換し、元のオブジェクトに復元するコンポーネントです。Symfony の Serializer と同じ構成で、[Messenger](../messenger/README.md) と [Scheduler の EventBridge バックエンド](../scheduler/eventbridge/README.md)のメッセージの変換に使用されています。

```mermaid
flowchart LR
    object["オブジェクト"] -->|"normalize()"| array["配列"]
    array -->|"エンコード"| json["JSON"]
    json -->|"デコード"| array
    array -->|"denormalize()"| object
```

`serialize()` はオブジェクトから JSON への変換、`deserialize()` は JSON からオブジェクトへの復元を、まとめて実行します。

## 目的別の案内

| 目的 | ページ |
|---|---|
| オブジェクトを JSON に変換し、復元する | このページの[オブジェクトを変換する](#オブジェクトを変換する) |
| 復元できる型を確認する | このページの[対応する型](#対応する型) |
| 独自の変換を追加する | このページの[独自のノーマライザーを追加する](#独自のノーマライザーを追加する) |
| Messenger と Scheduler の変換を変更する | このページの[Messenger と Scheduler で使用する](#messenger-と-scheduler-で使用する) |
| インターフェース、クラス、例外を調べる | [リファレンス](reference.md) |

## インストール

```bash
composer require wppack/serializer
```

## オブジェクトを変換する

オブジェクトと配列を変換するノーマライザーと、配列と文字列を変換するエンコーダーを、`Serializer` に渡します。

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

// オブジェクトと JSON
$json = $serializer->serialize($message, 'json');
// {"orderId":42,"createdAt":"2025-01-15T10:30:00+00:00"}
$restored = $serializer->deserialize($json, OrderMessage::class, 'json');

// オブジェクトと配列
$data = $serializer->normalize($message);
$restored = $serializer->denormalize($data, OrderMessage::class);
```

ノーマライザーは、渡した順に確認され、値に対応する最初のものが使用されます。`ObjectNormalizer` はすべてのオブジェクトに対応するため、最後に指定してください。

## 対応する型

| ノーマライザー | 型 | 変換後の値 |
|---|---|---|
| `BackedEnumNormalizer` | 値を持つ enum（`BackedEnum`） | enum の値 |
| `DateTimeNormalizer` | `DateTimeImmutable`、`DateTime`、`DateTimeInterface` | ISO 8601 形式の文字列 |
| `ObjectNormalizer` | すべてのオブジェクト | パブリックプロパティの配列 |

### ObjectNormalizer

パブリックプロパティを配列に変換し、同じ名前のコンストラクタの引数に渡して復元します。プロパティのオブジェクトも、ほかのノーマライザーで変換されます。

復元には、次の制限があります。

- コンストラクタの引数にないプロパティの値は、復元されません。コンストラクタがないクラスでは、初期状態のインスタンスが返されます。
- 必須の引数に対応する値がない場合は、`NotNormalizableValueException` がスローされます。
- 配列に含まれるオブジェクトは、配列のまま渡されます。復元されるのは、引数の型がクラスの場合だけです。

### DateTimeNormalizer

形式は、`DateTimeNormalizer::FORMAT_KEY` で変更できます。

```php
$serializer->normalize($date, context: [DateTimeNormalizer::FORMAT_KEY => 'Y-m-d']); // '2025-01-15'
```

### BackedEnumNormalizer

enum に定義されていない値を復元すると、`\ValueError` がスローされます。

```php
enum Status: string
{
    case Active = 'active';
    case Inactive = 'inactive';
}

$serializer->normalize(Status::Active);               // 'active'
$serializer->denormalize('active', Status::class);    // Status::Active
```

## 独自のノーマライザーを追加する

オブジェクトから配列への変換は `NormalizerInterface`、配列からオブジェクトへの復元は `DenormalizerInterface` を実装します。

変換の中で別のオブジェクトも変換する場合は、`NormalizerAwareInterface` を実装し、`NormalizerAwareTrait` を使用します。`$this->normalizer` に `Serializer` が設定されます。復元では、`DenormalizerAwareInterface` と `DenormalizerAwareTrait` を使用します。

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
            // 子のオブジェクトは、対応するノーマライザーで変換する
            'child' => $this->normalizer->normalize($data->child, $format, $context),
        ];
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof MyParent;
    }
}
```

## Messenger と Scheduler で使用する

Messenger の `JsonSerializer` と、EventBridge バックエンドの `SqsPayloadFactory` は、組み込みの 3 つのノーマライザーと `JsonEncoder` を使用します。独自の `Serializer` を渡すこともできます。

```php
use WPPack\Component\Messenger\Serializer\JsonSerializer;
use WPPack\Component\Scheduler\Bridge\EventBridge\SqsPayloadFactory;

$jsonSerializer = new JsonSerializer($customSerializer);
$payloadFactory = new SqsPayloadFactory($customSerializer);
```
