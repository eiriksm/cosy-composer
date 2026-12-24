<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\NamedPrs;
use Github\Exception\ValidationFailedException;
use Violinist\ProjectData\ProjectData;
use Violinist\Slug\Slug;
use Violinist\SymfonyCloudSecurityChecker\SecurityChecker;

/**
 * Test that a group is a security update when a package with an alert is
 * updated by it.
 */
class GroupsSecurityUpdateTest extends ComposerUpdateIntegrationBase
{
    const BRANCH = 'allpackages';
    const REGULAR_TITLE = 'Update group `All packages`';
    const SECURITY_TITLE = "[SECURITY]\u{00A0}Update group `All packages`";

    protected ?string $composerAssetFiles = 'composer-groups-automerge-method-security';
    /**
     * @var string
     */
    protected $updateJson = '{"installed": [{"name": "psr/log", "version": "1.0.0", "latest": "1.0.1", "latest-status": "semver-safe-update"}, {"name": "symfony/console", "version": "5.0.0", "latest": "5.0.1", "latest-status": "semver-safe-update"}]}';

    /**
     * @var string[]
     */
    private $labelsAdded = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    private $existingPrs = [];

    /**
     * @var array<int|string, array<string, mixed>>
     */
    private $prsUpdated = [];

    /**
     * @var array<string, string>
     */
    private $branchShas = [];

    /**
     * @var array<int, string[]>
     */
    private $executedCommands = [];

    public function setUp() : void
    {
        parent::setUp();
        $project = new ProjectData();
        $project->setRoles(['agency']);
        $this->cosy->setProject($project);
        $this->getMockProvider()
            ->method('addLabels')
            ->willReturnCallback(function (array $pr_data, Slug $slug, array $labels) {
                $this->labelsAdded = $labels;
                return true;
            });
        $this->getMockProvider()
            ->method('updatePullRequest')
            ->willReturnCallback(function (Slug $slug, $number, array $params) {
                $this->prsUpdated[$number] = $params;
            });
        $this->setViolinistConfig([]);
    }

    public function testGroupWithUpdatedAlertPackageIsSecurityUpdate() : void
    {
        $this->setAlerts(['psr/log']);
        $this->cosy->run();
        $this->assertSecurityPr();
        $this->assertOutputContainsMessage('The group All packages has packages with security alerts: psr/log.', $this->cosy);
    }

    public function testGroupWithoutAlertsIsRegularUpdate() : void
    {
        $this->setAlerts([]);
        $this->cosy->run();
        $this->assertRegularPr();
    }

    public function testGroupWhereAlertPackageIsNotUpdatedIsRegularUpdate() : void
    {
        $this->setAlerts(['symfony/console']);
        $this->cosy->run();
        $this->assertRegularPr();
        $this->assertOutputContainsMessage('None of the packages with security alerts (symfony/console) were changed by updating All packages. Treating it as a regular update', $this->cosy);
    }

    public function testSecurityBranchAtDifferentCommit() : void
    {
        $this->setAlerts(['psr/log']);
        $this->branchShas = ['security-branch' => '456'];
        $this->cosy->run();
        $this->assertSecurityPr();
        self::assertNotContains(['git', 'checkout', 'security-branch'], $this->executedCommands);
        self::assertContains(['git', 'checkout', 'master'], $this->executedCommands);
    }

    public function testRuleConfigOverridesGlobalConfig() : void
    {
        $this->setAlerts(['psr/log']);
        $this->setViolinistConfig([], [
            'labels_security' => ['rule-security'],
            'default_branch_security' => 'rule-security-branch',
            'automerge_method_security' => 'squash',
        ]);
        $this->cosy->run();
        self::assertEquals('rule-security-branch', $this->prParams['base']);
        self::assertEquals(['updates', 'rule-security'], $this->labelsAdded);
        self::assertEquals('squash', $this->autoMergeParams['merge_method']);
    }

    public function testRuleConfigCanSetRegularTargetBranch() : void
    {
        $this->setAlerts([]);
        $this->setViolinistConfig([], ['default_branch' => 'develop']);
        $this->cosy->run();
        self::assertEquals('develop', $this->prParams['base']);
        self::assertContains(['git', 'checkout', 'master'], $this->executedCommands);
        self::assertNotContains(['git', 'checkout', 'develop'], $this->executedCommands);
    }

