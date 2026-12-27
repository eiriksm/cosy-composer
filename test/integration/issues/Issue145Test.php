<?php

namespace eiriksm\CosyComposerTest\integration\issues;

use eiriksm\CosyComposerTest\integration\ComposerUpdateIntegrationBase;

class Issue145Test extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.3';
    protected ?string $composerAssetFiles = 'composer145';
    private int $numberOfIstalls = 0;

    public function testIssue145() : void
    {
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Creating pull request from psrsimplecache100101', $this->cosy);
        $this->assertOutputContainsMessage('Creating pull request from psrlog100113', $this->cosy);
    }

    protected function createUpdateJsonFromData($package, $version, $new_version) : string
    {
        return sprintf('{"installed": [{"name": "psr/simple-cache", "version": "1.0.0", "latest": "1.0.1", "latest-status": "semver-safe-update"}, {"name": "%s", "version": "%s", "latest": "%s", "latest-status": "semver-safe-update"}]}', $package, $version, $new_version);
    }

    protected function handleExecutorReturnCallback($cmd, &$return) : void
    {
        switch ($cmd) {
            case ['composer', 'require', '-n', '--no-ansi', 'psr/simple-cache:1.0.1', '--update-with-dependencies']:
                $this->placeUpdatedComposerLock();
                break;

            case ['composer', 'require', '-n', '--no-ansi', 'psr/log:1.1.3', '--update-with-dependencies']:
                $this->placeUpdatedComposerLock();
                break;

            case ['git', 'checkout', '.']:
                $this->placeInitialComposerLock();
                break;

            case ['composer', 'install', '--no-ansi', '-n']:
                $this->numberOfIstalls++;
                if ($this->numberOfIstalls === 5) {
                    $return = 1;
                }
                break;
        }
    }
}
