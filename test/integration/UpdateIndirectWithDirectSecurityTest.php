<?php

namespace eiriksm\CosyComposerTest\integration;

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

    /**
     * @param string $package
     * @param string $version
     * @param string $new_version
     */
    protected function createUpdateJsonFromData($package, $version, $new_version) : string
    {
        return '{"installed": [{"name": "doctrine/annotations", "version": "1.13.3", "latest": "2.0.5", "latest-status": "semver-safe-update"}, {"name": "drupal/captcha", "version": "2.0.4", "latest": "2.0.5", "latest-status": "semver-safe-update"}]}';
    }
}
