<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Exceptions\OutsideProcessingHoursException;

/**
 * Test for time frame processing hours.
 */
class TimeFrameTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.timeframe';

    public function testTimeFrame() : void
    {
        $this->expectException(OutsideProcessingHoursException::class);
        $this->runtestExpectedOutput();
    }

    public function testTimeFrameWrongFormat() : void
    {
        $this->composerAssetFiles = 'composer.timeframe_wrong';
        $this->createComposerFileFromFixtures($this->dir, sprintf('%s.json', $this->composerAssetFiles));
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('The timeframe should consist of two 24 hour format times separated by a dash ("-")');
        $this->runtestExpectedOutput();
    }

    public function testTimeFrameNotOutside() : void
    {
        $this->composerAssetFiles = 'composer.timeframe_allowed';
        $this->createComposerFileFromFixtures($this->dir, sprintf('%s.json', $this->composerAssetFiles));
        $this->runtestExpectedOutput();
    }
}
