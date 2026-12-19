<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposerTest\integration\ComposerUpdateIntegrationBase;

/**
 * Test for branch prefix.
 */
class BranchPrefixTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composerbranch';
    protected $checkPrUrl = true;

    public function testBranchPrefixUsed() : void
    {
        $this->runtestExpectedOutput();
        self::assertEquals('my_prefixpsrlog100114', $this->prParams["head"]);
    }

    public function testBranchPrefixUsedNotLatest() : void
    {
        // Set latest version to be newer than the updated version
        $this->packageVersionForToUpdateOutput = '1.2.4';
        $this->setUp();
        $this->runtestExpectedOutput();
        self::assertEquals('my_prefixpsrlog100114', $this->prParams["head"]);
    }
}
