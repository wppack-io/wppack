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

namespace WPPack\Component\Mime;

final class WordPressMimeTypeGuesser implements MimeTypeGuesserInterface
{
    public function isGuesserSupported(): bool
    {
        // Files are also served before WordPress is loaded (Handler)
        return \function_exists('wp_check_filetype');
    }

    public function guessMimeType(string $path): ?string
    {
        /** @var array{type: string|false, ext: string|false} $fileType */
        $fileType = wp_check_filetype(basename($path));

        if (\is_string($fileType['type']) && $fileType['type'] !== '') {
            return $fileType['type'];
        }

        return null;
    }
}
