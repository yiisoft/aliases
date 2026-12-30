<?php

declare(strict_types=1);

namespace Yiisoft\Aliases\Tests;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Yiisoft\Aliases\Aliases;

use function sprintf;

final class AliasesTest extends TestCase
{
    public function testNonAlias(): void
    {
        $aliases = new Aliases();

        $aliasNotBeginsWithAt = 'alias not begins with @';
        $this->assertSame($aliasNotBeginsWithAt, $aliases->get($aliasNotBeginsWithAt));
    }

    public function testDirect(): void
    {
        $aliases = new Aliases();

        $aliases->set('@yii', '/yii/framework');
        $this->assertSame('/yii/framework', $aliases->get('@yii'));
    }

    public function testDerived(): void
    {
        $aliases = new Aliases();

        $aliases->set('@yii', '/yii/framework');
        $this->assertSame('/yii/framework/test/file', $aliases->get('@yii/test/file'));
    }

    public function testComposite(): void
    {
        $aliases = new Aliases();

        $aliases->set('@some/alias', '/www');
        $this->assertSame('/www', $aliases->get('@some/alias'));
    }

    public function testSpecificAliasWhenGeneralIsDefined(): void
    {
        $aliases = new Aliases([
            '@yii' => '/yii/framework',
            '@yii/gii' => '/yii/gii',
            '@yii/gii/assets' => '/yii/gii_assets',
        ]);

        $this->assertSame('/yii/framework', $aliases->get('@yii'));
        $this->assertSame('/yii/gii/test', $aliases->get('@yii/gii/test'));
        $this->assertSame('/yii/framework/giitest', $aliases->get('@yii/giitest'));
        $this->assertSame('/yii/gii_assets', $aliases->get('@yii/gii/assets'));
    }

