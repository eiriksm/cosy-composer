<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test errors from the git commands when creating the branch for an update.
 *
 * The update is skipped, and the error is logged.
 */
class GitCommandsErrorsTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-psr-log';

    private bool $branchCheckoutFails = false;

    private bool $mainBranchMovesWhenCommitting = false;

    private bool $hasCommitted = false;

    private bool $hasPushed = false;

    public function testCheckoutOfNewBranchFails() : void
    {
        $this->branchCheckoutFails = true;
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Caught an exception: There was an error checking out branch psrlog100102. Exit code was 128', $this->cosy);
        $this->assertOutputContainsMessage("fatal: a branch named 'psrlog100102' already exists", $this->cosy);
        self::assertFalse($this->hasPushed);
        self::assertEmpty($this->prParams);
    }

    public function testMainBranchChangedBeforePush() : void
    {
        $this->mainBranchMovesWhenCommitting = true;
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Caught an exception: The main branch has changed since we started. Aborting to be safe.', $this->cosy);
        self::assertFalse($this->hasPushed);
        self::assertEmpty($this->prParams);
    }

    protected function getDefaultSha() : ?string
    {
        // Someone pushed to the main branch after we started.
        if ($this->mainBranchMovesWhenCommitting && $this->hasCommitted) {
            return '456';
        }
        return parent::getDefaultSha();
    }

    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
        if ($this->branchCheckoutFails && $cmd === ['git', 'checkout', '-b', 'psrlog100102']) {
            $return = 128;
        }
        if (array_slice($cmd, 0, 2) === ['git', 'commit']) {
            $this->hasCommitted = true;
        }
        if (array_slice($cmd, 0, 2) === ['git', 'push']) {
            $this->hasPushed = true;
        }
    }

    /**
     * @param array<string, string> $output
     */
    protected function processLastOutput(array &$output) : void
    {
        if ($this->branchCheckoutFails && $this->lastCommand === ['git', 'checkout', '-b', 'psrlog100102']) {
            $output['stderr'] = "fatal: a branch named 'psrlog100102' already exists";
        }
    }
}
