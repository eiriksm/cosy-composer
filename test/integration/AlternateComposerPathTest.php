<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\CosyComposer;

/**
 * Test that ALTERNATE_COMPOSER_PATH replaces the composer executable for a run.
 *
 * The test uses a temporary directory instead of /usr/local/bin, so it never
 * touches the real composer executable.
 */
class AlternateComposerPathTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.0.2';
    protected ?string $composerAssetFiles = 'composer-psr-log';

    private string $binDir = '';

    /**
     * The composer executable, when the run asked for its version.
     */
    private ?string $composerDuringRun = null;

    /**
     * The permissions of the composer executable at the same time.
     */
    private ?int $composerModeDuringRun = null;

    /**
     * The backup of the original composer executable at the same time.
     */
    private ?string $backupDuringRun = null;

    public function setUp() : void
    {
        parent::setUp();
        $this->binDir = sprintf('%s/%s', sys_get_temp_dir(), uniqid('violinist-bin-', true));
        mkdir($this->binDir);
        file_put_contents($this->binDir . '/composer', 'the latest composer');
        file_put_contents($this->binDir . '/composer22', 'composer 2.2');
        $property = new \ReflectionProperty(CosyComposer::class, 'composerBinDir');
        $property->setAccessible(true);
        $property->setValue($this->cosy, $this->binDir);
        $_ENV['ALTERNATE_COMPOSER_PATH'] = $this->binDir . '/composer22';
    }

    public function tearDown() : void
    {
        parent::tearDown();
        unset($_ENV['ALTERNATE_COMPOSER_PATH']);
        foreach (['composer', 'composer.bak', 'composer22'] as $file) {
            if (file_exists($this->binDir . '/' . $file)) {
                unlink($this->binDir . '/' . $file);
            }
        }
        rmdir($this->binDir);
    }

    public function testComposerIsReplacedDuringTheRunAndPutBackAfterwards() : void
    {
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Trying to use composer from ' . $this->binDir . '/composer22', $this->cosy);
        // While the run asked for the composer version, the alternate composer
        // was in place, and the original was kept as a backup.
        self::assertEquals('composer 2.2', $this->composerDuringRun);
        self::assertEquals(0755, $this->composerModeDuringRun);
        self::assertEquals('the latest composer', $this->backupDuringRun);
        // The clean up after the run put the original back.
        self::assertEquals('the latest composer', file_get_contents($this->binDir . '/composer'));
        self::assertFalse(file_exists($this->binDir . '/composer.bak'));
    }

    /**
     * @param string[] $cmd
     * @param mixed $return
     */
    protected function handleExecutorReturnCallback(array $cmd, &$return) : void
    {
        if ($cmd !== ['composer', '--version']) {
            return;
        }
        $composer = $this->binDir . '/composer';
        clearstatcache();
        $this->composerDuringRun = (string) file_get_contents($composer);
        $this->composerModeDuringRun = fileperms($composer) & 0777;
        if (file_exists($composer . '.bak')) {
            $this->backupDuringRun = (string) file_get_contents($composer . '.bak');
        }
    }
}
