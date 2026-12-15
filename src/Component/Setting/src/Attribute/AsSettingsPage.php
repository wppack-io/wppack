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

namespace WPPack\Component\Setting\Attribute;

use WPPack\Component\Admin\Attribute\AdminScope;

#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsSettingsPage
{
    public function __construct(
        /** @var non-falsy-string */
        public readonly string $slug,
        public readonly string $label,
        public readonly string $menuLabel = '',
        public readonly string $optionName = '',
        public readonly string $optionGroup = '',
        public readonly ?string $parent = 'options-general.php',
        public readonly ?string $icon = null,
        public readonly ?int $position = null,
        public readonly AdminScope $scope = AdminScope::Site,
    ) {}
}
