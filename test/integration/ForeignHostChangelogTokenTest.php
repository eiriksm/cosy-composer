<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * The project token must never be sent to the host of a dependency.
 *
 * When building a changelog we clone the git URL from the lock file of the
 * updated package. If the anonymous clone fails, we retry with a token. That
 * token must only be used when the URL points to the project's own host (or a
 * host a token was configured for), never to whatever host the lock file
 * names.
 */
class ForeignHostChangelogTokenTest extends ComposerUpdateIntegrationBase
{
    const FOREIGN_URL = 'https://git.evil.example/eiriksm/private-pack.git';

    protected ?string $packageForUpdateOutput = 'eirik/private-pack';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-json-private';

    protected bool $triedAnonymousClone = false;

    /**
     * @var string[]
     */
    protected array $foreignCommandsWithToken = [];

    public function testTokenNotSentToForeignHost() : void
    {
        $this->placeLockWithForeignUrl('composer-lock-private.lock');
        $this->runtestExpectedOutput();
        self::assertTrue($this->triedAnonymousClone);
        self::assertEquals([], $this->foreignCommandsWithToken);
    }

    protected function handleExecutorReturnCallback($cmd, &$return) : void
    {
        if ($cmd == $this->createExpectedCommandForPackage('eirik/private-pack')) {
            $this->placeLockWithForeignUrl('composer-lock-private.updated');
        }
        $string = implode(' ', $cmd);
        if (strpos($string, 'git.evil.example') === false) {
            return;
        }
        if (strpos($string, 'user-token') !== false) {
            $this->foreignCommandsWithToken[] = $string;
        }
        if (strpos($string, 'git clone ' . self::FOREIGN_URL) === 0) {
            $this->triedAnonymousClone = true;
            // Pretend the server wants credentials.
            $return = 1;
        }
    }

    protected function placeLockWithForeignUrl(string $fixture) : void
    {
        $contents = file_get_contents(__DIR__ . '/../fixtures/' . $fixture);
        $contents = str_replace('git@github.com:eiriksm/private-pack.git', self::FOREIGN_URL, $contents);
        file_put_contents($this->dir . '/composer.lock', $contents);
    }
}
