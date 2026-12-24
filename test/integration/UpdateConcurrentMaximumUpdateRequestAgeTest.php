<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Helpers;
use eiriksm\CosyComposer\Providers\NamedPrs;
use Symfony\Component\Yaml\Yaml;
use Violinist\SymfonyCloudSecurityChecker\SecurityChecker;

/**
 * Freezing of packages whose update request is older than
 * maximum_update_request_age.
 *
 * psr/cache has an open update request, and its base is behind the default
 * branch, so without freezing it would be updated. psr/log is waiting in the
 * queue behind it.
 */
class UpdateConcurrentMaximumUpdateRequestAgeTest extends ComposerUpdateIntegrationBase
{
    protected ?string $composerAssetFiles = 'composer.concurrent.two';

    private const FROZEN_MESSAGE = 'Skipping psr/cache because it has had an open update request since';

    private const SECURITY_MESSAGE = 'Not freezing psr/cache';

    private const THROTTLED_MESSAGE = 'Skipping psr/log because the number of max concurrent PRs (1) seems to have been reached';

    private string $prCreatedAt = '';

    private string $prOpenSince = '';

    /**
     * @var string[]
     */
    private array $commitMetadata = [];

    /**
     * @var string[][]
     */
    private array $commands = [];

    private int $prListings = 0;

    public function setUp() : void
    {
        parent::setUp();
        $this->updateJson = '{"installed": [{"name": "psr/cache", "version": "1.0.0", "latest": "1.0.1", "latest-status": "semver-safe-update"},{"name": "psr/log", "version": "1.1.3", "latest": "1.1.4", "latest-status": "semver-safe-update"}]}';
        $this->prCreatedAt = $this->weeksAgo(10);
    }

