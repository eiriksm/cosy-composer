<?php

namespace eiriksm\CosyComposerTest\integration;

class BlockListTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'eiriksm/fake-package';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.1';

    /**
     * Test that block list works.
     *
     * @dataProvider getBlockListOptions
     */
    public function testNoUpdatesBecauseBlocklisted(string $opt) : void
    {
        $composer_contents = '{"require": {"drupal/core": "8.0.0"}, "extra": {"violinist": { "' . $opt . '": ["eiriksm/fake-package"]}}}';
        $this->massageComposerJson($composer_contents);
        file_put_contents(sprintf('%s/composer.json', $this->dir), $composer_contents);
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Skipping update of eiriksm/fake-package because it is on the block list', $this->cosy);
        $this->assertOutputContainsMessage('No updates found', $this->cosy);
    }

    /**
     * Block list with wildcard should also totally work.
     *
     * @dataProvider getBlockListOptions
     */
    public function testNoUpdatesBecauseBlockListedWildcard(string $opt) : void
    {
        $composer_contents = '{"require": {"drupal/core": "8.0.0"}, "extra": {"violinist": { "' . $opt . '": ["eiriksm/*"]}}}';
        $this->massageComposerJson($composer_contents);
        file_put_contents(sprintf('%s/composer.json', $this->dir), $composer_contents);
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Skipping update of eiriksm/fake-package because it is on the block list by pattern', $this->cosy);
        $this->assertOutputContainsMessage('No updates found', $this->cosy);
    }

    protected function massageComposerJson(string &$composer_contents) : void
    {
        // This is a no-op for now. It's here for the base class.
    }

    /**
     * @return array<int, array{string}>
     */
    public function getBlockListOptions() : array
    {
        return [
            [
                'blocklist',
            ],
            [
                // The old deprecated option name that we still support.
                'blacklist',
            ],
        ];
    }
}
