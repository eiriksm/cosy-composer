<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\Github;

/**
 * Errors from a provider that can not retry with a personal access token.
 */
class ProviderLookupErrorsGithubTest extends ProviderLookupErrorsBase
{
    /**
     * @return class-string<Github>
     */
    protected function getProviderClass() : string
    {
        return Github::class;
    }

    public function testDefaultBranchErrorIsThrown() : void
    {
        $this->defaultBranchFailures = 1;
        self::expectException(\RuntimeException::class);
        self::expectExceptionMessage('Could not get the default branch, attempt 1');
        $this->cosy->run();
    }

    public function testPrivateStatusErrorMeansPrivate() : void
    {
        putenv('USE_GITHUB_PUBLIC_WRAPPER=true');
        $this->privateStatusFailures = 1;
        $this->runtestExpectedOutput();
        self::assertEquals(1, $this->privateStatusAttempts);
        $this->assertTreatedAsPrivate();
    }
}
