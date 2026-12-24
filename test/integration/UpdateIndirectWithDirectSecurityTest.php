<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\NamedPrs;
use Violinist\ProjectData\ProjectData;
use Violinist\Slug\Slug;
use Violinist\SymfonyCloudSecurityChecker\SecurityChecker;

/**
 * Test that an indirect-with-direct update is a security update when the
 * indirect dependency it is done for has a security alert.
 *
 * The project requires drupal/recaptcha, and doctrine/annotations is an
 * indirect dependency of it. With allow_update_indirect_with_direct the update
 * of doctrine/annotations is done by updating drupal/recaptcha with its
 * dependencies.
 */
class UpdateIndirectWithDirectSecurityTest extends ComposerUpdateIntegrationBase
{
    protected ?string $composerAssetFiles = 'composer.indirect.direct.security';
    protected ?string $packageForUpdateOutput = 'drupal/recaptcha';
    /**
     * @var string[]
     */
    protected $labelsAdded = [];

    /**
     * @var array<string, bool>
     */
    protected $alerts = [];

    /**
     * The commit each branch points to, when not the default one.
     *
     * @var array<string, string>
     */
    protected $branchShas = [];

    /**
     * Versions to set in the lock file after updating drupal/recaptcha.
     *
     * @var array<string, string>
     */
    protected $lockVersionOverrides = [];

    /**
     * Packages to keep as they were in the lock file before the update.
     *
     * @var string[]
     */
    protected $packagesNotUpdated = [];

    /**
     * @var array<string, array<string, mixed>>
     */
    protected $existingPrs = [];

    /**
     * @var array<int, string[]>
     */
    protected $executedCommands = [];

    public function setUp() : void
    {
        parent::setUp();
        $this->checkPrUrl = true;
        $project = new ProjectData();
        $project->setRoles(['agency']);
        $this->cosy->setProject($project);
        $this->getMockProvider()
            ->method('addLabels')
            ->willReturnCallback(function (array $pr_data, Slug $slug, array $labels) {
                $this->labelsAdded = $labels;
                return true;
            });
    }

    /**
     * @param array<string, bool> $alerts
     */
    protected function setAlerts(array $alerts) : void
    {
        $checker = $this->createMock(SecurityChecker::class);
        $checker->method('checkDirectory')
            ->willReturn($alerts);
        $this->cosy->getCheckerFactory()->setChecker($checker);
    }

    public function testIndirectChildWithAlertIsSecurityUpdate() : void
    {
        $this->setAlerts([
            'doctrine/annotations' => true,
        ]);
        $this->hasAutoMerge = true;
        $this->runtestExpectedOutput();
        self::assertEquals('[SECURITY] Update dependencies of drupal/recaptcha', $this->prParams['title']);
        self::assertEquals('security-branch', $this->prParams['base']);
        self::assertEquals(['updates', 'security'], $this->labelsAdded);
        $this->assertOutputContainsMessage('Of these, doctrine/annotations have security alerts. The update is treated as a security update', $this->cosy);
    }

    public function testIndirectChildWithoutAlertIsRegularUpdate() : void
    {
        $this->setAlerts([]);
        $this->hasAutoMerge = false;
        $this->runtestExpectedOutput();
        self::assertEquals('Update dependencies of drupal/recaptcha', $this->prParams['title']);
        self::assertEquals('master', $this->prParams['base']);
        self::assertEquals(['updates'], $this->labelsAdded);
    }

    public function testOnlyChildWithoutAlertUpdatedIsRegularUpdate() : void
    {
        $this->setAlerts([
            'doctrine/annotations' => true,
        ]);
        // The update moves drupal/captcha, but the vulnerable package stays at
        // the version it had. So the security issue is not fixed by this.
        $this->packagesNotUpdated = ['doctrine/annotations'];
        $this->hasAutoMerge = false;
        $this->runtestExpectedOutput();
        self::assertEquals('Update dependencies of drupal/recaptcha', $this->prParams['title']);
        self::assertEquals('master', $this->prParams['base']);
        self::assertEquals(['updates'], $this->labelsAdded);
    }

