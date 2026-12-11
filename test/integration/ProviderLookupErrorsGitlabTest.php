<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\Gitlab;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * Errors from a provider that can retry with a personal access token.
 */
class ProviderLookupErrorsGitlabTest extends ProviderLookupErrorsBase
{
    private int $personalAccessTokenAuthentications = 0;

    /**
     * @return class-string<Gitlab>
     */
    protected function getProviderClass() : string
    {
        return Gitlab::class;
    }

    protected function getMockProvider() : MockObject
    {
        if ($this->mockProvider) {
            return $this->mockProvider;
        }
        $mock_provider = parent::getMockProvider();
        $mock_provider->method('authenticatePersonalAccessToken')
            ->willReturnCallback(function () {
                $this->personalAccessTokenAuthentications++;
            });
        return $mock_provider;
    }

    public function testDefaultBranchRetriedWithPersonalAccessToken() : void
    {
        $this->defaultBranchFailures = 1;
        $this->runtestExpectedOutput();
        self::assertEquals(1, $this->personalAccessTokenAuthentications);
        self::assertEquals('master', $this->prParams['base']);
    }

    public function testDefaultBranchErrorIsThrownWhenRetryFails() : void
    {
        $this->defaultBranchFailures = 2;
        // We expect the error from the first attempt, not from the retry.
        self::expectException(\RuntimeException::class);
        self::expectExceptionMessage('Could not get the default branch, attempt 1');
        try {
            $this->cosy->run();
        } finally {
            self::assertEquals(1, $this->personalAccessTokenAuthentications);
        }
    }

    public function testPrivateStatusRetriedWithPersonalAccessToken() : void
    {
        putenv('USE_GITHUB_PUBLIC_WRAPPER=true');
        $this->privateStatusFailures = 1;
        $this->runtestExpectedOutput();
        self::assertEquals(1, $this->personalAccessTokenAuthentications);
        self::assertEquals(2, $this->privateStatusAttempts);
        $this->assertTreatedAsPrivate();
    }

    public function testPrivateStatusErrorIsThrownWhenRetryFails() : void
    {
        putenv('USE_GITHUB_PUBLIC_WRAPPER=true');
        $this->privateStatusFailures = 2;
        // We expect the error from the first attempt, not from the retry.
        self::expectException(\RuntimeException::class);
        self::expectExceptionMessage('Could not check if the repo is private, attempt 1');
        try {
            $this->cosy->run();
        } finally {
            self::assertEquals(1, $this->personalAccessTokenAuthentications);
        }
    }
}
