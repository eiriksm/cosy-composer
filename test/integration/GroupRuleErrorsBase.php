<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Base for testing that a group rule that can not be used does not stop the run.
 *
 * The tests put the broken group first, and a valid group with psr/log after
 * it. The valid group should still get its PR.
 */
abstract class GroupRuleErrorsBase extends ComposerUpdateIntegrationBase
{
    protected ?string $composerAssetFiles = 'composer.tg';
    /**
     * @var bool
     */
    protected $checkPrUrl = true;

    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
        // The update of the valid group.
        if (array_slice($cmd, 0, 2) === ['composer', 'update'] && in_array('psr/log', $cmd, true)) {
            $this->placeComposerLockContentsFromFixture('composer.tg.lock.updated', $this->dir);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $rules
     */
    protected function writeComposerJson(array $rules) : void
    {
        file_put_contents($this->dir . '/composer.json', json_encode([
            'require' => [
                'psr/log' => '^1.0',
                'psr/cache' => '^1.0',
            ],
            'extra' => [
                'violinist' => [
                    'check_only_direct_dependencies' => 0,
                    'rules' => $rules,
                ],
            ],
        ]));
    }

    /**
     * Set the packages composer outdated lists, in this order.
     *
     * @param string[] $package_names
     */
    protected function setOutdated(array $package_names) : void
    {
        $versions = [
            'vendor/indirect' => ['1.0.0', '1.1.0'],
            'psr/log' => ['1.1.3', '1.1.4'],
            'psr/cache' => ['1.0.0', '1.0.1'],
        ];
        $installed = [];
        foreach ($package_names as $name) {
            $installed[] = [
                'name' => $name,
                'version' => $versions[$name][0],
                'latest' => $versions[$name][1],
                'latest-status' => 'semver-safe-update',
            ];
        }
        $this->updateJson = json_encode(['installed' => $installed]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getNamesMatchRule(string $name) : array
    {
        return [
            'type' => 'names',
            'values' => [$name],
        ];
    }
}
