<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test what happens at the start of a run, before the repo is cloned.
 *
 * These tests use a temporary HOME directory, so we never write to the real
 * ~/.ssh directory.
 */
class RunStartupTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-psr-log';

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
    }

    public function tearDown() : void
    {
        parent::tearDown();
        putenv('HOME=' . $this->originalHome);
        unset($_SERVER['violinist_revision'], $_SERVER['queue_runner_revision'], $_SERVER['private_key']);
        unset($_ENV['ALTERNATE_COMPOSER_PATH']);
        $this->removeDirectory($this->home);
    }

    public function testSshDirectoryCanNotBeCreated() : void
    {
        // Use a file as the home directory, so the .ssh directory can not be
        // created inside it.
        $not_a_directory = $this->home . '/not-a-directory';
        touch($not_a_directory);
        putenv('HOME=' . $not_a_directory);
        self::expectException(\RuntimeException::class);
        self::expectExceptionMessage(sprintf('Directory "%s/.ssh" was not created', $not_a_directory));
        $this->cosy->run();
    }

    public function testRevisionsAreLogged() : void
    {
        $_SERVER['violinist_revision'] = 'starter-revision';
        $_SERVER['queue_runner_revision'] = 'runner-revision';
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Queue starter revision starter-revision', $this->cosy);
        $this->assertOutputContainsMessage('Queue runner revision runner-revision', $this->cosy);
    }

    public function testAlternateComposerPathNotAllowed() : void
    {
        $_ENV['ALTERNATE_COMPOSER_PATH'] = '/tmp/some-other-composer';
        self::expectException(\InvalidArgumentException::class);
        self::expectExceptionMessage('The alternate composer path is not allowed');
        $this->cosy->run();
    }

    public function testKnownHostsAreAdded() : void
    {
        $this->runtestExpectedOutput();
        self::assertEquals('github.com ssh-rsa AAAAB3NzaC1yc2E', file_get_contents($this->home . '/.ssh/known_hosts'));
    }

    public function testPrivateKeyIsInstalled() : void
    {
        $_SERVER['private_key'] = 'my private key';
        $this->runtestExpectedOutput();
        $key_file = $this->home . '/.ssh/id_rsa';
        self::assertEquals('my private key', file_get_contents($key_file));
        self::assertContains(['chmod', '600', $key_file], $this->commands);
        $this->assertOutputContainsMessage('Installing private key', $this->cosy);
    }

    public function testExistingPrivateKeyIsKept() : void
    {
        $_SERVER['private_key'] = 'my private key';
        $key_file = $this->home . '/.ssh/id_rsa';
        mkdir($this->home . '/.ssh');
        file_put_contents($key_file, 'existing private key');
        $this->runtestExpectedOutput();
        self::assertEquals('existing private key', file_get_contents($key_file));
        $this->assertOutputContainsMessage('Checking for existing private key', $this->cosy);
        self::assertFalse($this->findMessage('Installing private key', $this->cosy));
    }

    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
        $this->commands[] = $cmd;
    }

    /**
     * @param array<string, string> $output
     */
    protected function processLastOutput(array &$output) : void
    {
        if (!empty($this->lastCommand) && $this->lastCommand[0] === 'ssh-keyscan') {
            $output['stdout'] = 'github.com ssh-rsa AAAAB3NzaC1yc2E';
        }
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
