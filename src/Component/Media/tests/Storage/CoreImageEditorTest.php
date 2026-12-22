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

namespace WPPack\Component\Media\Tests\Storage;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use WPPack\Component\Storage\StreamWrapper\StorageStreamWrapper;
use WPPack\Component\Storage\Test\InMemoryStorageAdapter;

/**
 * The image editors of WordPress read and write the storage by themselves.
 */
#[CoversNothing]
final class CoreImageEditorTest extends TestCase
{
    private InMemoryStorageAdapter $adapter;

    protected function setUp(): void
    {
        require_once ABSPATH . WPINC . '/class-wp-image-editor.php';
        require_once ABSPATH . WPINC . '/class-wp-image-editor-gd.php';
        require_once ABSPATH . WPINC . '/class-wp-image-editor-imagick.php';

        $this->adapter = new InMemoryStorageAdapter();
        StorageStreamWrapper::register('wppackimg', $this->adapter);
    }

    protected function tearDown(): void
    {
        StorageStreamWrapper::unregister('wppackimg');
    }

    /**
     * @return iterable<string, array{class-string<\WP_Image_Editor>, string}>
     */
    public static function editors(): iterable
    {
        yield 'GD' => [\WP_Image_Editor_GD::class, 'gd'];
        yield 'Imagick' => [\WP_Image_Editor_Imagick::class, 'imagick'];
    }

    /**
     * @param class-string<\WP_Image_Editor> $class
     */
    #[Test]
    #[DataProvider('editors')]
    public function subsizesAreWrittenNextToTheOriginal(string $class, string $extension): void
    {
        if (!\extension_loaded($extension) || !\extension_loaded('gd')) {
            self::markTestSkipped("The {$extension} extension is not available.");
        }

        $image = imagecreatetruecolor(400, 300);
        ob_start();
        imagejpeg($image);
        $this->adapter->write('uploads/2026/12/写真.jpg', (string) ob_get_clean(), ['Content-Type' => 'image/jpeg']);

        $editor = new $class('wppackimg://uploads/2026/12/写真.jpg');
        self::assertTrue($editor->load());

        $size = $editor->make_subsize(['width' => 100, 'height' => 100, 'crop' => true]);
        self::assertIsArray($size);
        self::assertSame('写真-100x100.jpg', $size['file']);

        $saved = $editor->save('wppackimg://uploads/2026/12/photo-scaled.jpg');
        self::assertIsArray($saved);
        self::assertSame('wppackimg://uploads/2026/12/photo-scaled.jpg', $saved['path']);

        foreach (['写真-100x100.jpg' => 100, 'photo-scaled.jpg' => 400] as $file => $width) {
            $path = 'uploads/2026/12/' . $file;
            self::assertSame($width, getimagesizefromstring($this->adapter->read($path))[0] ?? null);
            self::assertSame('image/jpeg', $this->adapter->metadata($path)->mimeType);
        }
    }
}
