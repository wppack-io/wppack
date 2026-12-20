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

namespace WPPack\Component\Scim\Patch;

use WPPack\Component\Scim\Exception\InvalidPatchException;
use WPPack\Component\Scim\Exception\MutabilityException;
use WPPack\Component\Scim\Filter\ComparisonNode;
use WPPack\Component\Scim\Filter\FilterNode;
use WPPack\Component\Scim\Filter\FilterParser;
use WPPack\Component\Scim\Filter\LogicalNode;

final class PatchProcessor
{
    /** @see RFC 7644 Section 3.5.2 — server-managed and immutable attributes */
    private const IMMUTABLE_ATTRIBUTES = ['userName', 'id'];

    /** attribute[filter] or attribute[filter].subAttribute (RFC 7644 §3.5.2) */
    private const VALUE_PATH = '/^(?<attribute>[^\[\]]+)\[(?<filter>[^\]]+)\](?:\.(?<sub>[A-Za-z0-9_$-]+))?$/';

    private readonly FilterParser $filterParser;

    public function __construct(?FilterParser $filterParser = null)
    {
        $this->filterParser = $filterParser ?? new FilterParser();
    }

    /**
     * Apply a list of patch operations to a SCIM resource representation.
     *
     * @param array<string, mixed> $resource
     *
     * @return array<string, mixed>
     */
    public function apply(array $resource, PatchRequest $patchRequest): array
    {
        foreach ($patchRequest->operations as $operation) {
            $resource = $this->applyOperation($resource, $operation);
        }

        return $resource;
    }

    /**
     * @param array<string, mixed> $resource
     *
     * @return array<string, mixed>
     */
    private function applyOperation(array $resource, PatchOperation $operation): array
    {
        if ($operation->path !== null && preg_match(self::VALUE_PATH, $operation->path, $matches) === 1) {
            $this->checkImmutablePath($operation->path);

            return $this->applyToValuePath($resource, $operation, $matches['attribute'], $matches['filter'], ($matches['sub'] ?? '') !== '' ? $matches['sub'] : null);
        }

        return match ($operation->op) {
            'add' => $this->applyAdd($resource, $operation),
            'replace' => $this->applyReplace($resource, $operation),
            'remove' => $this->applyRemove($resource, $operation),
            default => throw new InvalidPatchException(sprintf('Unsupported operation: "%s".', $operation->op)),
        };
    }

    /**
     * @param array<string, mixed> $resource
     *
     * @return array<string, mixed>
     */
    private function applyAdd(array $resource, PatchOperation $operation): array
    {
        if ($operation->path === null) {
            // No path: merge value into resource
            if (!\is_array($operation->value)) {
                throw new InvalidPatchException('Add without path requires an object value.');
            }

            $this->checkImmutableAttributes($operation->value, $resource);

            // Append to existing multi-valued (list) attributes, replace others
            foreach ($operation->value as $key => $val) {
                if (\is_array($val) && isset($resource[$key]) && \is_array($resource[$key]) && array_is_list($resource[$key])) {
                    $resource[$key] = array_merge($resource[$key], $val);
                } else {
                    $resource[$key] = $val;
                }
            }

            return $resource;
        }

        $this->checkImmutablePath($operation->path);

        if ($operation->value === null) {
            throw new InvalidPatchException('Add operation with a path requires a value.');
        }

        $segments = PathParser::parse($operation->path);

        // For multi-valued attributes, append instead of replace
        $existing = self::getValueAtPath($resource, $segments);
        if (\is_array($existing) && array_is_list($existing) && \is_array($operation->value)) {
            return PathParser::setValueAtPath($resource, $segments, array_merge($existing, $operation->value));
        }

        return PathParser::setValueAtPath($resource, $segments, $operation->value);
    }

    /**
     * @param array<string, mixed> $resource
     *
     * @return array<string, mixed>
     */
    private function applyReplace(array $resource, PatchOperation $operation): array
    {
        if ($operation->path === null) {
            // No path: merge value into resource
            if (!\is_array($operation->value)) {
                throw new InvalidPatchException('Replace without path requires an object value.');
            }

            $this->checkImmutableAttributes($operation->value, $resource);

            return array_merge($resource, $operation->value);
        }

        $this->checkImmutablePath($operation->path);

        if ($operation->value === null) {
            throw new InvalidPatchException('Replace operation with a path requires a value.');
        }

        $segments = PathParser::parse($operation->path);

        return PathParser::setValueAtPath($resource, $segments, $operation->value);
    }

    /**
     * @param array<string, mixed> $resource
     *
     * @return array<string, mixed>
     */
    private function applyRemove(array $resource, PatchOperation $operation): array
    {
        if ($operation->path === null) {
            throw new InvalidPatchException('Remove operation requires a path.', 'noTarget');
        }

        $this->checkImmutablePath($operation->path);
        $segments = PathParser::parse($operation->path);

        // Targeted removal from multi-valued attributes (e.g. Azure AD group member removal)
        if ($operation->value !== null && \is_array($operation->value)) {
            $existing = self::getValueAtPath($resource, $segments);
            if (\is_array($existing) && array_is_list($existing)) {
                $valuesToRemove = [];
                foreach ($operation->value as $item) {
                    if (!\is_array($item) || !isset($item['value'])) {
                        throw new InvalidPatchException('Each item in remove value must have a "value" property.');
                    }
                    $valuesToRemove[] = (string) $item['value'];
                }

                if ($valuesToRemove !== []) {
                    $filtered = array_values(array_filter(
                        $existing,
                        static fn(mixed $item): bool => !\is_array($item)
                            || !isset($item['value'])
                            || !\in_array((string) $item['value'], $valuesToRemove, true),
                    ));

                    return PathParser::setValueAtPath($resource, $segments, $filtered);
                }
            }
        }

        return PathParser::removeValueAtPath($resource, $segments);
    }

