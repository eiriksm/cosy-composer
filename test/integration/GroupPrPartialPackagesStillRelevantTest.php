<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\NamedPrs;

/**
 * Test that a group PR is not closed while the group still has updates.
 *
 * Scenario: the group rule matches psr/log and psr/cache. When the group PR
 * was created, only psr/cache was outdated, so the commit of the PR only lists
 * psr/cache in its update_data. Since then, psr/cache was updated on the
 * default branch, and psr/log got a new release.
 *
 * The group PR is still relevant, since the group has an update for psr/log,
 * and the same branch will be used for it. So the PR should not be closed
 * (and then re-created as a new PR in the same run), but kept open and
 * updated.
 */
class GroupPrPartialPackagesStillRelevantTest extends CloseOutdatedBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.1.3';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.close.group_partial';
    /** @var bool */
    protected $checkPrUrl = true;
    /** @var int[] */
    protected $expectedClosedPrs = [];

    protected function handleExecutorReturnCallback($cmd, &$return) : void
    {
        if (is_array($cmd) && count(array_intersect(['composer', 'update', 'psr/log'], $cmd)) === 3) {
            $this->placeUpdatedComposerLock();
        }
    }

    protected function getPrsNamed() : NamedPrs
    {
        $named_prs = new NamedPrs();
        $fake_commit = 'Update group `PSR packages`
------
violinist_metadata:
    source: violinist
    type: group
update_data:
    - { package: psr/cache, from: 1.0.0, to: 1.0.1 }';
        $named_prs->addFromCommit($fake_commit, [
            'number' => 789,
            'title' => 'Update group `PSR packages`',
            'base' => [
                'ref' => 'master',
                'sha' => '123',
            ],
            'head' => [
                'ref' => 'psr-packages',
            ],
        ]);
        return $named_prs;
    }
}