    public function testOldUpdateRequestIsFrozen() : void
    {
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => 1,
            'maximum_update_request_age' => '8w',
        ]);
        $this->runtestExpectedOutput();

        $this->assertOutputContainsMessage(self::FROZEN_MESSAGE, $this->cosy);
        $this->assertPsrCacheWasRebuilt(false);
        // It no longer takes the only slot.
        $this->assertPsrLogWasUpdated(true);
    }

    public function testOldUpdateRequestIsFrozenWithSecurityBypass() : void
    {
        // The bypass is about security updates, and this is not one.
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => 1,
            'maximum_update_request_age' => '8w',
            'allow_security_updates_on_concurrent_limit' => 1,
        ]);
        $this->runtestExpectedOutput();

        $this->assertOutputContainsMessage(self::FROZEN_MESSAGE, $this->cosy);
        $this->assertPsrCacheWasRebuilt(false);
        $this->assertPsrLogWasUpdated(true);
    }

    public function testSecurityUpdateIsNotFrozenAndCountsWithoutSecurityBypass() : void
    {
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => 1,
            'maximum_update_request_age' => '8w',
        ]);
        $this->markPackageAsSecurityUpdate('psr/cache');
        $this->runtestExpectedOutput();

        $this->assertOutputContainsMessage(self::SECURITY_MESSAGE, $this->cosy);
        self::assertFalse($this->findMessage(self::FROZEN_MESSAGE, $this->cosy));
        $this->assertPsrCacheWasRebuilt(true);
        self::assertArrayHasKey('open_since', $this->getCommitMetadataForPackage('psr/cache')['violinist_metadata']);
        // Like any security update without the bypass, it takes the slot.
        $this->assertPsrLogWasUpdated(false);
    }

    public function testSecurityUpdateIsNotFrozenAndDoesNotCountWithSecurityBypass() : void
    {
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => 1,
            'maximum_update_request_age' => '8w',
            'allow_security_updates_on_concurrent_limit' => 1,
        ]);
        $this->markPackageAsSecurityUpdate('psr/cache');
        $this->runtestExpectedOutput();

        $this->assertOutputContainsMessage(self::SECURITY_MESSAGE, $this->cosy);
        self::assertFalse($this->findMessage(self::FROZEN_MESSAGE, $this->cosy));
        $this->assertPsrCacheWasRebuilt(true);
        self::assertArrayHasKey('open_since', $this->getCommitMetadataForPackage('psr/cache')['violinist_metadata']);
        // The bypass keeps it out of the limit, so psr/log gets the slot.
        $this->assertPsrLogWasUpdated(true);
    }

    /**
     * @dataProvider withoutMaximumAgeProvider
     */
    public function testNothingIsFrozenWithoutMaximumAge(bool $security_bypass, bool $security_update, bool $psr_log_updated) : void
    {
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => 1,
            'maximum_update_request_age' => null,
            'allow_security_updates_on_concurrent_limit' => $security_bypass ? 1 : null,
        ]);
        if ($security_update) {
            $this->markPackageAsSecurityUpdate('psr/cache');
        }
        $this->runtestExpectedOutput();

        // Everything works as before: freezing is not considered, the old
        // update request is updated, and it counts toward the limit as usual.
        self::assertFalse($this->findMessage(self::FROZEN_MESSAGE, $this->cosy));
        self::assertFalse($this->findMessage(self::SECURITY_MESSAGE, $this->cosy));
        $this->assertPsrCacheWasRebuilt(true);
        self::assertArrayNotHasKey('open_since', $this->getCommitMetadataForPackage('psr/cache')['violinist_metadata']);
        $this->assertPsrLogWasUpdated($psr_log_updated);
    }

    /**
     * @return array<string, array{bool, bool, bool}>
     */
    public static function withoutMaximumAgeProvider() : array
    {
        // Security bypass, security update, psr/log updated.
        return [
            'neither' => [false, false, false],
            'security bypass' => [true, false, false],
            'security update' => [false, true, false],
            // Only a security update with the bypass leaves the slot free.
            'security bypass and security update' => [true, true, true],
        ];
    }

    /**
     * @dataProvider withoutConcurrentLimitProvider
     */
    public function testNothingIsFrozenWithoutConcurrentLimit(bool $maximum_age, bool $security_bypass, bool $security_update) : void
    {
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => null,
            'maximum_update_request_age' => $maximum_age ? '8w' : null,
            'allow_security_updates_on_concurrent_limit' => $security_bypass ? 1 : null,
        ]);
        if ($security_update) {
            $this->markPackageAsSecurityUpdate('psr/cache');
        }
        $this->runtestExpectedOutput();

        // Without a limit there is no queue, so everything works as before:
        // freezing is not considered, and the old update request is updated.
        self::assertFalse($this->findMessage(self::FROZEN_MESSAGE, $this->cosy));
        self::assertFalse($this->findMessage(self::SECURITY_MESSAGE, $this->cosy));
        $this->assertPsrCacheWasRebuilt(true);
        self::assertArrayNotHasKey('open_since', $this->getCommitMetadataForPackage('psr/cache')['violinist_metadata']);
        $this->assertPsrLogWasUpdated(true);
    }

    /**
     * @return array<string, array{bool, bool, bool}>
     */
    public static function withoutConcurrentLimitProvider() : array
    {
        // Maximum age, security bypass, security update.
        return [
            'nothing' => [false, false, false],
            'security bypass' => [false, true, false],
            'security update' => [false, false, true],
            'security bypass and security update' => [false, true, true],
            'maximum age' => [true, false, false],
            'maximum age and security bypass' => [true, true, false],
            'maximum age and security update' => [true, false, true],
            'maximum age, security bypass and security update' => [true, true, true],
        ];
    }

    public function testFrozenUpdateRequestCostsNothing() : void
    {
        $this->onlyPsrCacheIsOutdated();
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => 1,
            'maximum_update_request_age' => '8w',
        ]);
        $this->runtestExpectedOutput();

        $this->assertOutputContainsMessage(self::FROZEN_MESSAGE, $this->cosy);
        $this->assertPsrCacheWasRebuilt(false);
        // Only the listing at the start, which happens either way.
        self::assertSame(1, $this->prListings, 'listings of open update requests');
    }

    public function testOutdatedUpdateRequestIsRebuiltWhenNotFrozen() : void
    {
        // The same update request, but too recent to be frozen.
        $this->prCreatedAt = $this->weeksAgo(2);
        $this->onlyPsrCacheIsOutdated();
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => 1,
            'maximum_update_request_age' => '8w',
        ]);
        $this->runtestExpectedOutput();

        self::assertFalse($this->findMessage(self::FROZEN_MESSAGE, $this->cosy));
        $this->assertPsrCacheWasRebuilt(true);
        // Before pushing, the open update requests are listed again.
        self::assertSame(2, $this->prListings, 'listings of open update requests');
    }

    public function testRecentUpdateRequestIsNotFrozen() : void
    {
        $this->prCreatedAt = $this->weeksAgo(2);
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => 1,
            'maximum_update_request_age' => '8w',
        ]);
        $this->runtestExpectedOutput();

        self::assertFalse($this->findMessage(self::FROZEN_MESSAGE, $this->cosy));
        $this->assertOutputContainsMessage('Creating pull request from psrcache100101', $this->cosy);
        $this->assertOutputContainsMessage(self::THROTTLED_MESSAGE, $this->cosy);
    }

    public function testAgeCountsFromOpenSinceInCommitMetadata() : void
    {
        // The update request itself is new, but it replaced one that was
        // opened ten weeks ago.
        $this->prCreatedAt = $this->weeksAgo(1);
        $this->prOpenSince = $this->weeksAgo(10);
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => 1,
            'maximum_update_request_age' => '8w',
        ]);
        $this->runtestExpectedOutput();

        $this->assertOutputContainsMessage(self::FROZEN_MESSAGE, $this->cosy);
        $this->assertOutputContainsMessage('Running composer update for package psr/log', $this->cosy);
    }

    public function testFrozenPackageGetsNoUpdateRequestForNewerVersion() : void
    {
        // psr/cache 1.0.2 is out, while the open update request is for 1.0.1.
        $this->updateJson = '{"installed": [{"name": "psr/cache", "version": "1.0.0", "latest": "1.0.2", "latest-status": "semver-safe-update"},{"name": "psr/log", "version": "1.1.3", "latest": "1.1.4", "latest-status": "semver-safe-update"}]}';
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => 1,
            'maximum_update_request_age' => '8w',
        ]);
        $this->runtestExpectedOutput();

        $this->assertOutputContainsMessage(self::FROZEN_MESSAGE, $this->cosy);
        self::assertFalse($this->findMessage('Running composer update for package psr/cache', $this->cosy));
        $this->assertOutputContainsMessage('Running composer update for package psr/log', $this->cosy);
    }

    public function testUpdatedRequestRecordsWhenTheFirstWasOpened() : void
    {
        $this->prCreatedAt = $this->weeksAgo(3);
        $this->setViolinistConfig([
            'number_of_concurrent_updates' => 2,
            'maximum_update_request_age' => '8w',
        ]);
        $this->runtestExpectedOutput();

        $this->assertOutputContainsMessage('Creating pull request from psrcache100101', $this->cosy);
        $psr_cache_metadata = $this->getCommitMetadataForPackage('psr/cache')['violinist_metadata'];
        self::assertEquals(new \DateTimeImmutable($this->prCreatedAt), new \DateTimeImmutable($psr_cache_metadata['open_since']));
        // psr/log had no open update request, so its age starts now.
        self::assertArrayNotHasKey('open_since', $this->getCommitMetadataForPackage('psr/log')['violinist_metadata']);
    }

    /**
     * @param string[] $cmd
     * @param mixed $return
     */
    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
        $this->commands[] = $cmd;
        foreach (['psr/log', 'psr/cache'] as $package) {
            if ($this->createExpectedCommandForPackage($package) === $cmd) {
                $this->placeUpdatedComposerLock();
            }
        }
        // Between two updates Violinist checks out the default branch again,
        // which in a real run puts its lock file back. Without that, the
        // second package would already look updated.
        if ($cmd === ['git', 'checkout', '.']) {
            $this->placeInitialComposerLock();
        }
        if (($cmd[0] ?? null) === 'git' && ($cmd[1] ?? null) === 'commit') {
            $this->commitMetadata[] = (string) end($cmd);
        }
    }

    protected function getPrsNamed() : NamedPrs
    {
        // On GitHub, GitLab and Bitbucket alike, this is one API call to list
        // the open update requests and one more for each of them.
        $this->prListings++;
        $pr = [
            'base' => [
                'sha' => '456',
            ],
            'number' => 123,
            'title' => 'Update psr/cache from 1.0.0 to 1.0.1',
            'created_at' => $this->prCreatedAt,
            'head' => [
                'ref' => 'psrcache100101',
            ],
        ];
        $metadata = [
            'violinist_metadata' => [
                'source' => 'violinist',
                'type' => 'package',
            ],
            'update_data' => [
                'package' => 'psr/cache',
                'from' => '1.0.0',
                'to' => '1.0.1',
            ],
        ];
        if ($this->prOpenSince) {
            $metadata['violinist_metadata']['open_since'] = $this->prOpenSince;
        }
        $named_prs = NamedPrs::createFromArray([$pr]);
        $named_prs->addFromCommit(sprintf("Update psr/cache\n\n%s\n%s", Helpers::getCommitMessageSeparator(), Yaml::dump($metadata)), $pr);
        return $named_prs;
    }

    /**
     * @return string[]
     */
    protected function getBranchesFlattened() : array
    {
        return [
            'psrcache100101',
        ];
    }

    /**
     * @param array<string, mixed> $values
     *   A value of null removes the option.
     */
    private function setViolinistConfig(array $values) : void
    {
        $composer_file = sprintf('%s/composer.json', $this->dir);
        $composer_data = json_decode(file_get_contents($composer_file));
        foreach ($values as $key => $value) {
            if ($value === null) {
                unset($composer_data->extra->violinist->{$key});
                continue;
            }
            $composer_data->extra->violinist->{$key} = $value;
        }
        file_put_contents($composer_file, json_encode($composer_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function onlyPsrCacheIsOutdated() : void
    {
        $this->updateJson = '{"installed": [{"name": "psr/cache", "version": "1.0.0", "latest": "1.0.1", "latest-status": "semver-safe-update"}]}';
    }

    /**
     * Checks each step of rebuilding the psr/cache update request.
     */
    private function assertPsrCacheWasRebuilt(bool $rebuilt) : void
    {
        self::assertSame($rebuilt, in_array($this->createExpectedCommandForPackage('psr/cache'), $this->commands, true), 'composer update');
        // The changelog, changed files and release links all come from a
        // clone of the package's repository.
        $dependency_repo = '/tmp/' . md5('psr/cache');
        $uses_dependency_repo = false;
        foreach ($this->commands as $cmd) {
            $uses_dependency_repo = $uses_dependency_repo || in_array($dependency_repo, $cmd, true);
        }
        self::assertSame($rebuilt, $uses_dependency_repo, 'changelog, changed files and release links');
        self::assertSame($rebuilt, in_array(['git', 'push', 'origin', 'psrcache100101', '--force'], $this->commands, true), 'git push');
        self::assertSame($rebuilt, (bool) $this->findMessage('Creating pull request from psrcache100101', $this->cosy), 'creating or updating the update request');
    }

    /**
     * psr/log waits in the queue behind psr/cache.
     */
    private function assertPsrLogWasUpdated(bool $updated) : void
    {
        self::assertSame($updated, (bool) $this->findMessage('Running composer update for package psr/log', $this->cosy), 'psr/log updated');
        self::assertSame(!$updated, (bool) $this->findMessage(self::THROTTLED_MESSAGE, $this->cosy), 'psr/log waits in the queue');
    }

    private function markPackageAsSecurityUpdate(string $package_name) : void
    {
        $checker = $this->createMock(SecurityChecker::class);
        $checker->method('checkDirectory')->willReturn([
            $package_name => true,
        ]);
        $this->cosy->getCheckerFactory()->setChecker($checker);
    }

    /**
     * @return array<string, mixed>
     */
    private function getCommitMetadataForPackage(string $package) : array
    {
        $found = null;
        foreach ($this->commitMetadata as $metadata) {
            $data = Yaml::parse(substr($metadata, strlen(Helpers::getCommitMessageSeparator())));
            if (($data['update_data']['package'] ?? null) === $package) {
                $found = $data;
                break;
            }
        }
        self::assertIsArray($found, "No commit was made for $package");
        return $found;
    }

    private function weeksAgo(int $weeks) : string
    {
        return (new \DateTimeImmutable("-$weeks weeks"))->format(\DateTimeInterface::ATOM);
    }
}
