<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test errors when updating a group of packages.
 */
class GroupUpdateErrorsTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.1.3';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.tg';

    public function testNoLockFile() : void
    {
        unlink($this->dir . '/composer.lock');
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Caught an exception: The group update can not be run without a lock file', $this->cosy);
        self::assertEmpty($this->prParams);
    }

    /**
     * The rule only matches a package that is not in composer.json.
     *
     * This can happen for an indirect dependency, when not only the direct
     * dependencies are checked. This stops the whole run, not only the group.
     */
    public function testNoPackagesInComposerJsonMatchTheRule() : void
    {
        $this->writeComposerJson(['psr/cache' => '^1.0'], [
            'name' => 'PSR log',
            'matchRules' => [$this->getNamesMatchRule('psr/log')],
        ]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('No packages found in composer.json that matches the group rule');
        $this->cosy->run();
    }

    /**
     * @param array<string, string> $require
     * @param array<string, mixed> $rule
     */
    private function writeComposerJson(array $require, array $rule) : void
    {
        file_put_contents($this->dir . '/composer.json', json_encode([
            'require' => $require,
            'extra' => [
                'violinist' => [
                    'check_only_direct_dependencies' => 0,
                    'rules' => [$rule],
                ],
            ],
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function getNamesMatchRule(string $name) : array
    {
        return [
            'type' => 'names',
            'values' => [$name],
        ];
    }
}
