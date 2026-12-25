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

namespace WPPack\Component\Database\Bridge\AuroraDSQL;

use WPPack\Component\Database\Translator\DriverInstruction;

/**
 * A statement that calls GET_LOCK() and the like, which Aurora DSQL has no
 * counterpart for. The driver works out the calls, puts their results in
 * their place and runs the rest.
 *
 * @internal
 */
final readonly class LockStatement
{
    /**
     * @param string                                                                       $sql   the translated statement, with "_wppack_lock_0" for the first call
     * @param list<array{function: string, name: ?string, parameter: ?int, drop: list<int>}> $calls name: the lock, unless it is the parameter of that number; drop: the parameters that are part of the call
     */
    public function __construct(
        private string $sql,
        private array $calls,
    ) {}

    public function toStatement(): string
    {
        return DriverInstruction::encode('lock', [$this->sql, $this->calls], array_merge(...array_column($this->calls, 'drop')) !== []);
    }

    public static function fromStatement(string $sql): ?self
    {
        $arguments = DriverInstruction::decode('lock', $sql);

        return $arguments !== null ? new self(...$arguments) : null;
    }

    /**
     * @param list<mixed> $params
     *
     * @return array{string, list<mixed>} the statement to run, and its parameters
     */
    public function resolve(NamedLocks $locks, array $params): array
    {
        $results = $dropped = [];
        foreach ($this->calls as $i => $call) {
            $name = $call['parameter'] !== null ? $params[$call['parameter']] ?? null : $call['name'];
            $result = $locks->call($call['function'], $name === null ? null : (string) $name);
            $results['"_wppack_lock_' . $i . '"'] = $results['_wppack_lock_' . $i] = $result === null ? 'NULL::int' : (string) $result;
            $dropped = [...$dropped, ...$call['drop']];
        }

        return [strtr($this->sql, $results), array_values(array_diff_key($params, array_flip($dropped)))];
    }
}
