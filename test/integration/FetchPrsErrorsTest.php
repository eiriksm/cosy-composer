<?php

namespace eiriksm\CosyComposerTest\integration;

use Github\Exception\RuntimeException;

/**
 * Test that errors when fetching PRs, branches and commit info are ignored.
 */
class FetchPrsErrorsTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-psr-log';
    /**
     * @var bool
     */
    protected $checkPrUrl = true;

    public function testFetchingPrsFails() : void
    {
        $calls = 0;
        // Only fail the first time, which is when we look for existing PRs.
        // The PRs are also fetched later, right before pushing.
        $this->getMockProvider()
            ->method('getPrsNamed')
            ->willReturnCallback(function () use (&$calls) {
                $calls++;
                if ($calls === 1) {
                    throw new RuntimeException('Could not fetch the PRs');
                }
            });
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Had a runtime exception with the fetching of branches and Prs: Could not fetch the PRs', $this->cosy);
    }

    public function testFetchingCommitTimestampFails() : void
    {
        $this->getMockProvider()
            ->method('getDefaultBaseTimestamp')
            ->willThrowException(new \Exception('Could not fetch the commit timestamp'));
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Current commit SHA for master is 123', $this->cosy);
        self::assertFalse($this->findMessage('Current commit timestamp', $this->cosy));
    }
}