    public function testNonExisting(): void
    {
        $aliases = new Aliases();

        $erroneousAlias = '@alias_not_exists';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf('Invalid path alias: %s', $erroneousAlias));
        $aliases->get($erroneousAlias);
    }

    public function testSetTrimsTrailingSlashes(): void
    {
        $aliases = new Aliases([
            '@forward' => 'forward//',
            '@backward' => 'backward\\\\',
        ]);

        $this->assertSame('forward', $aliases->get('@forward'));
        $this->assertSame('backward', $aliases->get('@backward'));
    }

    public function testSetOverridesExistingValue(): void
    {
        $aliases = new Aliases([
            '@yii' => '/yii/framework',
        ]);

        $aliases->set('@yii', '/yii');
        $this->assertSame('/yii', $aliases->get('@yii'));
    }

    public function testSetWithoutAt(): void
    {
        $aliases = new Aliases();
        $aliases->set('yii', '/yii');

        $path = $aliases->get('@yii/hello');

        $this->assertSame('/yii/hello', $path);
    }

    public function testRemovesAlias(): void
    {
        $aliases = new Aliases([
            '@yii' => '/yii/framework',
        ]);

        $aliases->remove('yii');

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid path alias: @yii');
        $aliases->get('@yii');
    }

    public function testRemovesSubAlias(): void
    {
        $aliases = new Aliases([
            '@yii' => '/yii/framework',
            '@yii/gii' => '/yii/gii',
        ]);

        $aliases->remove('@yii/gii');

        $this->assertSame('/yii/framework', $aliases->get('@yii'));
        $this->assertSame('/yii/framework/gii', $aliases->get('@yii/gii'));
    }

    public function testConstructConfig(): void
    {
        $aliases = new Aliases([
            '@yii' => '/yii',
            '@gii' => '@yii/gii',
        ]);

        $this->assertSame('/yii', $aliases->get('@yii'));
        $this->assertSame('/yii/gii', $aliases->get('@gii'));
    }

    public function testOrderShouldNotMatter(): void
    {
        $aliases = new Aliases([
            '@gii' => '@yii/gii',
            '@yii' => '/yii',
        ]);

        $this->assertSame('/yii/gii', $aliases->get('@gii'));
    }

    public function testGetAll(): void
    {
        $aliases = new Aliases([
            '@zii' => '@gii/zii',
            '@gii' => '@yii/gii',
            '@yii' => '/yii',
        ]);

        $expected = [
            '@zii' => '/yii/gii/zii',
            '@gii' => '/yii/gii',
            '@yii' => '/yii',
        ];
        $this->assertEquals($expected, $aliases->getAll());

        $expected = [
            '@yii' => '/yii/framework',
            '@yii/gii/assets' => '/yii/gii_assets',
            '@yii/gii' => '/yii/gii',
        ];

        $aliases = new Aliases($expected);

        $this->assertEquals($expected, $aliases->getAll());
    }

    public static function dataCircularReference(): array
    {
        return [
            'itself' => [
                'Circular reference to path alias "@a" detected.',
                ['@a' => '@a'],
                '@a',
            ],
            'itself, path inside alias' => [
                'Circular reference to path alias "@a" detected.',
                ['@a' => '@a'],
                '@a/file',
            ],
            'path inside itself' => [
                'Circular reference to path alias "@a" detected.',
                ['@a' => '@a/b'],
                '@a',
            ],
            'path inside itself, path inside alias' => [
                'Circular reference to path alias "@a" detected.',
                ['@a' => '@a/b'],
                '@a/file',
            ],
            'two aliases' => [
                'Circular reference to path alias "@a" detected.',
                ['@a' => '@b', '@b' => '@a'],
                '@a',
            ],
            'three aliases' => [
                'Circular reference to path alias "@b" detected.',
                ['@a' => '@b', '@b' => '@c/d', '@c' => '@a'],
                '@b',
            ],
            'alias that leads to circular one' => [
                'Circular reference to path alias "@a" detected.',
                ['@start' => '@a/file', '@a' => '@b', '@b' => '@a'],
                '@start',
            ],
            'composite alias' => [
                'Circular reference to path alias "@c/file" detected.',
                ['@a' => '/a', '@a/b' => '@c', '@c' => '@a/b'],
                '@a/b/file',
            ],
        ];
    }

    #[DataProvider('dataCircularReference')]
    public function testCircularReference(string $expectedMessage, array $config, string $alias): void
    {
        $aliases = new Aliases($config);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($expectedMessage);
        $aliases->get($alias);
    }

    public function testCircularReferenceInGetAll(): void
    {
        $aliases = new Aliases([
            '@a' => '@b',
            '@b' => '@a',
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Circular reference to path alias "@b" detected.');
        $aliases->getAll();
    }

    public static function dataSameAliasTwiceWithoutCircularReference(): array
    {
        return [
            'more specific alias replaces the rest' => [
                '/www/build',
                ['@assets' => '@public', '@public' => '/www', '@public/js' => '@assets/build'],
                '@assets/js',
            ],
            'more specific alias keeps the same ending' => [
                '/www/build/js',
                ['@assets' => '@public', '@public' => '/www', '@public/js' => '@assets/build/js'],
                '@assets/js',
            ],
            'alias inside itself is registered separately' => [
                '/www/file',
                ['@a' => '@a/b', '@a/b' => '/www'],
                '@a/file',
            ],
            'alias inside itself is registered separately through another alias' => [
                '/www',
                ['@assets' => '@public', '@public' => '@assets/js', '@public/js' => '/www'],
                '@assets',
            ],
        ];
    }

    #[DataProvider('dataSameAliasTwiceWithoutCircularReference')]
    public function testSameAliasTwiceWithoutCircularReference(string $expected, array $config, string $alias): void
    {
        $aliases = new Aliases($config);

        $this->assertSame($expected, $aliases->get($alias));
    }

    public static function dataGetArray(): array
    {
        return [
            'empty' => [[], []],
            'not-empty' => [['/a/hello', '/b/world', '/c/test'], ['@a/hello', '@b/world', '/c/test']],
        ];
    }

    #[DataProvider('dataGetArray')]
    public function testGetArray(array $expected, array $aliases): void
    {
        $service = new Aliases([
            '@a' => '/a',
            '@b' => '/b',
        ]);

        $this->assertSame($expected, $service->getArray($aliases));
    }
}
