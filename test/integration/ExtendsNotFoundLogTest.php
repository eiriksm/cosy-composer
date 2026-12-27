<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test the log messages when the extends config can not be found.
 *
 * The config library silently ignores an extends config it can not find, so
 * the run logs it. The project also uses a custom vendor-dir, which is the
 * most likely reason an installed extends config is not found.
 */
class ExtendsNotFoundLogTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.close.outdated';
    /** @var bool */
    protected $checkPrUrl = true;

    public function testExtendsNotFoundIsLogged() : void
    {
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('The project config declares extends: "vendor\/not-installed-config"', $this->cosy);
        $this->assertOutputContainsMessage('No config options were taken from the extends config "vendor\/not-installed-config"', $this->cosy);
        $this->assertOutputContainsMessage('The project uses a custom vendor-dir (custom-vendor)', $this->cosy);
        self::assertFalse($this->findMessage('set these options', $this->cosy));
    }

    /**
     * @param string $dir
     * @param string $filename
     */
    protected function createComposerFileFromFixtures($dir, $filename) : void
    {
        $composer_data = (object) [
            'require' => (object) [
                'psr/log' => '^1.0',
            ],
            'config' => (object) [
                'vendor-dir' => 'custom-vendor',
            ],
            'extra' => (object) [
                'violinist' => (object) [
                    'extends' => 'vendor/not-installed-config',
                ],
            ],
        ];
        file_put_contents("$dir/composer.json", json_encode($composer_data));
    }
}
