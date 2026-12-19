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

namespace WPPack\Component\User;

use WPPack\Component\User\Exception\UserException;

interface UserRepositoryInterface
{
    /**
     * @param array<string, mixed> $args get_users() arguments
     *
     * @return list<\WP_User>
     */
    public function findAll(array $args = []): array;

    public function find(int $userId): ?\WP_User;

    public function findByEmail(string $email): ?\WP_User;

    public function findByLogin(string $login): ?\WP_User;

    public function findBySlug(string $slug): ?\WP_User;

    /**
     * @param array<string, mixed> $data
     *
     * @throws UserException
     */
    public function insert(array $data): int;

    /**
     * @param array<string, mixed> $data
     *
     * @throws UserException
     */
    public function update(array $data): int;

    /**
     * Removes the user from the current site. On a multisite the network
     * keeps the account: use deleteFromNetwork() to remove it.
     */
    public function delete(int $userId, ?int $reassignTo = null): bool;

    /**
     * Removes the account: from every site and the network on a multisite,
     * as delete() on a single site.
     */
    public function deleteFromNetwork(int $userId): bool;

    public function getMeta(int $userId, string $key = '', bool $single = false): mixed;

    public function addMeta(int $userId, string $key, mixed $value, bool $unique = false): ?int;

    public function updateMeta(int $userId, string $key, mixed $value, mixed $previousValue = ''): int|bool;

    public function deleteMeta(int $userId, string $key, mixed $value = ''): bool;
}
