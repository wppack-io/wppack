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

namespace WPPack\Component\Templating;

/**
 * Locates template files in registered paths and WordPress theme directories.
 *
 * Engine-agnostic: can be reused by PhpRenderer, TwigRenderer, etc.
 */
final class TemplateLocator
{
    /** @param list<string> $paths */
    public function __construct(
        private array $paths = [],
    ) {}

    /**
     * Locate a template file.
     *
     * Search order:
     * 1. WordPress locate_template()
     * 2. Custom paths in registration order
     *
     * @param string $template Template name (e.g., 'partials/card')
     * @param string $variant  Optional variant suffix (e.g., 'sidebar' → partials/card-sidebar.php)
     *
     * @return string|null Absolute file path, or null if not found
     */
    public function locate(string $template, string $variant = ''): ?string
    {
        $this->validateTemplateName($template);
        if ($variant !== '') {
            $this->validateTemplateName($variant);
        }

        $candidates = $this->buildCandidates($template, $variant);

        // 1. WordPress theme template lookup
        // An error page can be rendered before WordPress has loaded it
        $found = \function_exists('locate_template') ? locate_template($candidates) : '';
        if ($found !== '') {
            return $found;
        }

        // 2. Custom paths
        foreach ($this->paths as $basePath) {
            foreach ($candidates as $candidate) {
                $file = $basePath . '/' . $candidate;
                if (is_file($file)) {
                    return $file;
                }
            }
        }

        return null;
    }

    public function addPath(string $path): void
    {
        $this->paths[] = $path;
    }

    /**
     * @return list<string>
     */
    public function getPaths(): array
    {
        return $this->paths;
    }

    private function validateTemplateName(string $name): void
    {
        if (str_contains($name, '..') || str_contains($name, "\0")) {
            throw new \InvalidArgumentException('Invalid template name.');
        }
    }

    /**
     * Build candidate file names for the given template and variant.
     *
     * @return list<string>
     */
    private function buildCandidates(string $template, string $variant): array
    {
        $candidates = [];

        if ($variant !== '') {
            $candidates[] = $template . '-' . $variant . '.php';
        }

        $candidates[] = $template . '.php';

        return $candidates;
    }
}