    public function testSecurityBranchAtDifferentCommitStillCreatesPr() : void
    {
        $this->setAlerts([
            'doctrine/annotations' => true,
        ]);
        $this->branchShas = ['security-branch' => '456'];
        $this->hasAutoMerge = true;
        $this->runtestExpectedOutput();
        self::assertFalse($this->findMessage('The main branch has changed since we started', $this->cosy));
        self::assertCount(1, $this->prParamsArray);
        self::assertEquals('security-branch', $this->prParams['base']);
    }

    public function testSecurityBranchIsNotCheckedOutAfterUpdate() : void
    {
        $this->setAlerts([
            'doctrine/annotations' => true,
        ]);
        $this->hasAutoMerge = true;
        $this->runtestExpectedOutput();
        self::assertEquals('security-branch', $this->prParams['base']);
        // The repo is cloned with a depth of 1, so only the default branch is
        // available locally. It is also what the next update should start from.
        self::assertNotContains(['git', 'checkout', 'security-branch'], $this->executedCommands);
        self::assertContains(['git', 'checkout', 'master'], $this->executedCommands);
    }

    public function testChildWithAlertBypassesConcurrentLimit() : void
    {
        $this->setAlerts([
            'doctrine/annotations' => true,
        ]);
        $this->setUpReachedConcurrentLimit(true);
        $this->hasAutoMerge = true;
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('The concurrent limit (1) is reached, but the update of drupal/recaptcha is a security update, so we will try to update it anyway.', $this->cosy);
        self::assertEquals('[SECURITY] Update dependencies of drupal/recaptcha', $this->prParams['title']);
    }

    public function testChildWithoutAlertDoesNotBypassConcurrentLimit() : void
    {
        $this->setAlerts([]);
        $this->setUpReachedConcurrentLimit(true);
        $this->checkPrUrl = false;
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Skipping drupal/recaptcha because the number of max concurrent PRs (1) seems to have been reached', $this->cosy);
        self::assertCount(0, $this->prParamsArray);
    }

    public function testChildWithAlertDoesNotBypassConcurrentLimitWhenDisallowed() : void
    {
        $this->setAlerts([
            'doctrine/annotations' => true,
        ]);
        $this->setUpReachedConcurrentLimit(false);
        $this->checkPrUrl = false;
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Skipping drupal/recaptcha because the number of max concurrent PRs (1) seems to have been reached', $this->cosy);
        self::assertCount(0, $this->prParamsArray);
    }

    public function testExistingSecurityPrForChildDoesNotCountTowardsLimit() : void
    {
        $this->setUpExistingSecurityPrForDirect();
        $this->cosy->run();
        self::assertFalse($this->findMessage('Skipping drupal/core-composer-scaffold because the number of max concurrent PRs (1) seems to have been reached', $this->cosy));
        $this->assertNoNewPrForRecaptcha();
    }

    public function testExistingSecurityPrForChildHasMatchingTitle() : void
    {
        $this->setUpExistingSecurityPrForDirect();
        $this->cosy->run();
        self::assertFalse($this->findMessage('Updating the PR of drupal/recaptcha since the computed title does not match the title.', $this->cosy));
        $this->assertNoNewPrForRecaptcha();
    }

    public function testLimitAppliesWhenChildWithAlertIsNotUpdated() : void
    {
        $this->setAlerts([
            'doctrine/annotations' => true,
        ]);
        $this->setUpReachedConcurrentLimit(true);
        $this->addCaptchaUpdate();
        $this->packagesNotUpdated = ['doctrine/annotations'];
        $this->cosy->run();
        $this->assertOutputContainsMessage('Skipping drupal/recaptcha because the number of max concurrent PRs (1) seems to have been reached', $this->cosy);
        self::assertCount(0, $this->prParamsArray);
        self::assertContains(['git', 'checkout', 'master'], $this->executedCommands);
    }

