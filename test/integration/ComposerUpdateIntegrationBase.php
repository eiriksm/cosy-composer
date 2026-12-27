<?php

namespace eiriksm\CosyComposerTest\integration;

use Violinist\Slug\Slug;

abstract class ComposerUpdateIntegrationBase extends Base
{

    protected ?string $packageForUpdateOutput = null;

    protected ?string $packageVersionForFromUpdateOutput = null;

    protected ?string $packageVersionForToUpdateOutput = null;

    protected ?string $composerAssetFiles = null;

    /**
     * @var string
     */
    protected $fakePrUrl = 'http://example.com/pr';

    /**
     * @var bool
     */
    protected $checkPrUrl = false;

    /**
     * @var array<string, mixed>
     */
    protected $prParams = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    protected $prParamsArray = [];

    /**
     * @var bool
     */
    protected $hasAutoMerge = false;

    /**
     * @var ?\PHPUnit\Framework\MockObject\MockObject
     */
    protected $mockProvider = null;

    public function setUp() : void
    {
        parent::setUp();
        if ($this->packageForUpdateOutput) {
            $this->getMockOutputWithUpdate($this->packageForUpdateOutput, $this->packageVersionForFromUpdateOutput, $this->packageVersionForToUpdateOutput);
        }
        if ($this->composerAssetFiles) {
            $this->createComposerFileFromFixtures($this->dir, sprintf('%s.json', $this->composerAssetFiles));
        }
        // Then we are going to mock the provider factory.
        $mock_provider = $this->getMockProvider();
        $mock_executer = $this->getMockExecuterWithReturnCallback(
            function ($cmd) {
                $return = 0;
                if ($this->packageForUpdateOutput) {
                    $expected_command = $this->createExpectedCommandForPackage($this->packageForUpdateOutput);
                    if ($cmd == $expected_command) {
                        $this->placeUpdatedComposerLock();
                    }
                }
                $this->handleExecutorReturnCallback($cmd, $return);
                $this->lastCommand = $cmd;
                return $return;
            }
        );
        $this->ensureMockExecuterProvidesLastOutput($mock_executer);
        $this->cosy->setExecuter($mock_executer);
        $this->setDummyGithubProvider();
        $this->placeInitialComposerLock();
        $this->mockProvider = $mock_provider;
        if (method_exists($this->mockProvider, 'method')) {
            $this->mockProvider->method('createPullRequest')
                ->willReturnCallback(function (Slug $slug, array $params) {
                    return $this->createPullRequest($slug, $params);
                });
        }
    }

    public function tearDown(): void
    {
        parent::tearDown();
        putenv('USE_GITHUB_PUBLIC_WRAPPER');
    }

    /**
     * @param array<string, mixed> $params
     */
    protected function createPullRequest(Slug $slug, array $params)
    {
        $this->prParams = $params;
        $this->prParamsArray[] = $params;
        return [
            'number' => 456,
            'html_url' => $this->fakePrUrl,
        ];
    }

    protected function placeInitialComposerLock() : void
    {
        $this->placeComposerLockContentsFromFixture(sprintf('%s.lock', $this->composerAssetFiles), $this->dir);
    }

    protected function placeUpdatedComposerLock() : void
    {
        $this->placeComposerLockContentsFromFixture(sprintf('%s.lock.updated', $this->composerAssetFiles), $this->dir);
    }

    /**
     * @param string[] $cmd
     * @param mixed $return
     */
    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
    }

    public function runtestExpectedOutput() : void
    {
        $this->cosy->run();
        if ($this->checkPrUrl) {
            $this->assertOutputContainsMessage($this->fakePrUrl, $this->cosy);
        }
        self::assertEquals($this->automergeEnabled, $this->hasAutoMerge);
    }
}
