<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test updates that do not end up as expected.
 */
class UnexpectedUpdateResultsTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.close.outdated';

    private bool $updateDowngrades = false;

    private bool $checkoutOfDefaultBranchFailsAfterUpdate = false;

    private int $checkoutsOfDefaultBranch = 0;

    public function testNewVersionIsLowerThanInstalled() : void
    {
        $this->updateDowngrades = true;
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('psr/log was not updated running composer update', $this->cosy);
        self::assertEmpty($this->prParams);
    }

    /**
     * After the update, we check out the default branch again.
     *
     * If that fails, the whole run stops.
     */
    public function testCheckoutOfDefaultBranchFailsAfterUpdate() : void
    {
        $this->checkoutOfDefaultBranchFailsAfterUpdate = true;
        try {
            $this->cosy->run();
            self::fail('Expected the checkout of the default branch to fail');
        } catch (\Exception $e) {
            self::assertEquals('There was an error trying to check out the default branch. The process ended with exit code 1', $e->getMessage());
        }
        $this->assertOutputContainsMessage('error: Your local changes would be overwritten by checkout', $this->cosy);
    }

    protected function placeUpdatedComposerLock() : void
    {
        if (!$this->updateDowngrades) {
            parent::placeUpdatedComposerLock();
            return;
        }
        // The update ends up with a lower version than the one installed.
        $lock = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/composer.close.outdated.lock.updated'));
        $lock->packages[0]->version = '0.9.0';
        file_put_contents($this->dir . '/composer.lock', json_encode($lock));
    }

    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
        if ($cmd !== ['git', 'checkout', 'master']) {
            return;
        }
        $this->checkoutsOfDefaultBranch++;
        // The first checkout is when the run starts. The second one is after
        // the update.
        if ($this->checkoutOfDefaultBranchFailsAfterUpdate && $this->checkoutsOfDefaultBranch === 2) {
            $return = 1;
        }
    }

    /**
     * @param array<string, string> $output
     */
    protected function processLastOutput(array &$output) : void
    {
        if ($this->checkoutOfDefaultBranchFailsAfterUpdate && $this->lastCommand === ['git', 'checkout', 'master'] && $this->checkoutsOfDefaultBranch === 2) {
            $output['stderr'] = 'error: Your local changes would be overwritten by checkout';
        }
    }
}
