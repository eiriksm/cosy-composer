<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test a group update where a dependency is removed from the lock file.
 *
 * The removed package is not in the group, so the group is still updated,
 * and the removed package is part of the list of updates in the PR.
 */
class GroupUpdateRemovedDependencyTest extends ComposerUpdateIntegrationBase
{
    protected ?string $composerAssetFiles = 'composer.tg';
    /**
     * @var bool
     */
    protected $checkPrUrl = true;
    /**
     * @var string
     */
    protected $updateJson = '{
    "installed": [
        {
            "name": "psr/log",
            "direct-dependency": true,
            "version": "1.1.3",
            "latest": "1.1.4",
            "latest-status": "semver-safe-update"
        },
        {
            "name": "psr/cache",
            "direct-dependency": true,
            "version": "1.0.0",
            "latest": "1.0.1",
            "latest-status": "semver-safe-update"
        }
    ]
}';

    public function testRemovedDependencyIsListed() : void
    {
        $this->runtestExpectedOutput();
        self::assertStringContainsString('vendor/old-dependency', $this->prParams['body']);
    }

    protected function placeInitialComposerLock() : void
    {
        $lock = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/composer.tg.lock'));
        // A dependency that is no longer needed after the update.
        $lock->packages[] = (object) [
            'name' => 'vendor/old-dependency',
            'version' => '1.0.0',
        ];
        file_put_contents($this->dir . '/composer.lock', json_encode($lock));
    }

    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
        $group_command = ['composer', 'update', 'psr/log', 'psr/cache'];
        if (count(array_intersect($group_command, $cmd)) === count($group_command)) {
            $this->placeComposerLockContentsFromFixture('composer.tg.lock.updated', $this->dir);
        }
    }
}