    public function testExistingPrListingTheFixIsSkipped() : void
    {
        $this->setUpExistingSecurityPrForDirect();
        $this->existingPrs['drupalrecaptcha320330']['body'] = "- doctrine/annotations: 1.14.3 (updated from 1.13.3)\n- drupal/recaptcha: 3.3.0 (updated from 3.2.0)\n";
        $this->cosy->run();
        $this->assertOutputContainsMessage('Skipping drupal/recaptcha because a pull request already exists', $this->cosy);
        $this->assertNoNewPrForRecaptcha();
        self::assertNotContains(['git', 'push', 'origin', 'drupalrecaptcha320330', '--force'], $this->executedCommands);
    }

    /**
     * @dataProvider getBodiesWithoutFix
     */
    public function testExistingPrMissingTheFixIsUpdated(string $body) : void
    {
        $this->setUpExistingSecurityPrForDirect();
        // Then the existing PR was a security update also before the alert for the
        // indirect dependency.
        $this->setAlerts([
            'drupal/recaptcha' => true,
            'doctrine/annotations' => true,
        ]);
        $this->existingPrs['drupalrecaptcha320330']['body'] = $body;
        $this->cosy->run();
        self::assertContains(['git', 'push', 'origin', 'drupalrecaptcha320330', '--force'], $this->executedCommands);
        $heads = array_column($this->prParamsArray, 'head');
        self::assertContains('drupalrecaptcha320330', $heads);
        // It should be the same PR, and not an additional one.
        self::assertNotContains('drupalrecaptcha320dependencies', $heads);
    }

    /**
     * @return array<string, string[]>
     */
    public static function getBodiesWithoutFix() : array
    {
        return [
            'empty body' => [''],
            'not listed' => ["- drupal/recaptcha: 3.3.0 (updated from 3.2.0)\n"],
            'older version' => ["- doctrine/annotations: 1.14.2 (updated from 1.13.3)\n- drupal/recaptcha: 3.3.0 (updated from 3.2.0)\n"],
        ];
    }

