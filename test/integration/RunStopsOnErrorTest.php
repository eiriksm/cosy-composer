<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Exceptions\GitCloneException;
use Violinist\ProjectData\ProjectData;

/**
 * Test errors that stop the run before any updates are made.
 */
class RunStopsOnErrorTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-psr-log';

    private bool $configBranchCloneFails = false;

    private bool $invalidComposerJsonOnDefaultBranch = false;

    private bool $outdatedOutputIsNotJson = false;

    public function tearDown() : void
    {
        parent::tearDown();
        putenv('config_branch');
        unset($_ENV['config_branch']);
    }

    public function testConfigBranchCloneFails() : void
    {
        $project = new ProjectData();
        $project->setEnvString('config_branch=config');
        $this->cosy->setProject($project);
        $this->configBranchCloneFails = true;
        try {
            $this->cosy->run();
            self::fail('Expected the clone of the config branch to fail');
        } catch (GitCloneException $e) {
            self::assertEquals('Problem with git clone of the config branch. Exit code was 1', $e->getMessage());
        }
        $this->assertOutputContainsMessage('stdout from git clone', $this->cosy);
        $this->assertOutputContainsMessage('stderr from git clone', $this->cosy);
    }

    public function testInvalidComposerJsonOnDefaultBranch() : void
    {
        $this->invalidComposerJsonOnDefaultBranch = true;
        self::expectException(\InvalidArgumentException::class);
        self::expectExceptionMessage('Invalid composer.json file');
        $this->cosy->run();
    }

    public function testOutdatedOutputIsNotJson() : void
    {
        $this->outdatedOutputIsNotJson = true;
        try {
            $this->cosy->run();
            self::fail('Expected the output of composer outdated to not be parsed');
        } catch (\Exception $e) {
            self::assertEquals('The output for available updates could not be parsed as JSON', $e->getMessage());
        }
        $this->assertOutputContainsMessage('This is not JSON', $this->cosy);
        $this->assertOutputContainsMessage('stderr from composer outdated', $this->cosy);
    }

    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
        $is_config_branch_clone = array_slice($cmd, 0, 2) === ['git', 'clone'] && in_array('-b', $cmd, true);
        if ($is_config_branch_clone && $this->configBranchCloneFails) {
            $return = 1;
        }
        // The composer.json is valid when we start, but not on the default
        // branch we switch to.
        if ($cmd === ['git', 'checkout', 'master'] && $this->invalidComposerJsonOnDefaultBranch) {
            file_put_contents($this->dir . '/composer.json', 'This is not JSON');
        }
    }

    /**
     * @param array<string, string> $output
     */
    protected function processLastOutput(array &$output) : void
    {
        $last_command = implode(' ', $this->lastCommand);
        if ($this->configBranchCloneFails && strpos($last_command, 'git clone') === 0) {
            $output['stdout'] = 'stdout from git clone';
            $output['stderr'] = 'stderr from git clone';
        }
        if ($this->outdatedOutputIsNotJson && strpos($last_command, 'composer outdated') === 0) {
            $output['stdout'] = 'This is not JSON';
            $output['stderr'] = 'stderr from composer outdated';
        }
    }
}
