<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test for config where "extends" is an array of configs.
 */
class ExtendsArrayTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.1.3';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer-non-dev';

    public function testExtendsArray() : void
    {
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('The project config declares extends: ["extends-a.json","extends-b.json"]', $this->cosy);
        // An option only set in the first config.
        $this->assertOutputContainsMessage('The option number_of_concurrent_updates is set to 5', $this->cosy);
        $this->assertOutputContainsMessage('The config option number_of_concurrent_updates was set by the extends config extends-a.json', $this->cosy);
        // An option only set in the second config.
        $this->assertOutputContainsMessage('The extends config extends-b.json set these options: branch_prefix', $this->cosy);
    }

    protected function createComposerFileFromFixtures($dir, $filename) : void
    {
        $composer_data = (object) [
            'require' => (object) [
                'psr/log' => '^1.1',
            ],
            'extra' => (object) [
                'violinist' => (object) [
                    'extends' => [
                        'extends-a.json',
                        'extends-b.json',
                    ],
                ],
            ],
        ];
        file_put_contents("$dir/composer.json", json_encode($composer_data));
        file_put_contents("$dir/extends-a.json", json_encode([
            'number_of_concurrent_updates' => 5,
        ]));
        file_put_contents("$dir/extends-b.json", json_encode([
            'branch_prefix' => 'from-extends-b/',
        ]));
    }
}
