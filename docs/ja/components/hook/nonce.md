# Nonce Named Hook アトリビュート

[English](../../../components/hook/nonce.md) | 日本語

nonce のフックに対応するアトリビュートです。名前空間は `WPPack\Component\Hook\Attribute\Nonce\Filter` です。使い方は [Hook](README.md) を参照してください。

## フィルター

| アトリビュート | WordPress フック | 説明 |
|---|---|---|
| `#[NonceUserLoggedOutFilter]` | `nonce_user_logged_out` | ログインしていないユーザーの nonce に使用する UID を変更する |
| `#[NonceLifeFilter]` | `nonce_life` | nonce の有効期間を変更する（デフォルトは 1 日） |

## 例

```php
use WPPack\Component\Hook\Attribute\Nonce\Filter\NonceLifeFilter;

final class NonceSubscriber
{
    // 有効期間を 4 時間に短縮する
    #[NonceLifeFilter]
    public function shortenLifetime(int $seconds): int
    {
        return 4 * HOUR_IN_SECONDS;
    }
}
```
