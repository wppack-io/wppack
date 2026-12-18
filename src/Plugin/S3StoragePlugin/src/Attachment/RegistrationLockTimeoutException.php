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

namespace WPPack\Plugin\S3StoragePlugin\Attachment;

/**
 * Another process held a RegistrationLock for longer than the wait.
 */
final class RegistrationLockTimeoutException extends \RuntimeException {}
