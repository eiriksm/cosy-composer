<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Message;
use eiriksm\CosyComposer\Providers\NamedPrs;

/**
 * Test a PR that already exists for the update, and is up to date.
 */
class ExistingUpToDatePrTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.close.outdated';

    private string $existingPrUrl = 'https://github.com/a/b/pull/456';

    public function testSkipMessageHasPrUrl() : void
    {
        $this->runtestExpectedOutput();
        $message = $this->findMessage('Skipping psr/log because a pull request already exists', $this->cosy);
        self::assertInstanceOf(Message::class, $message);
        self::assertEquals(Message::PR_EXISTS, $message->getType());
        self::assertEquals([
            'package' => 'psr/log',
            'url' => $this->existingPrUrl,
        ], $message->getContext());
    }

    public function testPackageNotInComposerJsonWhenCheckingDirectOnly() : void
    {
        // Composer outdated should only list direct dependencies when we
        // check direct only. If it still lists a package that is not in
        // composer.json, we can not know if it is a security update.
        file_put_contents($this->dir . '/composer.json', '{}');
        self::expectException(\Exception::class);
        self::expectExceptionMessage('Could not find psr/log in composer.json.');
        $this->cosy->run();
    }

    protected function getPrsNamed() : NamedPrs
    {
        return NamedPrs::createFromArray([
            [
                'number' => 456,
                'title' => 'Update psr/log from 1.0.0 to 1.1.4',
                'html_url' => $this->existingPrUrl,
                'base' => [
                    'ref' => 'master',
                    // The same as the default base, so the PR is up to date.
                    'sha' => '123',
                ],
                'head' => [
                    'ref' => 'psrlog100114',
                ],
            ],
        ]);
    }
}
