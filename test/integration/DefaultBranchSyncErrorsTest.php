<?php

namespace eiriksm\CosyComposerTest\integration;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Covers the error handling when switching to the default branch.
 */
class DefaultBranchSyncErrorsTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-psr-log';

    /**
     * Which step should fail.
     *
     * One of the keys from the data provider.
     */
    private string $failingStep = '';

    /**
     * Set when the fetch timed out, so the output for it can be faked.
     */
    private bool $fetchTimedOut = false;

    /**
     * @dataProvider failingCommandProvider
     */
    public function testFailingCommand(string $step, string $expected_message, string $stdout, string $stderr) : void
    {
        $this->failingStep = $step;
        try {
            $this->cosy->run();
            self::fail('Expected an exception when the step ' . $step . ' failed');
        } catch (\Exception $e) {
            self::assertEquals($expected_message, $e->getMessage());
        }
        $this->assertOutputContainsMessage($stdout, $this->cosy);
        $this->assertOutputContainsMessage($stderr, $this->cosy);
    }

    /**
     * @return array<string, array{string, string, string, string}>
     */
    public static function failingCommandProvider() : array
    {
        return [
            'set-branches' => [
                'set-branches',
                'There was an error trying to configure default branch',
                'stdout from set-branches',
                'stderr from set-branches',
            ],
            'fetch' => [
                'fetch',
                'There was an error trying to fetch default branch',
                'stdout from fetch',
                'stderr from fetch',
            ],
            'checkout' => [
                'checkout',
                'There was an error trying to switch to default branch',
                'stdout from checkout',
                'stderr from checkout',
            ],
        ];
    }

    public function testFetchTimesOut() : void
    {
        $this->failingStep = 'fetch-timeout';
        try {
            $this->cosy->run();
            self::fail('Expected the fetch of the default branch to time out');
        } catch (ProcessTimedOutException $e) {
            self::assertStringContainsString('exceeded the timeout of 240 seconds', $e->getMessage());
        }
        $this->assertOutputContainsMessage('Fetching the default branch timed out. Output up until the timeout follows.', $this->cosy);
        $this->assertOutputContainsMessage('stdout: stdout from fetch-timeout', $this->cosy);
        $this->assertOutputContainsMessage('stderr: stderr from fetch-timeout', $this->cosy);
    }

    public function testFetchTimesOutAndOutputCanNotBeRead() : void
    {
        $this->failingStep = 'fetch-timeout-no-output';
        try {
            $this->cosy->run();
            self::fail('Expected the fetch of the default branch to time out');
        } catch (ProcessTimedOutException $e) {
            self::assertStringContainsString('exceeded the timeout of 240 seconds', $e->getMessage());
        }
        $this->assertOutputContainsMessage('Fetching the default branch timed out. Output up until the timeout follows.', $this->cosy);
        $this->assertOutputContainsMessage('Could not read the output of the command: No output available', $this->cosy);
    }

    protected function placeInitialComposerLock() : void
    {
        $this->placeComposerLockContentsFromFixture('composer-psr-log.lock', $this->dir);
    }

    protected function placeUpdatedComposerLock() : void
    {
        $this->placeComposerLockContentsFromFixture('composer-psr-log.lock.updated', $this->dir);
    }

    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
        if ($cmd === ['git', 'remote', 'set-branches', 'origin', '*'] && $this->failingStep === 'set-branches') {
            $return = 1;
        }
        $is_fetch = array_slice($cmd, 0, 2) === ['git', 'fetch'];
        if ($is_fetch && $this->failingStep === 'fetch') {
            $return = 1;
        }
        if ($is_fetch && in_array($this->failingStep, ['fetch-timeout', 'fetch-timeout-no-output'], true)) {
            $this->fetchTimedOut = true;
            $process = new Process($cmd);
            $process->setTimeout(240);
            throw new ProcessTimedOutException($process, ProcessTimedOutException::TYPE_GENERAL);
        }
        if ($cmd === ['git', 'checkout', 'master'] && $this->failingStep === 'checkout') {
            $return = 1;
        }
    }

    /**
     * @param array<string, string> $output
     */
    protected function processLastOutput(array &$output) : void
    {
        if ($this->fetchTimedOut) {
            if ($this->failingStep === 'fetch-timeout-no-output') {
                throw new \RuntimeException('No output available');
            }
            $output['stdout'] = 'stdout from fetch-timeout';
            $output['stderr'] = 'stderr from fetch-timeout';
            return;
        }
        if (!$this->failingStep || empty($this->lastCommand)) {
            return;
        }
        $last_command = implode(' ', $this->lastCommand);
        $commands_per_step = [
            'set-branches' => 'git remote set-branches',
            'fetch' => 'git fetch',
            'checkout' => 'git checkout master',
        ];
        if (empty($commands_per_step[$this->failingStep])) {
            return;
        }
        if (strpos($last_command, $commands_per_step[$this->failingStep]) === 0) {
            $output['stdout'] = 'stdout from ' . $this->failingStep;
            $output['stderr'] = 'stderr from ' . $this->failingStep;
        }
    }
}
