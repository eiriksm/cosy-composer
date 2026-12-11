<?php

namespace eiriksm\CosyComposerTest\integration;

use Violinist\ProjectData\ProjectData;

/**
 * Test that the project data can make us update all, regardless of config.
 */
class ProjectUpdateAllOverrideTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-psr-log';

    private bool $ranComposerUpdateForAll = false;

    public function testProjectOverridesUpdateType() : void
    {
        $project = new ProjectData();
        $project->setUpdateAll(true);
        $this->cosy->setProject($project);
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Config suggested update type update_individual', $this->cosy);
        $this->assertOutputContainsMessage('Override of update type from project data. Probably meaning first run, allowed update all', $this->cosy);
        self::assertTrue($this->ranComposerUpdateForAll);
    }

    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
        if ($cmd === ['composer', 'update']) {
            $this->ranComposerUpdateForAll = true;
        }
    }
}
