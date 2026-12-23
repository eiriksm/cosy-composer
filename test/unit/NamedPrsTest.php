<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\Providers\NamedPrs;
use PHPUnit\Framework\TestCase;

class NamedPrsTest extends TestCase
{
    public function testFromCommit()
    {
        $commit_message = 'Update psr/log

------
update_data:
    package: psr/log
    from: 1.0.0
    to: 1.1.4';
        $named_prs = new NamedPrs();
        $named_prs->addFromCommit($commit_message, [
            'number' => 123,
        ]);
        $prs_retrieved = $named_prs->getPrsFromPackage('psr/log');
        self::assertEquals($prs_retrieved[0]['number'], 123);
    }

    public function testGetKnownPackageNames()
    {
        $named_prs = new NamedPrs();
        self::assertEquals([], $named_prs->getKnownPackageNames());
        $commit_message_log = 'Update psr/log

------
update_data:
    package: psr/log
    from: 1.0.0
    to: 1.1.4';
        $named_prs->addFromCommit($commit_message_log, ['number' => 1]);
        $commit_message_cache = 'Update psr/cache

------
update_data:
    package: psr/cache
    from: 1.0.0
    to: 2.0.0';
        $named_prs->addFromCommit($commit_message_cache, ['number' => 2]);
        $known = $named_prs->getKnownPackageNames();
        self::assertCount(2, $known);
        self::assertContains('psr/log', $known);
        self::assertContains('psr/cache', $known);
    }

    public function testFromCommitWithInvalidYaml() : void
    {
        $commit_message = 'Update psr/log

------
update_data: [this is not valid yaml';
        $named_prs = new NamedPrs();
        $named_prs->addFromCommit($commit_message, [
            'number' => 123,
        ]);
        self::assertEquals([], $named_prs->getKnownPackageNames());
        self::assertEquals([], $named_prs->getPrsFromPackage('psr/log'));
    }

    public function testGroupFromCommit() : void
    {
        $commit_message = 'Update group my-group

------
violinist_metadata:
    source: violinist
    type: group
update_data:
    - { package: vendor/package-a, from: 1.0.0, to: 1.1.0 }
    - { package: vendor/package-b, from: 2.0.0, to: 2.0.1 }';
        $named_prs = new NamedPrs();
        $named_prs->addFromCommit($commit_message, [
            'number' => 123,
            'head' => ['ref' => 'my-group-branch'],
        ]);
        $group_prs = $named_prs->getKnownGroupPrs();
        self::assertCount(1, $group_prs);
        self::assertEquals(['vendor/package-a', 'vendor/package-b'], $group_prs[0]['packages']);
        self::assertEquals(123, $group_prs[0]['pr']['number']);
        // Group PRs should not be treated as PRs for a single package.
        self::assertEquals([], $named_prs->getKnownPackageNames());
        self::assertArrayHasKey('my-group-branch', $named_prs->getAllPrsNamed());
    }

    public function testGroupFromCommitWithoutPackages() : void
    {
        $commit_message = 'Update group my-group

------
violinist_metadata:
    source: violinist
    type: group
update_data:
    - { from: 1.0.0, to: 1.1.0 }
    - { package: [vendor/package-a], from: 2.0.0, to: 2.0.1 }';
        $named_prs = new NamedPrs();
        $named_prs->addFromCommit($commit_message, [
            'number' => 123,
            'head' => ['ref' => 'my-group-branch'],
        ]);
        // Without a package name in the update data, there is nothing to know
        // the group PR by.
        self::assertEquals([], $named_prs->getKnownGroupPrs());
        // It is still not treated as a PR for a single package.
        self::assertEquals([], $named_prs->getKnownPackageNames());
    }
}
