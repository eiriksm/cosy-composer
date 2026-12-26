<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test that packages without a latest version in composer outdated are skipped.
 *
 * Composer outdated has been seen to include packages like this:
 * {"name": "symfony/css-selector", "version": "v2.8.49", "description": "..."}
 */
class OutdatedItemWithoutLatestTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-psr-log';

    public function testItemWithoutLatestIsSkipped() : void
    {
        $this->updateJson = '{"installed": [{"name": "psr/log", "version": "1.0.0", "description": "Common interface for logging libraries"}]}';
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('No updates found', $this->cosy);
        self::assertEmpty($this->prParams);
    }
}
