<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\CosyComposer;
use eiriksm\CosyComposerTest\GetCosyTrait;
use eiriksm\CosyComposerTest\GetExecuterTrait;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;

/**
 * Tests for the Drupal security advisories.
 *
 * Covers copying the Drupal contrib advisories into the cache of the security
 * checker, and finding Drupal core security updates from the drupal.org
 * update XML.
 */
class DrupalSecurityAdvisoriesTest extends TestCase
{
    use GetCosyTrait;
    use GetExecuterTrait;

    private string $originalHome = '';

    private string $home = '';

    /**
     * @var string[][]
     */
    private array $commands = [];

    public function setUp() : void
    {
        parent::setUp();
        $this->originalHome = (string) getenv('HOME');
        $this->home = sprintf('%s/%s', sys_get_temp_dir(), uniqid('violinist-home-', true));
        mkdir($this->home);
        putenv('HOME=' . $this->home);
        putenv('DRUPAL_CONTRIB_SA_PATH=' . $this->home . '/contrib-sa');
    }

    public function tearDown() : void
    {
        parent::tearDown();
        putenv('HOME=' . $this->originalHome);
        putenv('DRUPAL_CONTRIB_SA_PATH');
        $this->removeDirectory($this->home);
    }

    public function testContribSaStopsWhenCacheDirectoryCanNotBeCreated() : void
    {
        $cosy = $this->getCosyWithMkdirExitCode(1);
        $cosy->handleDrupalContribSa($this->createComposerData(['https://packages.drupal.org/8']));
        self::assertEquals([['mkdir', '-p', $this->getCacheDirectory()]], $this->commands);
        self::assertDirectoryDoesNotExist($this->getCacheDirectory());
    }

    public function testContribSaWithoutRepositories() : void
    {
        $cosy = $this->getCosyWithMkdirExitCode(0);
        $this->createAdvisory(8, 'drupal8-advisory.yaml');
        $cosy->handleDrupalContribSa((object) []);
        self::assertEquals([], $this->getCachedAdvisories());
    }

    public function testContribSaCopiesAdvisoriesForDrupalRepositories() : void
    {
        if (!$this->isRsyncAvailable()) {
            self::markTestSkipped('rsync is needed to copy the advisories');
        }
        $cosy = $this->getCosyWithMkdirExitCode(0);
        $this->createAdvisory(8, 'drupal8-advisory.yaml');
        $this->createAdvisory(7, 'drupal7-advisory.yaml');
        $cosy->handleDrupalContribSa($this->createComposerData([
            null,
            'https://packages.drupal.org/8',
            'https://packages.drupal.org/7',
        ]));
        self::assertEquals(['drupal7-advisory.yaml', 'drupal8-advisory.yaml'], $this->getCachedAdvisories());
    }

    public function testCoreTooOldIsNotChecked() : void
    {
        $client = $this->createMock(ClientInterface::class);
        $client->expects(self::never())
            ->method('sendRequest');
        $cosy = $this->getMockCosy();
        $cosy->setHttpClient($client);
        self::assertEquals([], $this->attachDrupalAdvisories($cosy, [], '6.38'));
    }

    public function testCoreInvalidUpdateXmlIsIgnored() : void
    {
        $cosy = $this->getCosyWithUpdateXml('This is not XML');
        self::assertEquals([], $this->attachDrupalAdvisories($cosy, [], '9.5.1'));
    }

    public function testCoreReleasesWithoutVersionAreSkipped() : void
    {
        $cosy = $this->getCosyWithUpdateXml($this->createUpdateXml([
            null,
            '9.5.2',
        ]));
        $alerts = $this->attachDrupalAdvisories($cosy, [], '9.5.1');
        self::assertEquals(['version' => '9.5.2'], $alerts['drupal/core']);
    }

