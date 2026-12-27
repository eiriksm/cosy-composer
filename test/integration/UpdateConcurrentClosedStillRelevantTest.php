<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\NamedPrs;

class UpdateConcurrentClosedStillRelevantTest extends ComposerUpdateIntegrationBase
{
    protected ?string $composerAssetFiles = 'composer.concurrent.update_branch';
    private ?string $sha = null;

    public function setUp() : void
    {
        parent::setUp();
        $this->sha = '123';
        $this->updateJson = '{"installed": [{"name": "psr/cache", "version": "1.0.0", "latest": "1.0.1", "latest-status": "semver-safe-update"},{"name": "psr/log", "version": "1.1.3", "latest": "1.1.4", "latest-status": "semver-safe-update"}]}';
    }

    public function testUpdateConcurrentWithOutdatedBranch() : void
    {
        $this->sha = '456';
        $this->runtestExpectedOutput();
        // This means we expect the first package (psr/cache) to be updated, since the PR is out of date. This should
        // show in the messages then.
        $log = $this->cosy->getOutput();
        $this->assertOutputContainsMessage('Creating pull request from psrlog113114', $this->cosy);
        $msg = $this->findMessage('Running composer update for package psr/cache', $this->cosy);
        self::assertFalse($msg);
    }

    protected function handleExecutorReturnCallback($cmd, &$return) : void
    {
        $packages = [
            'psr/log',
            'psr/cache',
        ];
        foreach ($packages as $package) {
            $expected_command = $this->createExpectedCommandForPackage($package);
            if ($expected_command === $cmd) {
                $this->placeUpdatedComposerLock();
            }
        }
    }

    protected function getPrsNamed() : NamedPrs
    {
        return NamedPrs::createFromArray([
            'psrlog113114' => [
                'base' => [
                    'sha' => $this->sha,
                ],
                'number' => 123,
                'title' => 'Update psr/cache from 1.0.0 to 1.0.1',
                'head' => [
                    'ref' => 'psrlog113114',
                ],
            ],
        ]);
    }

    protected function getBranchesFlattened() : array
    {
        return [
            'psrlog113114',
        ];
    }
}
