<?php

namespace eiriksm\CosyComposerTest\integration;

use Violinist\ProjectData\ProjectData;

/**
 * Test exporting the ENV variables from the project data.
 */
class ProjectEnvVarsTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-psr-log';

    public function tearDown() : void
    {
        parent::tearDown();
        putenv('VIOLINIST_TEST_VARIABLE');
        unset($_ENV['VIOLINIST_TEST_VARIABLE']);
    }

    public function testLinesWithoutValueAreSkipped() : void
    {
        $project = new ProjectData();
        $project->setEnvString("NOT_A_VARIABLE\nVIOLINIST_TEST_VARIABLE=some value");
        $this->cosy->setProject($project);
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Exporting ENV variable VIOLINIST_TEST_VARIABLE: some value', $this->cosy);
        self::assertEquals('some value', getenv('VIOLINIST_TEST_VARIABLE'));
        self::assertFalse($this->findMessage('NOT_A_VARIABLE', $this->cosy));
    }

    public function testNoProject() : void
    {
        $this->cosy->setProject(null);
        $this->runtestExpectedOutput();
        self::assertFalse($this->findMessage('Exporting ENV variable', $this->cosy));
    }
}
