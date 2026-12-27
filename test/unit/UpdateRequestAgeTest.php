<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\UpdateRequestAge;
use PHPUnit\Framework\TestCase;

class UpdateRequestAgeTest extends TestCase
{
    /**
     * @dataProvider ageProvider
     */
    public function testIsOlderThan(string $maximum_age, string $now, bool $expected) : void
    {
        $open_since = new \DateTimeImmutable('2026-01-15T12:00:00+00:00');

        self::assertSame($expected, UpdateRequestAge::isOlderThan($open_since, $maximum_age, new \DateTimeImmutable($now)));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function ageProvider() : array
    {
        return [
            'days, just before' => ['14d', '2026-01-29T11:59:59+00:00', false],
            'days, exactly' => ['14d', '2026-01-29T12:00:00+00:00', true],
            'weeks, just before' => ['8w', '2026-03-12T11:59:59+00:00', false],
            'weeks, exactly' => ['8w', '2026-03-12T12:00:00+00:00', true],
            'months, just before' => ['3m', '2026-04-15T11:59:59+00:00', false],
            'months, exactly' => ['3m', '2026-04-15T12:00:00+00:00', true],
            'other time zone' => ['14d', '2026-01-29T13:00:00+01:00', true],
        ];
    }

    /**
     * @dataProvider invalidAgeProvider
     */
    public function testInvalidAgeIsNeverPassed(string $maximum_age) : void
    {
        $open_since = new \DateTimeImmutable('2000-01-01T00:00:00+00:00');

        self::assertFalse(UpdateRequestAge::isOlderThan($open_since, $maximum_age, new \DateTimeImmutable('2026-01-01T00:00:00+00:00')));
    }

    /**
     * @return array<int, array{string}>
     */
    public static function invalidAgeProvider() : array
    {
        return [
            [''],
            ['0w'],
            ['8'],
            ['8y'],
            ['8 weeks'],
        ];
    }
}
