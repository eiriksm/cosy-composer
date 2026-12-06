<?php

namespace eiriksm\CosyComposerTest\integration;

use Violinist\SymfonyCloudSecurityChecker\SecurityChecker;

/**
 * Test security updates only, for a package that is not in composer.json.
 *
 * This happens for indirect dependencies, when we are not only checking the
 * direct ones. We then have to look for the security advisory by the name of
 * the package from composer outdated.
 */
class SecurityOnlyIndirectDependencyTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-security-only-indirect';

    private string $skipMessage = 'Skipping update of psr/log because it is not indicated as a security update';

    public function testIndirectDependencyWithSecurityAdvisoryIsKept() : void
    {
        $checker = $this->createMock(SecurityChecker::class);
        $checker->method('checkDirectory')
            ->willReturn([
                'psr/log' => true,
            ]);
        $this->cosy->getCheckerFactory()->setChecker($checker);
        $this->checkPrUrl = true;
        $this->runtestExpectedOutput();
        self::assertFalse($this->findMessage($this->skipMessage, $this->cosy));
    }

    public function testIndirectDependencyWithoutSecurityAdvisoryIsSkipped() : void
    {
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage($this->skipMessage, $this->cosy);
        $this->assertOutputContainsMessage('No updates found', $this->cosy);
    }

    protected function placeInitialComposerLock() : void
    {
        $this->placeComposerLockContentsFromFixture('composer-psr-log.lock', $this->dir);
    }

    protected function placeUpdatedComposerLock() : void
    {
        $this->placeComposerLockContentsFromFixture('composer-psr-log.lock.updated', $this->dir);
    }
}
