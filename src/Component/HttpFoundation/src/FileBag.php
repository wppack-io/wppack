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

namespace WPPack\Component\HttpFoundation;

use WPPack\Component\HttpFoundation\File\UploadedFile;

class FileBag implements \Countable
{
    /** @var array<string, UploadedFile|array<mixed>> */
    private array $files = [];

    /**
     * @param array<string, mixed> $files Raw $_FILES array
     */
    public function __construct(array $files = [])
    {
        foreach ($files as $key => $file) {
            $this->files[$key] = self::normalize($file);
        }
    }

    public static function createFromGlobals(): self
    {
        return new self($_FILES);
    }

    /**
     * @return UploadedFile|array<mixed>|null
     */
    public function get(string $key): UploadedFile|array|null
    {
        return $this->files[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->files[$key]);
    }

    /**
     * @return array<string, UploadedFile|array<mixed>>
     */
    public function all(): array
    {
        return $this->files;
    }

    public function count(): int
    {
        return \count($this->files);
    }

    /**
     * @return UploadedFile|array<mixed>
     */
    private static function normalize(mixed $file): UploadedFile|array
    {
        if ($file instanceof UploadedFile) {
            return $file;
        }

        if (!\is_array($file)) {
            throw new \InvalidArgumentException('Invalid file data provided.');
        }

        // Standard single file: ['name' => '...', 'tmp_name' => '...', ...]
        if (isset($file['tmp_name']) && \is_string($file['tmp_name'])) {
            return new UploadedFile(
                $file['tmp_name'],
                $file['name'] ?? '',
                $file['type'] ?? null,
                $file['error'] ?? \UPLOAD_ERR_OK,
            );
        }

        // Multiple files: ['name' => ['a', 'b'], 'tmp_name' => ['/tmp/a', '/tmp/b'], ...],
        // nested as deep as the field name: "acf[row][file]"
        if (isset($file['tmp_name']) && \is_array($file['tmp_name'])) {
            $normalized = [];
            foreach ($file['tmp_name'] as $key => $tmpName) {
                $normalized[$key] = self::normalize([
                    'tmp_name' => $tmpName,
                    'name' => $file['name'][$key] ?? '',
                    'type' => $file['type'][$key] ?? null,
                    'error' => $file['error'][$key] ?? \UPLOAD_ERR_OK,
                ]);
            }

            return $normalized;
        }

        throw new \InvalidArgumentException('Invalid file data provided.');
    }
}
