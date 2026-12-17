<?php

namespace eiriksm\CosyComposerTest\integration;

use PHPUnit\Framework\MockObject\MockObject;

/**
 * Base for testing errors when asking the provider about the repo.
 *
 * The provider can be made to fail a number of times when we ask for the
 * default branch, or whether the repo is private, before it answers.
 */
abstract class ProviderLookupErrorsBase extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-psr-log';
    /**
     * @var bool
     */
    protected $checkPrUrl = true;

    /**
     * How many times getDefaultBranch() should fail before it answers.
     */
    protected int $defaultBranchFailures = 0;

    protected int $defaultBranchAttempts = 0;

    /**
     * How many times repoIsPrivate() should fail before it answers.
     */
    protected int $privateStatusFailures = 0;

    protected int $privateStatusAttempts = 0;

    /**
     * The provider class to mock.
     *
     * @return class-string<\eiriksm\CosyComposer\ProviderInterface>
     */
    abstract protected function getProviderClass() : string;

    protected function getMockProvider() : MockObject
    {
        if ($this->mockProvider) {
            return $this->mockProvider;
        }
        $mock_provider = $this->createMock($this->getProviderClass());
        // These are configured before the defaults in
        // setDummyGithubProvider(), so their return values are the ones used.
        $mock_provider->method('getDefaultBranch')
            ->willReturnCallback(function () {
                $this->defaultBranchAttempts++;
                if ($this->defaultBranchAttempts <= $this->defaultBranchFailures) {
                    throw new \RuntimeException('Could not get the default branch, attempt ' . $this->defaultBranchAttempts);
                }
                return 'master';
            });
        $mock_provider->method('repoIsPrivate')
            ->willReturnCallback(function () {
                $this->privateStatusAttempts++;
                if ($this->privateStatusAttempts <= $this->privateStatusFailures) {
                    throw new \RuntimeException('Could not check if the repo is private, attempt ' . $this->privateStatusAttempts);
                }
                return true;
            });
        $this->mockProvider = $mock_provider;
        return $this->mockProvider;
    }

    /**
     * Assert that the run treated the repo as private.
     *
     * A repo that is not private gets a fork to push to.
     */
    protected function assertTreatedAsPrivate() : void
    {
        self::assertFalse($this->findMessage('Creating fork to', $this->cosy));
    }
}
