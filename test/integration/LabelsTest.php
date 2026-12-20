<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test for labels on sec only, but no sec updates.
 */
class LabelsTest extends LabelTestBase
{
    protected ?string $composerAssetFiles = 'composer.labels';
    protected $hasUpdatedPsrLog = false;
    protected $hasUpdatedPsrCache = false;
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.1.3';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected $checkPrUrl = true;

    protected $expectedLabelAdding = true;

    /**
     * @dataProvider getUpdateVariations
     */
    public function testLabels($should_have_updated) : void
    {
        parent::testLabels($should_have_updated);
        self::assertEquals(['my label over here'], $this->labelsAdded);
    }
}
