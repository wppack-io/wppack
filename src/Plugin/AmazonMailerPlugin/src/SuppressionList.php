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

namespace WPPack\Plugin\AmazonMailerPlugin;

use WPPack\Component\Option\SiteOptionManager;

/**
 * The addresses that bounced or complained. On a multisite the list is the
 * network's, as every site sends through the same account.
 */
final readonly class SuppressionList
{
    public const OPTION_KEY = 'wppack_ses_suppression_list';

    public function __construct(
        private SiteOptionManager $option = new SiteOptionManager(),
    ) {}

    /**
     * @param list<string> $addresses
     */
    public function add(array $addresses): void
    {
        /** @var string $json */
        $json = $this->option->get(self::OPTION_KEY, '[]');

        /** @var list<string> $list */
        $list = json_decode($json, true) ?: [];

        $updated = false;
        foreach ($addresses as $address) {
            $normalized = strtolower($address);

            if (!\in_array($normalized, $list, true)) {
                $list[] = $normalized;
                $updated = true;
            }
        }

        if ($updated) {
            $this->option->update(self::OPTION_KEY, json_encode($list, \JSON_THROW_ON_ERROR));
        }
    }

    /**
     * @return bool whether the address was on the list
     */
    public function remove(string $address): bool
    {
        /** @var string $json */
        $json = $this->option->get(self::OPTION_KEY, '[]');

        /** @var list<string> $list */
        $list = json_decode($json, true) ?: [];
        $kept = array_values(array_diff($list, [strtolower($address)]));

        if (\count($kept) === \count($list)) {
            return false;
        }

        $this->option->update(self::OPTION_KEY, json_encode($kept, \JSON_THROW_ON_ERROR));

        return true;
    }
}