    /**
     * @dataProvider getLimitCases
     *
     * @param array<string, mixed> $config
     * @param array<string, mixed> $rule_config
     */
    public function testConcurrentLimit(array $config, array $rule_config, string $alert, bool $expect_pr) : void
    {
        $this->setAlerts([$alert]);
        $this->setViolinistConfig($config + ['number_of_concurrent_updates' => 1], $rule_config);
        // The limit is used up by another package.
        $this->cosy->getPrCounter()->countPr('vendor/other');
        $this->cosy->run();
        if ($expect_pr) {
            $this->assertSecurityPr();
            return;
        }
        self::assertCount(0, $this->prParamsArray);
        $this->assertOutputContainsMessage('Skipping All packages because the number of max concurrent PRs (1) seems to have been reached', $this->cosy);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function getLimitCases() : array
    {
        $on = ['allow_security_updates_on_concurrent_limit' => 1];
        $off = ['allow_security_updates_on_concurrent_limit' => 0];
        return [
            'allowed' => [$on, [], 'psr/log', true],
            'not allowed' => [$off, [], 'psr/log', false],
            'allowed by the rule' => [$off, $on, 'psr/log', true],
            'allowed, but package with alert not updated' => [$on, [], 'symfony/console', false],
        ];
    }

    public function testExistingRegularPrIsRetargetedWhenAlertArrives() : void
    {
        $this->setAlerts(['psr/log']);
        $this->setExistingPr('master', "| psr/log | `1.0.0` | `1.0.1` |\n");
        $this->cosy->run();
        // Creating one would result in two PRs, since the target is different.
        self::assertCount(0, $this->prParamsArray);
        self::assertEquals([123], array_keys($this->prsUpdated));
        self::assertEquals(self::SECURITY_TITLE, $this->prsUpdated[123]['title']);
        self::assertEquals('security-branch', $this->prsUpdated[123]['base']);
        self::assertEquals(['updates', 'security'], $this->labelsAdded);
        self::assertTrue($this->automergeEnabled);
        // It already has the fix, so there is no new code to push.
        self::assertNotContains(['git', 'push', 'origin', self::BRANCH, '--force'], $this->executedCommands);
    }

    public function testExistingPrMissingTheFixGetsNewCode() : void
    {
        $this->setAlerts(['psr/log']);
        $this->setExistingPr('master', "| symfony/console | `5.0.0` | `5.0.1` |\n");
        $this->cosy->run();
        self::assertCount(0, $this->prParamsArray);
        self::assertEquals([123], array_keys($this->prsUpdated));
        self::assertContains(['git', 'push', 'origin', self::BRANCH, '--force'], $this->executedCommands);
    }

    public function testExistingPrWithSameTargetIsUpdated() : void
    {
        $this->setAlerts(['psr/log']);
        $this->setViolinistConfig(['default_branch_security' => '']);
        $this->setExistingPr('master', "| psr/log | `1.0.0` | `1.0.1` |\n");
        $this->cosy->run();
        self::assertEquals([123], array_keys($this->prsUpdated));
        self::assertEquals(self::SECURITY_TITLE, $this->prsUpdated[123]['title']);
        self::assertEquals('master', $this->prsUpdated[123]['base']);
    }

    private function assertSecurityPr() : void
    {
        self::assertCount(1, $this->prParamsArray);
        self::assertEquals(self::BRANCH, $this->prParams['head']);
        self::assertEquals(self::SECURITY_TITLE, $this->prParams['title']);
        self::assertEquals('security-branch', $this->prParams['base']);
        self::assertEquals(['updates', 'security'], $this->labelsAdded);
        self::assertTrue($this->automergeEnabled);
        self::assertEquals('rebase', $this->autoMergeParams['merge_method']);
    }

    private function assertRegularPr() : void
    {
        self::assertCount(1, $this->prParamsArray);
        self::assertEquals(self::BRANCH, $this->prParams['head']);
        self::assertEquals(self::REGULAR_TITLE, $this->prParams['title']);
        self::assertEquals('master', $this->prParams['base']);
        self::assertEquals(['updates'], $this->labelsAdded);
        self::assertFalse($this->automergeEnabled);
    }

    /**
     * @param string[] $packages
     */
    private function setAlerts(array $packages) : void
    {
        $checker = $this->createMock(SecurityChecker::class);
        $checker->method('checkDirectory')
            ->willReturn(array_fill_keys($packages, true));
        $this->cosy->getCheckerFactory()->setChecker($checker);
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $rule_config
     */
    private function setViolinistConfig(array $config, array $rule_config = []) : void
    {
        $composer_file = sprintf('%s/composer.json', $this->dir);
        $composer_data = json_decode((string) file_get_contents($composer_file));
        $composer_data->extra->violinist = (object) ($config + [
            'labels' => ['updates'],
            'labels_security' => ['security'],
            'default_branch_security' => 'security-branch',
            'automerge_security' => 1,
            'automerge_method_security' => 'rebase',
            'rules' => [
                (object) [
                    'name' => 'All packages',
                    'matchRules' => [
                        (object) ['type' => 'names', 'values' => ['psr/*', 'symfony/*']],
                    ],
                    'config' => (object) $rule_config,
                ],
            ],
        ]);
        file_put_contents($composer_file, json_encode($composer_data));
    }

    private function setExistingPr(string $target_branch, string $body) : void
    {
        $this->existingPrs = [
            self::BRANCH => [
                'number' => 123,
                'title' => self::REGULAR_TITLE,
                'body' => $body,
                'html_url' => $this->fakePrUrl,
                'base' => [
                    'sha' => $this->defaultSha,
                    'ref' => $target_branch,
                ],
                'head' => [
                    'ref' => self::BRANCH,
                ],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    protected function createPullRequest(Slug $slug, array $params)
    {
        $existing = $this->existingPrs[$params['head']] ?? null;
        if ($existing && $existing['base']['ref'] === $params['base']) {
            throw new ValidationFailedException('The PR exists');
        }
        return parent::createPullRequest($slug, $params);
    }

    protected function getPrsNamed() : NamedPrs
    {
        return NamedPrs::createFromArray($this->existingPrs);
    }

    protected function getDefaultShaForBranch(string $branch) : ?string
    {
        return $this->branchShas[$branch] ?? parent::getDefaultShaForBranch($branch);
    }

    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
        $this->executedCommands[] = $cmd;
        if (array_slice($cmd, 0, 2) === ['composer', 'update']) {
            // Only psr/log is updated.
            $this->placeComposerLockContentsFromFixture('composer-groups-automerge-method-security.lock.updated_psr_log', $this->dir);
        }
    }
}
