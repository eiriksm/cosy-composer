<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\Providers\NamedPrs;
use PHPUnit\Framework\TestCase;

/**
 * When a package got the first of its open update requests.
 */
class NamedPrsOpenSinceTest extends TestCase
{
    public function testOpenSinceIsNullWithoutOpenPrs() : void
    {
        $named_prs = new NamedPrs();

        self::assertNull($named_prs->getOpenSinceForPackage('psr/log'));
    }

    public function testOpenSinceUsesCreationTime() : void
    {
        $named_prs = new NamedPrs();
        $named_prs->addFromCommit($this->createPackageCommitMessage('psr/log'), [
            'number' => 1,
            'created_at' => '2026-03-01T10:00:00Z',
        ]);

        self::assertEquals(new \DateTimeImmutable('2026-03-01T10:00:00Z'), $named_prs->getOpenSinceForPackage('psr/log'));
        self::assertNull($named_prs->getOpenSinceForPackage('psr/cache'));
    }

    public function testOpenSinceFromCommitMetadataWins() : void
    {
        $named_prs = new NamedPrs();
        $named_prs->addFromCommit($this->createPackageCommitMessage('psr/log', "open_since: '2026-01-01T00:00:00+00:00'"), [
            'number' => 1,
            'created_at' => '2026-03-01T10:00:00Z',
        ]);

        self::assertEquals(new \DateTimeImmutable('2026-01-01T00:00:00+00:00'), $named_prs->getOpenSinceForPackage('psr/log'));
    }

    public function testOpenSinceReadsAnUnquotedDate() : void
    {
        $named_prs = new NamedPrs();
        $named_prs->addFromCommit($this->createPackageCommitMessage('psr/log', 'open_since: 2026-01-01T00:00:00+00:00'), [
            'number' => 1,
            'created_at' => '2026-03-01T10:00:00Z',
        ]);

        self::assertEquals(new \DateTimeImmutable('2026-01-01T00:00:00+00:00'), $named_prs->getOpenSinceForPackage('psr/log'));
    }

    public function testOpenSinceIsTheEarliestOfThePackagesPrs() : void
    {
        $named_prs = new NamedPrs();
        $named_prs->addFromCommit($this->createPackageCommitMessage('psr/log'), [
            'number' => 1,
            'created_at' => '2026-03-01T10:00:00Z',
        ]);
        $named_prs->addFromCommit($this->createPackageCommitMessage('psr/log'), [
            'number' => 2,
            'created_at' => '2026-02-01T10:00:00Z',
        ]);

        self::assertEquals(new \DateTimeImmutable('2026-02-01T10:00:00Z'), $named_prs->getOpenSinceForPackage('psr/log'));
    }

    public function testOpenSinceIgnoresUnusableTimes() : void
    {
        $named_prs = new NamedPrs();
        $named_prs->addFromCommit($this->createPackageCommitMessage('psr/log', 'open_since: not a date'), [
            'number' => 1,
            'created_at' => '',
        ]);
        $named_prs->addFromCommit($this->createPackageCommitMessage('psr/cache'), [
            'number' => 2,
        ]);

        self::assertNull($named_prs->getOpenSinceForPackage('psr/log'));
        self::assertNull($named_prs->getOpenSinceForPackage('psr/cache'));
    }

    private function createPackageCommitMessage(string $package, string $metadata = '') : string
    {
        return "Update $package

------
violinist_metadata:
    source: violinist
    type: package
" . ($metadata ? "    $metadata\n" : '') . "update_data:
    package: $package
    from: 1.0.0
    to: 1.1.4";
    }
}
