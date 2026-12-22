# Nonce named hook attributes

English | [日本語](../../ja/components/hook/nonce.md)

> Recommended location for subscribers that use named hooks: `src/Nonce/Subscriber/`

## Nonce generation hooks

```php
#[NonceUserLoggedOutFilter(priority: 10)]     // Nonce UID for logged-out users
#[NonceLifeFilter(priority: 10)]             // Nonce lifetime (default: 1 day)
```

## Example: customize the nonce lifetime

```php
use WPPack\Component\Hook\Attribute\Nonce\Filter\NonceLifeFilter;

class NonceLifetimeCustomizer
{
    #[NonceLifeFilter(priority: 10)]
    public function customizeLifetime(int $seconds): int
    {
        // Shorten the default of 1 day (86400 seconds) to 4 hours
        return HOUR_IN_SECONDS * 4;
    }
}
```