    public function testCoreExistingAdvisoriesAreKept() : void
    {
        $cosy = $this->getCosyWithUpdateXml($this->createUpdateXml(['9.5.2']));
        $alerts = $this->attachDrupalAdvisories($cosy, [
            'drupal/core-recommended' => ['version' => '9.5.3'],
        ], '9.5.1');
        self::assertEquals(['version' => '9.5.3'], $alerts['drupal/core-recommended']);
        self::assertEquals(['version' => '9.5.2'], $alerts['drupal/core']);
    }

    private function getCosyWithMkdirExitCode(int $exit_code) : CosyComposer
    {
        $cosy = $this->getMockCosy();
        $executer = $this->getMockExecuterWithReturnCallback(function (array $command) use ($exit_code) {
            $this->commands[] = $command;
            if ($command[0] !== 'mkdir') {
                return 0;
            }
            if ($exit_code === 0) {
                mkdir($command[2], 0777, true);
            }
            return $exit_code;
        });
        $cosy->setExecuter($executer);
        return $cosy;
    }

    private function getCosyWithUpdateXml(string $xml) : CosyComposer
    {
        $client = $this->createMock(ClientInterface::class);
        $client->method('sendRequest')
            ->willReturn(new Response(200, [], $xml));
        $cosy = $this->getMockCosy();
        $cosy->setHttpClient($client);
        return $cosy;
    }

    /**
     * @param array<string, mixed> $alerts
     *
     * @return array<string, mixed>
     */
    private function attachDrupalAdvisories(CosyComposer $cosy, array $alerts, string $drupal_version) : array
    {
        $lock_file_contents = new \ReflectionProperty($cosy, 'lockFileContents');
        $lock_file_contents->setAccessible(true);
        $lock_file_contents->setValue($cosy, json_decode(json_encode([
            'packages' => [
                [
                    'name' => 'drupal/core',
                    'version' => $drupal_version,
                ],
            ],
        ])));
        $method = new \ReflectionMethod($cosy, 'attachDrupalAdvisories');
        $method->setAccessible(true);
        $method->invokeArgs($cosy, [&$alerts]);
        return $alerts;
    }

    /**
     * @param array<string|null> $security_releases
     *   The versions of the security releases. Use null for a release without
     *   a version.
     */
    private function createUpdateXml(array $security_releases) : string
    {
        $releases = '';
        foreach ($security_releases as $version) {
            $releases .= sprintf(
                '<release>%s<terms><term><name>Release type</name><value>Security update</value></term></terms></release>',
                $version ? sprintf('<version>%s</version>', $version) : ''
            );
        }
        return sprintf('<?xml version="1.0" encoding="utf-8"?>
<project><supported_branches>9.5.</supported_branches><releases>%s</releases></project>', $releases);
    }

    /**
     * @param array<string|null> $urls
     *   The repository URLs. Use null for a repository without a URL.
     */
    private function createComposerData(array $urls) : \stdClass
    {
        $repositories = [];
        foreach ($urls as $url) {
            $repositories[] = $url ? (object) ['type' => 'composer', 'url' => $url] : (object) ['type' => 'path'];
        }
        return (object) ['repositories' => $repositories];
    }

    private function createAdvisory(int $drupal_version, string $filename) : void
    {
        $directory = sprintf('%s/contrib-sa/sa_yaml/%d/drupal', $this->home, $drupal_version);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents(sprintf('%s/%s', $directory, $filename), 'title: Advisory');
    }

    private function getCacheDirectory() : string
    {
        return $this->home . '/.symfony/cache/security-advisories/drupal';
    }

    /**
     * @return string[]
     */
    private function getCachedAdvisories() : array
    {
        $files = glob($this->getCacheDirectory() . '/*') ?: [];
        $files = array_map('basename', $files);
        sort($files);
        return $files;
    }

    private function isRsyncAvailable() : bool
    {
        exec('command -v rsync', $output, $exit_code);
        return $exit_code === 0;
    }

    private function removeDirectory(string $directory) : void
    {
        if (!is_dir($directory)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($directory);
    }
}
