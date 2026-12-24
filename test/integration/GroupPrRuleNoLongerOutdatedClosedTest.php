<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\NamedPrs;

/**
 * Test that a group PR is closed when its group rule has no updates.
 *
 * Scenario: the group rule still exists in the config, and only matches
 * psr/cache. The commit of the group PR lists psr/cache, which has since been
 * updated on the default branch. psr/log is outdated, but it does not match
 * the group rule, so it will not be pushed to the branch of the group.
 *
 * Since neither the packages in the PR nor the group rule have any updates,
 * the PR is no longer relevant and should be closed.
 */
class GroupPrRuleNoLongerOutdatedClosedTest extends CloseOutdatedBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.1.3';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.close.group_rule_up_to_date';
    /** @var bool */
    protected $checkPrUrl = true;
    /** @var int[] */
    protected $expectedClosedPrs = [789];

    protected function handleExecutorReturnCallback($cmd, &$return) : void
    {
        $expected_command = $this->createExpectedCommandForPackage('psr/log');
        if ($expected_command === $cmd) {
            $this->placeUpdatedComposerLock();
        }
    }

    protected function getPrsNamed() : NamedPrs
    {
        $named_prs = new NamedPrs();
        $fake_commit = 'Update group `PSR cache`
------
violinist_metadata:
    source: violinist
    type: group
update_data:
    - { package: psr/cache, from: 1.0.0, to: 1.0.1 }';
        $named_prs->addFromCommit($fake_commit, [
            'number' => 789,
            'title' => 'Update group `PSR cache`',
            'base' => [
                'ref' => 'master',
                'sha' => '123',
            ],
            'head' => [
                'ref' => 'psr-cache',
            ],
        ]);
        return $named_prs;
    }
}