    /**
     * An operation on the values of a multi-valued attribute that match a
     * filter, such as emails[type eq "work"].value or members[value eq "5"].
     *
     * @param array<string, mixed> $resource
     *
     * @return array<string, mixed>
     */
    private function applyToValuePath(array $resource, PatchOperation $operation, string $attribute, string $filterExpression, ?string $sub): array
    {
        $segments = PathParser::parse($attribute);
        $filter = $this->filterParser->parse($filterExpression);
        $existing = self::getValueAtPath($resource, $segments);
        $values = \is_array($existing) && array_is_list($existing) ? $existing : [];
        $matched = false;

        if ($operation->op === 'remove') {
            $kept = [];

            foreach ($values as $item) {
                if (!\is_array($item) || !self::matches($filter, $item)) {
                    $kept[] = $item;

                    continue;
                }

                if ($sub !== null) {
                    unset($item[$sub]);
                    $kept[] = $item;
                }
            }

            return PathParser::setValueAtPath($resource, $segments, $kept);
        }

        if ($operation->op !== 'add' && $operation->op !== 'replace') {
            throw new InvalidPatchException(sprintf('Unsupported operation: "%s".', $operation->op));
        }

        if ($operation->value === null) {
            throw new InvalidPatchException(sprintf('%s operation with a path requires a value.', ucfirst($operation->op)));
        }

        foreach ($values as $i => $item) {
            if (!\is_array($item) || !self::matches($filter, $item)) {
                continue;
            }

            $values[$i] = self::updatedValue($item, $sub, $operation->value);
            $matched = true;
        }

        if (!$matched) {
            // No value matches: one that the filter describes (type eq "work")
            // is added, as IdPs expect; anything else has no target
            if (!$filter instanceof ComparisonNode || $filter->operator !== 'eq' || str_contains($filter->attributePath, '.')) {
                throw new InvalidPatchException(sprintf('No value matches "%s".', $filterExpression), 'noTarget');
            }

            $values[] = self::updatedValue([$filter->attributePath => self::filterValue($filter->value)], $sub, $operation->value);
        }

        return PathParser::setValueAtPath($resource, $segments, $values);
    }

    /**
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>
     */
    private static function updatedValue(array $item, ?string $sub, mixed $value): array
    {
        if ($sub !== null) {
            $item[$sub] = $value;

            return $item;
        }

        if (!\is_array($value)) {
            throw new InvalidPatchException('A value selected by a filter is replaced with an object.');
        }

        return array_merge($item, $value);
    }

    /**
     * Attribute names are case-insensitive (RFC 7643 section 2.1).
     *
     * @param array<string, mixed> $item
     */
    private static function attributeOf(array $item, string $name): mixed
    {
        if (\array_key_exists($name, $item)) {
            return $item[$name];
        }

        foreach ($item as $key => $value) {
            if (strcasecmp((string) $key, $name) === 0) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $item
     */
    private static function matches(FilterNode $filter, array $item): bool
    {
        if ($filter instanceof LogicalNode) {
            return $filter->operator === 'and'
                ? self::matches($filter->left, $item) && self::matches($filter->right, $item)
                : self::matches($filter->left, $item) || self::matches($filter->right, $item);
        }

        if (!$filter instanceof ComparisonNode) {
            throw new InvalidPatchException('Unsupported value filter.', 'invalidFilter');
        }

        $actual = self::attributeOf($item, $filter->attributePath);

        if ($filter->operator === 'pr') {
            return $actual !== null && $actual !== '' && $actual !== [];
        }

        if (\is_array($actual)) {
            return false;
        }

        $actual = mb_strtolower(\is_bool($actual) ? ($actual ? 'true' : 'false') : (string) $actual);
        $expected = mb_strtolower($filter->value ?? '');

        return match ($filter->operator) {
            'eq' => $actual === $expected,
            'ne' => $actual !== $expected,
            'co' => str_contains($actual, $expected),
            'sw' => str_starts_with($actual, $expected),
            'ew' => str_ends_with($actual, $expected),
            default => throw new InvalidPatchException(sprintf('Operator "%s" is not supported in a value filter.', $filter->operator), 'invalidFilter'),
        };
    }

    private static function filterValue(?string $value): string|bool
    {
        return match ($value) {
            'true' => true,
            'false' => false,
            default => $value ?? '',
        };
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string> $segments
     */
    private static function getValueAtPath(array $data, array $segments): mixed
    {
        foreach ($segments as $segment) {
            if (!\is_array($data) || !isset($data[$segment])) {
                return null;
            }
            $data = $data[$segment];
        }

        return $data;
    }

    private function checkImmutablePath(string $path): void
    {
        $rootAttribute = explode('.', $path)[0];
        if (\in_array($rootAttribute, self::IMMUTABLE_ATTRIBUTES, true)) {
            throw new MutabilityException(sprintf('Attribute "%s" is immutable.', $rootAttribute));
        }
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, mixed> $resource
     */
    private function checkImmutableAttributes(array $values, array $resource): void
    {
        foreach (self::IMMUTABLE_ATTRIBUTES as $attr) {
            if (isset($values[$attr]) && isset($resource[$attr]) && $values[$attr] !== $resource[$attr]) {
                throw new MutabilityException(sprintf('Attribute "%s" is immutable.', $attr));
            }
        }
    }
}
