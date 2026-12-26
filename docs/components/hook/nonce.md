# Nonce named hook attributes

English | [日本語](../../ja/components/hook/nonce.md)

Attributes for the hooks of nonces. The namespace is `WPPack\Component\Hook\Attribute\Nonce\Filter`. For usage, see [Hook](README.md).

## Filters

| Attribute | WordPress hook | Description |
|---|---|---|
| `#[NonceUserLoggedOutFilter]` | `nonce_user_logged_out` | Change the UID used for the nonces of logged-out users |
| `#[NonceLifeFilter]` | `nonce_life` | Change the nonce lifetime (default: 1 day) |

## Example

```php
use WPPack\Component\Hook\Attribute\Nonce\Filter\NonceLifeFilter;

final class NonceSubscriber
{
    // Shorten the lifetime to 4 hours
    #[NonceLifeFilter]
    public function shortenLifetime(int $seconds): int
    {
        return 4 * HOUR_IN_SECONDS;
    }
}
```