    /**
     * @dataProvider getExistingPrBaseShas
     */
    public function testUnchangedPrAgainstSecurityBranchIsNotPushedAgain(string $base_sha, bool $expect_push) : void
    {
        $this->setAlerts(['doctrine/annotations' => true]);
        $this->branchShas = ['security-branch' => '456'];
        $this->cosy->run();
        self::assertCount(1, $this->prParamsArray);
        $this->openPrFromLastRun($base_sha);
        $this->cosy->run();
        self::assertEquals($expect_push, $this->hasPushed($this->prParams['head']));
        self::assertCount($expect_push ? 1 : 0, $this->prParamsArray);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function getExistingPrBaseShas() : array
    {
        return [
            'tip of the security branch' => ['456', false],
            'tip of the default branch' => ['123', false],
            'outdated' => ['789', true],
        ];
    }

    public function testChangedPrAgainstSecurityBranchIsPushed() : void
    {
        $this->setAlerts(['doctrine/annotations' => true]);
        $this->branchShas = ['security-branch' => '456'];
        $this->cosy->run();
        $this->openPrFromLastRun('456');
        // The fix is the same, but another package in the update is not.
        $this->lockVersionOverrides = ['drupal/captcha' => '2.0.6'];
        $this->cosy->run();
        self::assertTrue($this->hasPushed($this->prParams['head']));
    }

    public function testGroupWithFixIsSecurityUpdate() : void
    {
        $this->setAlerts(['doctrine/annotations' => true]);
        $this->setGroupRule();
        $this->hasAutoMerge = true;
        $this->runtestExpectedOutput();
        self::assertEquals("[SECURITY]\u{00A0}Update group `recaptcha`", $this->prParams['title']);
        self::assertEquals('security-branch', $this->prParams['base']);
        self::assertEquals(['updates', 'security'], $this->labelsAdded);
    }

    public function testGroupWithoutFixIsRegularUpdate() : void
    {
        $this->setAlerts(['doctrine/annotations' => true]);
        $this->setGroupRule();
        $this->packagesNotUpdated = ['doctrine/annotations'];
        $this->hasAutoMerge = false;
        $this->runtestExpectedOutput();
        self::assertEquals('Update group `recaptcha`', $this->prParams['title']);
        self::assertEquals(['updates'], $this->labelsAdded);
        $this->assertOutputContainsMessage('None of the packages with security alerts (doctrine/annotations) were changed by updating recaptcha', $this->cosy);
    }

    public function testLimitAppliesToGroupWithoutFix() : void
    {
        $this->setAlerts(['doctrine/annotations' => true]);
        $this->setUpReachedConcurrentLimit(true);
        $this->addCaptchaUpdate();
        $this->setGroupRule();
        $this->packagesNotUpdated = ['doctrine/annotations'];
        $this->cosy->run();
        $this->assertOutputContainsMessage('Skipping recaptcha because the number of max concurrent PRs (1) seems to have been reached', $this->cosy);
        self::assertCount(0, $this->prParamsArray);
    }

    /**
     * @dataProvider getGroupVersionsInPr
     */
    public function testExistingGroupPrIsPushedWhenMissingTheFix(string $version, bool $expect_push) : void
    {
        $this->setAlerts(['doctrine/annotations' => true]);
        $this->setGroupRule();
        $this->cosy->run();
        self::assertStringContainsString('| doctrine/annotations | `1.13.3` | `1.14.3` |', $this->prParams['body']);
        $this->openPrFromLastRun('123');
        $this->setGroupRule();
        $this->existingPrs['recaptcha']['body'] = str_replace('`1.14.3`', sprintf('`%s`', $version), $this->existingPrs['recaptcha']['body']);
        $this->cosy->run();
        self::assertEquals('recaptcha', $this->prParams['head']);
        self::assertEquals($expect_push, $this->hasPushed('recaptcha'));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function getGroupVersionsInPr() : array
    {
        return [
            'has the fix' => ['1.14.3', false],
            'older version' => ['1.14.2', true],
        ];
    }

    protected function setGroupRule() : void
    {
        $this->lockVersionOverrides = ['drupal/recaptcha' => '3.3.0'];
        $composer_file = sprintf('%s/composer.json', $this->dir);
        $composer_data = json_decode((string) file_get_contents($composer_file));
        $composer_data->extra->violinist->rules = [
            [
                'name' => 'recaptcha',
                'slug' => 'recaptcha',
                'matchRules' => [
                    ['type' => 'names', 'values' => ['drupal/recaptcha']],
                ],
            ],
        ];
        file_put_contents($composer_file, json_encode($composer_data));
    }

    /**
     * Run again with the PR from the previous run being open.
     */
    protected function openPrFromLastRun(string $base_sha) : void
    {
        $head = $this->prParams['head'];
        $pr = $this->createExistingPr($head, $this->prParams['title']);
        $pr['body'] = $this->prParams['body'];
        $pr['base'] = ['sha' => $base_sha, 'ref' => 'security-branch'];
        $this->mockProvider = null;
        $this->mockProviderFactory = null;
        $this->setUp();
        $this->setAlerts(['doctrine/annotations' => true]);
        $this->existingPrs = [$head => $pr];
        $this->prParamsArray = [];
        $this->prParams = ['head' => $head];
        $this->executedCommands = [];
    }

    protected function hasPushed(string $branch) : bool
    {
        return in_array(['git', 'push', 'origin', $branch, '--force'], $this->executedCommands);
    }

    protected function addCaptchaUpdate() : void
    {
        $update_data = json_decode($this->updateJson);
        $update_data->installed[] = (object) [
            'name' => 'drupal/captcha',
            'version' => '2.0.4',
            'latest' => '2.0.5',
            'latest-status' => 'semver-safe-update',
        ];
        $this->updateJson = (string) json_encode($update_data);
    }

    /**
     * Use up the limit of 1 with an up to date PR for another package.
     */
    protected function setUpReachedConcurrentLimit(bool $allow_security_updates) : void
    {
        $this->setConcurrentLimitConfig($allow_security_updates);
        $this->updateJson = '{"installed": [{"name": "drupal/core-composer-scaffold", "version": "9.5.10", "latest": "9.5.11", "latest-status": "semver-safe-update"}, {"name": "doctrine/annotations", "version": "1.13.3", "latest": "1.14.3", "latest-status": "semver-safe-update"}]}';
        $this->existingPrs = [
            'drupalcorecomposerscaffold95109511' => $this->createExistingPr('drupalcorecomposerscaffold95109511', 'Update drupal/core-composer-scaffold from 9.5.10 to 9.5.11'),
        ];
    }

    /**
     * The direct dependency is outdated, only the child has an alert, and the
     * up to date security PR for this is already there.
     */
    protected function setUpExistingSecurityPrForDirect() : void
    {
        $this->setAlerts([
            'doctrine/annotations' => true,
        ]);
        $this->setConcurrentLimitConfig(true);
        $this->checkPrUrl = false;
        $this->updateJson = '{"installed": [{"name": "drupal/recaptcha", "version": "3.2.0", "latest": "3.3.0", "latest-status": "semver-safe-update"}, {"name": "doctrine/annotations", "version": "1.13.3", "latest": "1.14.3", "latest-status": "semver-safe-update"}, {"name": "drupal/core-composer-scaffold", "version": "9.5.10", "latest": "9.5.11", "latest-status": "semver-safe-update"}]}';
        $this->lockVersionOverrides = ['drupal/recaptcha' => '3.3.0'];
        // The title from the message factory has a non-breaking space after the
        // security prefix.
        $this->existingPrs = [
            'drupalrecaptcha320330' => $this->createExistingPr('drupalrecaptcha320330', "[SECURITY]\u{00A0}Update drupal/recaptcha from 3.2.0 to 3.3.0"),
        ];
    }

    protected function assertNoNewPrForRecaptcha() : void
    {
        foreach ($this->prParamsArray as $params) {
            self::assertStringNotContainsString('drupal/recaptcha', $params['title']);
        }
    }

    protected function setConcurrentLimitConfig(bool $allow_security_updates) : void
    {
        $composer_file = sprintf('%s/composer.json', $this->dir);
        $composer_data = json_decode((string) file_get_contents($composer_file));
        $composer_data->extra->violinist->number_of_concurrent_updates = 1;
        $composer_data->extra->violinist->allow_security_updates_on_concurrent_limit = (int) $allow_security_updates;
        file_put_contents($composer_file, json_encode($composer_data));
    }

    /**
     * @return array<string, mixed>
     */
    protected function createExistingPr(string $branch, string $title) : array
    {
        return [
            'base' => [
                'sha' => $this->defaultSha,
            ],
            'number' => 123,
            'title' => $title,
            'head' => [
                'ref' => $branch,
            ],
        ];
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
    }

    protected function placeUpdatedComposerLock() : void
    {
        $lock_file = sprintf('%s/composer.lock', $this->dir);
        $original_packages = [];
        foreach (json_decode((string) file_get_contents($lock_file))->packages as $package) {
            $original_packages[$package->name] = $package;
        }
        parent::placeUpdatedComposerLock();
        $lock = json_decode((string) file_get_contents($lock_file));
        foreach ($lock->packages as $delta => $package) {
            if (in_array($package->name, $this->packagesNotUpdated)) {
                $lock->packages[$delta] = $original_packages[$package->name];
            }
            if (isset($this->lockVersionOverrides[$package->name])) {
                $package->version = $this->lockVersionOverrides[$package->name];
                $package->source->reference = $this->lockVersionOverrides[$package->name];
            }
        }
        file_put_contents($lock_file, json_encode($lock));
    }

    /**
     * @param string $package
     * @param string $version
     * @param string $new_version
     */
    protected function createUpdateJsonFromData($package, $version, $new_version) : string
    {
        return '{"installed": [{"name": "doctrine/annotations", "version": "1.13.3", "latest": "1.14.3", "latest-status": "semver-safe-update"}, {"name": "drupal/captcha", "version": "2.0.4", "latest": "2.0.5", "latest-status": "semver-safe-update"}]}';
    }
}
