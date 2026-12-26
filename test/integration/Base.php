<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\CosyComposer;
use eiriksm\CosyComposer\ProviderFactory;
use eiriksm\CosyComposer\Providers\Github;
use eiriksm\CosyComposer\Providers\NamedPrs;
use eiriksm\CosyComposerTest\GetCosyTrait;
use eiriksm\CosyComposerTest\GetExecuterTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\InputDefinition;
use Violinist\Slug\Slug;

abstract class Base extends TestCase
{
    use GetCosyTrait;
    use GetExecuterTrait;

    protected $usesDirect = true;

    protected $defaultSha = '123';

    protected $updateJson;

    /**
     * @var CosyComposer
     */
    protected $cosy;

    /**
     * @var string
     */
    protected $dir;

    protected $mockProvider;

    protected $mockProviderFactory;

    protected $automergeEnabled = false;

    protected $autoMergeParams = [];

    protected $lastCommand = [];

    public function setUp() : void
    {
        $c = $this->getMockCosy();
        $dir = '/tmp/' . uniqid();
        $this->setupDirectory($c, $dir);
        $this->dir = $dir;
        $this->cosy = $c;
    }

    /**
     * @return array<int, string>
     */
    protected function createExpectedCommandForPackage(string $package) : array
    {
        return ["composer", 'update', '-n', '--no-ansi', $package, '--with-dependencies'];
    }

    protected function createUpdateJsonFromData($package, $version, $new_version) : string
    {
        return sprintf('{"installed": [{"name": "%s", "version": "%s", "latest": "%s", "latest-status": "semver-safe-update"}]}', $package, $version, $new_version);
    }

    protected function registerProviderFactory($c) : void
    {
        $mock_provider_factory = $this->createMock(ProviderFactory::class);
        $mock_provider = $this->createMock(Github::class);
        $mock_provider->method('repoIsPrivate')
            ->willReturn(true);
        $mock_provider->method('getDefaultBranch')
            ->willReturn('master');
        $mock_provider->method('getBranchesFlattened')
            ->willReturn([]);
        $mock_provider->method('getDefaultBase')
            ->willReturnCallback(function () {
                return $this->getDefaultSha();
            });
        $mock_provider->method('getPrsNamed')
            ->willReturn(NamedPrs::createFromArray([]));
        $mock_provider_factory->method('createFromHost')
            ->willReturn($mock_provider);
        /** @var CosyComposer $c */
        $c->setProviderFactory($mock_provider_factory);
    }

    protected function getDefaultSha() : ?string
    {
        return $this->defaultSha;
    }

    /**
     * Override this to have branches point at different commits.
     */
    protected function getDefaultShaForBranch(string $branch) : ?string
    {
        return $this->getDefaultSha();
    }

    protected function assertOutputContainsMessage($message, $c) : void
    {
        /** @var CosyComposer $cosy */
        $cosy = $c;
        if ($this->findMessage($message, $cosy)) {
            $this->assertTrue(true, "Message '$message' was found in the output");
            return;
        }
        $this->fail("Message '$message' was not found in output");
    }

    /**
     * @return \eiriksm\CosyComposer\Message|false
     */
    protected function findMessage($message, CosyComposer $c)
    {
        foreach ($c->getOutput() as $output_message) {
            try {
                $this->assertStringContainsString($message, $output_message->getMessage());
                return $output_message;
            } catch (\Exception $e) {
                continue;
            }
        }
        return false;
    }

    protected function placeComposerLockContentsFromFixture($filename, $dir) : void
    {
        $composer_lock_contents = @file_get_contents(__DIR__ . '/../fixtures/' . $filename);
        if (empty($composer_lock_contents)) {
            return;
        }
        file_put_contents("$dir/composer.lock", $composer_lock_contents);
    }

    protected function createComposerFileFromFixtures($dir, $filename) : void
    {
        $composer_contents = file_get_contents(__DIR__ . "/../fixtures/$filename");
        $composer_file = "$dir/composer.json";
        file_put_contents($composer_file, $composer_contents);
    }

    protected function setupDirectory(CosyComposer $c, $directory) : void
    {
        mkdir($directory);
        $c->setTmpDir($directory);
    }

    /**
     * @return InputDefinition&MockObject
     */
    protected function getMockDefinition() : MockObject
    {
        // Create a mock app, that can respond to things.
        $mock_definition = $this->createMock(InputDefinition::class);
        $mock_definition->method('getOptions')
            ->willReturn([]);
        return $mock_definition;
    }

    protected function getMockProvider()
    {
        if (!$this->mockProvider) {
            $this->mockProvider = $this->createMock(Github::class);
        }
        return $this->mockProvider;
    }

    /**
     * @return ProviderFactory&MockObject
     */
    protected function getMockProviderFactory() : MockObject
    {
        if (!$this->mockProviderFactory) {
            $this->mockProviderFactory = $this->createMock(ProviderFactory::class);
        }

        return $this->mockProviderFactory;
    }

    protected function setDummyGithubProvider() : void
    {
        $mock_provider = $this->getMockProvider();
        $mock_provider->method('repoIsPrivate')
            ->willReturn(true);
        $mock_provider->method('getDefaultBranch')
            ->willReturn('master');
        $mock_provider->method('getBranchesFlattened')
            ->willReturnCallback(function () {
                return $this->getBranchesFlattened();
            });
        $mock_provider->method('getDefaultBase')
            ->willReturnCallback(function (Slug $slug, $branch) {
                return $this->getDefaultShaForBranch((string) $branch);
            });
        $mock_provider->method('getPrsNamed')
            ->willReturnCallback(function () {
                return $this->getPrsNamed();
            });
        $mock_provider->method('enableAutomerge')
            ->willReturnCallback(function ($pr_data, $slug, $merge_method) {
                $this->automergeEnabled = true;
                $this->autoMergeParams = [
                    'pr_data' => $pr_data,
                    'slug' => $slug,
                    'merge_method' => $merge_method,
                ];
                return true;
            });
        $mock_provider_factory = $this->getMockProviderFactory();
        $mock_provider_factory->method('createFromHost')
            ->willReturn($mock_provider);

        $this->cosy->setProviderFactory($mock_provider_factory);
    }

    /**
     * @return string[]
     */
    protected function getBranchesFlattened() : array
    {
        return array_keys($this->getPrsNamed()->getAllPrsNamed());
    }

    protected function getPrsNamed() : NamedPrs
    {
        return NamedPrs::createFromArray([]);
    }

    protected function getMockOutputWithUpdate($package, $version_from, $version_to) : void
    {
        $this->updateJson = $this->createUpdateJsonFromData($package, $version_from, $version_to);
    }

    protected function ensureMockExecuterProvidesLastOutput($mock_executer) : void
    {
        $mock_executer->method('getLastOutput')
            ->willReturnCallback(function () {
                $last_command_string = implode(' ', $this->lastCommand);
                $output = [
                    'stdout' => '',
                    'stderr' => '',
                ];
                if (mb_strpos($last_command_string, 'composer outdated') === 0) {
                    $output = [
                        'stderr' => '',
                        'stdout' => $this->updateJson,
                    ];
                }
                $this->processLastOutput($output);
                return $output;
            });
    }

    /**
     * @param array<string, string> $output
     *   The output of the last command, with "stdout" and "stderr".
     */
    protected function processLastOutput(array &$output) : void
    {
    }
}
