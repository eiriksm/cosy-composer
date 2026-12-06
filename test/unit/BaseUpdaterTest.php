<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\Updater\IndividualUpdater;
use PHPUnit\Framework\TestCase;
use Violinist\ChangelogFetcher\ChangelogRetriever;
use Wa72\SimpleLogger\ArrayLogger;

/**
 * Tests for BaseUpdater, through IndividualUpdater since BaseUpdater is abstract.
 */
class BaseUpdaterTest extends TestCase
{
    public function testDefaultLogger() : void
    {
        $updater = new IndividualUpdater();
        $logger = $updater->getLogger();
        self::assertInstanceOf(ArrayLogger::class, $logger);
        // The same logger should be used every time.
        self::assertSame($logger, $updater->getLogger());
    }

    public function testReleaseLinksWithoutSourceUrl() : void
    {
        $updater = $this->getUpdaterWithTags(['1.0.1']);
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('No source URL to attempt to parse in post update data source');
        $updater->getReleaseLinks([], 'vendor/package', $this->createPackageData(''), $this->createPackageData(''));
    }

    public function testReleaseLinksForOldDrupalGitHost() : void
    {
        $url = 'https://git.drupal.org/project/token.git';
        $updater = $this->getUpdaterWithTags(['8.x-1.1']);
        $links = $updater->getReleaseLinks([], 'drupal/token', $this->createPackageData($url), $this->createPackageData($url));
        self::assertEquals([
            '- [Release notes for tag 8.x-1.1](https://www.drupal.org/project/token/releases/8.x-1.1)',
        ], $links);
    }

    /**
     * @dataProvider unsupportedUrlProvider
     */
    public function testReleaseLinksForUnsupportedUrl(string $url, string $expected_message) : void
    {
        $updater = $this->getUpdaterWithTags(['1.0.1']);
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage($expected_message);
        $updater->getReleaseLinks([], 'vendor/package', $this->createPackageData($url), $this->createPackageData($url));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unsupportedUrlProvider() : array
    {
        return [
            'drupal host without a path' => ['https://git.drupalcode.org', 'No path to parse in post update data source'],
            'host that is not supported' => ['https://gitlab.com/vendor/package.git', 'Git URL host not supported.'],
        ];
    }

    /**
     * An updater where the tags between the two versions are the given tags.
     *
     * @param string[] $tags
     */
    private function getUpdaterWithTags(array $tags) : IndividualUpdater
    {
        $fetcher = $this->createMock(ChangelogRetriever::class);
        $fetcher->method('retrieveTagsBetweenShas')
            ->willReturn($tags);
        $updater = $this->getMockBuilder(IndividualUpdater::class)
            ->onlyMethods(['getFetcherForUrl'])
            ->getMock();
        $updater->method('getFetcherForUrl')
            ->willReturn($fetcher);
        return $updater;
    }

    /**
     * The lock data for a package, as it is before or after the update.
     */
    private function createPackageData(string $url) : \stdClass
    {
        return (object) [
            'source' => (object) [
                'reference' => 'abc123',
                'url' => $url,
            ],
        ];
    }
}
