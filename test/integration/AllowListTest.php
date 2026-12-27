<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test for allow list filtering.
 */
class AllowListTest extends ComposerUpdateIntegrationBase
{
    protected ?string $composerAssetFiles = 'composer.allow';
    protected bool $hasUpdatedPsrLog = false;
    protected bool $hasUpdatedPsrCache = false;
    protected bool $hasPatchOnly = false;
    protected ?string $packageForUpdateOutput = 'psr/cache';

    public function testAllowList() : void
    {
        $this->runtestExpectedOutput();
        self::assertEquals($this->hasUpdatedPsrLog, false);
        self::assertEquals($this->hasUpdatedPsrCache, true);
        self::assertEquals($this->hasPatchOnly, true);
    }

    protected function createUpdateJsonFromData($package, $version, $new_version) : string
    {
        return '{"installed": [{"name": "psr/log", "version": "1.1.4", "latest": "1.1.0", "latest-status": "semver-safe-update"},{"name": "psr/cache", "version": "1.0.0", "latest": "1.0.1", "latest-status": "semver-safe-update"}]}';
    }

    protected function handleExecutorReturnCallback($cmd, &$return) : void
    {
        $cmd_string = implode(' ', $cmd);
        if (strpos($cmd_string, 'psr/log') !== false) {
            $this->hasUpdatedPsrLog = true;
        }
        if (strpos($cmd_string, 'psr/cache') !== false) {
            $this->hasUpdatedPsrCache = true;
        }
        // This project also just randomly has the composer outdated flag set to
        // patch, so we should do the assertions for that in here as well.
        if (strpos($cmd_string, '--patch-only') !== false) {
            $this->hasPatchOnly = true;
        }
    }
}
