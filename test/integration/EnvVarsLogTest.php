<?php

namespace eiriksm\CosyComposerTest\integration;

use Violinist\ProjectData\ProjectData;

/**
 * Test that we do not log the values of the environment variables we export.
 */
class EnvVarsLogTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'empty';

    public function tearDown() : void
    {
        parent::tearDown();
        putenv('COSY_TEST_SECRET');
        unset($_ENV['COSY_TEST_SECRET']);
    }

    public function testValueIsExportedButNotLogged() : void
    {
        $project = new ProjectData();
        // The second one is skipped, since the variable is already set by then.
        $project->setEnvString("COSY_TEST_SECRET=first-secret=value\nCOSY_TEST_SECRET=second-secret");
        $this->cosy->setProject($project);
        $this->runtestExpectedOutput();

        self::assertSame('first-secret=value', getenv('COSY_TEST_SECRET'));
        self::assertSame('first-secret=value', $_ENV['COSY_TEST_SECRET']);
        $this->assertOutputContainsMessage('Exporting ENV variable COSY_TEST_SECRET', $this->cosy);
        self::assertFalse($this->findMessage('first-secret', $this->cosy));
        self::assertFalse($this->findMessage('second-secret', $this->cosy));
    }
}
