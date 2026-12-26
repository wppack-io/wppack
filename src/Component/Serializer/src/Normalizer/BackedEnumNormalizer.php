<?php

/*
 * This file is part of the WPPack package.
 *
 * (c) Tsuyoshi Tsurushima
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace WPPack\Component\Serializer\Normalizer;

use WPPack\Component\Serializer\Exception\NotNormalizableValueException;

final class BackedEnumNormalizer implements NormalizerInterface, DenormalizerInterface
{
    public function normalize(mixed $data, ?string $format = null, array $context = []): string|int
    {
        if (!$data instanceof \BackedEnum) {
            throw new NotNormalizableValueException(sprintf(
                'Expected a BackedEnum instance, got "%s".',
                get_debug_type($data),
            ));
        }

        return $data->value;
    }

    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof \BackedEnum;
    }

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        if (!is_subclass_of($type, \BackedEnum::class)) {
            throw new NotNormalizableValueException(sprintf(
                'The type "%s" is not a BackedEnum.',
                $type,
            ));
        }

        // Forms and query strings send integers as strings
        if (\is_string($data) && (string) (int) $data === $data && (new \ReflectionEnum($type))->getBackingType()?->getName() === 'int') {
            $data = (int) $data;
        }

        try {
            return $type::from($data);
        } catch (\TypeError|\ValueError $e) {
            throw new NotNormalizableValueException(sprintf(
                'The value of type "%s" is not a case of "%s".',
                get_debug_type($data),
                $type,
            ), previous: $e);
        }
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return is_subclass_of($type, \BackedEnum::class);
    }
}
