<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\NamedPrs;

/**
 * Test closing of group PRs that are no longer relevant.
 *
 * Scenario: a group PR updates psr/cache and vendor/not-installed. None of
 * the packages in the group are outdated any more, so the PR should be
 * closed.
 */
class GroupPrNoLongerRelevantClosedTest extends CloseOutdatedBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.1.3';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.close.updated_package';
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
        $fake_commit = 'Update group my-group
------
violinist_metadata:
    source: violinist
    type: group
update_data:
    - { package: psr/cache, from: 1.0.0, to: 1.0.1 }
    - { package: vendor/not-installed, from: 1.0.0, to: 1.1.0 }';
        $named_prs->addFromCommit($fake_commit, [
            'number' => 789,
            'title' => 'Update group my-group',
            'base' => [
                'ref' => 'master',
                'sha' => '123',
            ],
            'head' => [
                'ref' => 'violinist-group-my-group',
            ],
        ]);
        return $named_prs;
    }
}
