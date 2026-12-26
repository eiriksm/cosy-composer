<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Helpers;
use eiriksm\CosyComposer\Providers\NamedPrs;
use Symfony\Component\Yaml\Yaml;
use Violinist\SymfonyCloudSecurityChecker\SecurityChecker;

/**
 * Freezing with allow_update_indirect_with_direct.
 *
 * The project requires drupal/recaptcha, and doctrine/annotations and
 * drupal/captcha are indirect dependencies of it. drupal/recaptcha has had an
 * open update request for longer than maximum_update_request_age.
 */
class UpdateIndirectWithDirectMaximumUpdateRequestAgeTest extends ComposerUpdateIntegrationBase
{
    protected ?string $composerAssetFiles = 'composer.indirect.direct.security';

    protected ?string $packageForUpdateOutput = 'drupal/recaptcha';

    private const FROZEN_MESSAGE = 'Skipping drupal/recaptcha because it has had an open update request since';

    private const SECURITY_MESSAGE = 'Not freezing drupal/recaptcha';

    private const UPDATE_MESSAGE = 'Running composer update for package drupal/recaptcha';

    public function setUp() : void
    {
        parent::setUp();
        $composer_file = sprintf('%s/composer.json', $this->dir);
        $composer_data = json_decode((string) file_get_contents($composer_file));
        $composer_data->extra->violinist->number_of_concurrent_updates = 1;
        $composer_data->extra->violinist->maximum_update_request_age = '8w';
        file_put_contents($composer_file, json_encode($composer_data));
    }

    /**
     * An indirect dependency with a security alert makes it a security update.
     */
    public function testSecurityUpdateThroughIndirectDependencyIsNotFrozen() : void
    {
        $this->setAlerts(['doctrine/annotations' => true]);
        $this->cosy->run();

        $this->assertOutputContainsMessage(self::SECURITY_MESSAGE, $this->cosy);
        self::assertFalse($this->findMessage(self::FROZEN_MESSAGE, $this->cosy));
        $this->assertOutputContainsMessage(self::UPDATE_MESSAGE, $this->cosy);
    }

    /**
     * Only its indirect dependency with a security alert is outdated.
     */
    public function testSecurityUpdateOnlyThroughIndirectDependencyIsNotFrozen() : void
    {
        $this->setAlerts(['doctrine/annotations' => true]);
        $this->setOnlyIndirectDependenciesOutdated();
        $this->cosy->run();

        $this->assertOutputContainsMessage(self::SECURITY_MESSAGE, $this->cosy);
        self::assertFalse($this->findMessage(self::FROZEN_MESSAGE, $this->cosy));
        $this->assertOutputContainsMessage(self::UPDATE_MESSAGE, $this->cosy);
    }

    /**
     * Its outdated indirect dependencies do not bring it back.
     */
    public function testFrozenPackageIsNotUpdatedForItsIndirectDependencies() : void
    {
        $this->setAlerts([]);
        $this->cosy->run();

        $this->assertOutputContainsMessage(self::FROZEN_MESSAGE, $this->cosy);
        self::assertFalse($this->findMessage(self::UPDATE_MESSAGE, $this->cosy));
    }

    /**
     * Only its indirect dependencies are outdated, not drupal/recaptcha itself.
     */
    public function testPackageOutdatedOnlyThroughIndirectDependenciesIsFrozen() : void
    {
        $this->setAlerts([]);
        $this->setOnlyIndirectDependenciesOutdated();
        $this->cosy->run();

        $this->assertOutputContainsMessage(self::FROZEN_MESSAGE, $this->cosy);
        self::assertFalse($this->findMessage(self::UPDATE_MESSAGE, $this->cosy));
    }

    /**
     * @param array<string, bool> $alerts
     */
    private function setAlerts(array $alerts) : void
    {
        $checker = $this->createMock(SecurityChecker::class);
        $checker->method('checkDirectory')
            ->willReturn($alerts);
        $this->cosy->getCheckerFactory()->setChecker($checker);
    }

    private function setOnlyIndirectDependenciesOutdated() : void
    {
        $this->updateJson = '{"installed": [{"name": "doctrine/annotations", "version": "1.13.3", "latest": "1.14.3", "latest-status": "semver-safe-update"}, {"name": "drupal/captcha", "version": "2.0.4", "latest": "2.0.5", "latest-status": "semver-safe-update"}]}';
    }

    protected function getPrsNamed() : NamedPrs
    {
        $pr = [
            'base' => [
                'sha' => '456',
            ],
            'number' => 123,
            'title' => 'Update drupal/recaptcha from 3.2.0 to 3.3.0',
            'created_at' => (new \DateTimeImmutable('-10 weeks'))->format(\DateTimeInterface::ATOM),
            'head' => [
                'ref' => 'drupalrecaptcha320330',
            ],
        ];
        $metadata = [
            'violinist_metadata' => [
                'source' => 'violinist',
                'type' => 'package',
            ],
            'update_data' => [
                'package' => 'drupal/recaptcha',
                'from' => '3.2.0',
                'to' => '3.3.0',
            ],
        ];
        $named_prs = NamedPrs::createFromArray([$pr]);
        $named_prs->addFromCommit(sprintf("Update drupal/recaptcha\n\n%s\n%s", Helpers::getCommitMessageSeparator(), Yaml::dump($metadata)), $pr);
        return $named_prs;
    }

    /**
     * @param string $package
     * @param string $version
     * @param string $new_version
     */
    protected function createUpdateJsonFromData($package, $version, $new_version) : string
    {
        return '{"installed": [{"name": "drupal/recaptcha", "version": "3.2.0", "latest": "3.3.0", "latest-status": "semver-safe-update"}, {"name": "doctrine/annotations", "version": "1.13.3", "latest": "1.14.3", "latest-status": "semver-safe-update"}]}';
    }
}
