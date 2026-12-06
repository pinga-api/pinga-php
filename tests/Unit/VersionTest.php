<?php

declare(strict_types=1);

namespace Pinga\Tests\Unit;

use Pinga\Pinga;
use Pinga\Version;

final class VersionTest extends \PHPUnit\Framework\TestCase
{
    public function testVersionIsSemver(): void
    {
        self::assertMatchesRegularExpression('/^\d+\.\d+\.\d+(-[0-9A-Za-z.-]+)?$/', Version::VERSION);
        self::assertSame(Version::VERSION, Pinga::VERSION);
    }
}
