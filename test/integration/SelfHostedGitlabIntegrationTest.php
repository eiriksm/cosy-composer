<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\Bitbucket;

class SelfHostedGitlabIntegrationTest extends ComposerUpdateIntegrationBase
{

    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.close.outdated';

    private bool $foundMessage = false;

    public function setUp(): void
    {
        parent::setUp();
        $this->foundMessage = false;
    }

    protected function getMockProvider()
    {
        if (!$this->mockProvider) {
            $this->mockProvider = $this->createMock(Bitbucket::class);
        }
        return $this->mockProvider;
    }

    public function testUpdateToken() : void
    {
        $token = 'verysecret';
        $this->cosy->setAuthentication($token);
        $this->cosy->setUrl('https://acme.gitlab.com/user/repo');
        $this->runtestExpectedOutput();
        self::assertEquals(true, $this->foundMessage);
    }

    protected function handleExecutorReturnCallback($cmd, &$return) : void
    {
        $command_string = implode(' ', $cmd);
        if (strpos($command_string, 'https://oauth2:verysecret@acme.gitlab.com/user/repo') !== false) {
            $this->foundMessage = true;
        }
    }
}
