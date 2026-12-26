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

namespace WPPack\Component\Handler\Security;

use WPPack\Component\Handler\Exception\SecurityException;

class PathValidator
{
    private readonly string $webRoot;

    public function __construct(
        string $webRoot,
        private readonly bool $checkSymlinks = true,
    ) {
        $realPath = realpath($webRoot);
        if ($realPath === false) {
            throw new \InvalidArgumentException(\sprintf('Invalid web root path: %s', $webRoot));
        }
        $this->webRoot = $realPath;
    }

    /**
     * @throws SecurityException
     */
    public function validate(string $path): string
    {
        if (str_contains($path, "\0")) {
            throw new SecurityException('Null byte detected in path');
        }

        $patterns = [
            '../', '..\\',
            '%2e%2e/', '%2e%2e\\',
            '%252e%252e%252f', '%252e%252e%255c',
        ];
        foreach ($patterns as $pattern) {
            if (stripos($path, $pattern) !== false) {
                throw new SecurityException('Directory traversal attempt detected');
            }
        }

        if (preg_match('/[\x00-\x1f\x7f]/', $path)) {
            throw new SecurityException('Invalid characters in path');
        }

        return $path;
    }

    /**
     * @throws SecurityException
     */
    public function validateFilePath(string $filePath): string
    {
        if (!$this->checkSymlinks) {
            $normalizedPath = $this->normalizePath($filePath);
            $normalizedWebRoot = $this->normalizePath($this->webRoot);

            if (!$this->isWithin($normalizedPath, $normalizedWebRoot)) {
                throw new SecurityException('Path outside web root');
            }

            return $filePath;
        }

        $realPath = realpath($filePath);

        if ($realPath === false) {
            $dir = \dirname($filePath);
            $realDir = realpath($dir);
            if ($realDir === false || !$this->isWithin($realDir, $this->webRoot)) {
                throw new SecurityException('Path outside web root');
            }

            return $filePath;
        }

        if ($this->isWithin($realPath, $this->webRoot)) {
            return $realPath;
        }

        // Allow symlinks whose entry point is within the web root.
        // Directory traversal is already blocked by validate().
        $normalized = $this->normalizePath($filePath);
        $normalizedWebRoot = $this->normalizePath($this->webRoot);
        if ($this->isWithin($normalized, $normalizedWebRoot)) {
            return $filePath;
        }

        throw new SecurityException('Path outside web root');
    }

    public function isHiddenPath(string $path): bool
    {
        $parts = explode('/', trim($path, '/'));
        foreach ($parts as $part) {
            if ($part !== '' && $part[0] === '.' && $part !== '.' && $part !== '..') {
                return true;
            }
        }

        return false;
    }

    /**
     * /var/www-backup is not in /var/www.
     */
    private function isWithin(string $path, string $directory): bool
    {
        return $path === $directory || str_starts_with($path, rtrim($directory, '/\\') . \DIRECTORY_SEPARATOR);
    }

    private function normalizePath(string $path): string
    {
        return rtrim(str_replace('\\', '/', $path), '/');
    }
}
