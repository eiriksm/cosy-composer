<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Message;

/**
 * Test that failures when updating all dependencies are logged.
 */
class UpdateAllErrorsTest extends UpdateAllBase
{
    private int $composerUpdateExitCode = 0;

    private bool $composerUpdateChangesLockFile = true;

    /**
     * @dataProvider notUpdatedProvider
     */
    public function testNotUpdated(int $exit_code, bool $changes_lock_file) : void
    {
        $this->composerUpdateExitCode = $exit_code;
        $this->composerUpdateChangesLockFile = $changes_lock_file;
        $this->cosy->run();
        self::assertTrue($this->foundCommand);
        self::assertFalse($this->foundCommit);
        $message = $this->findMessage('Could not update all dependencies with composer update', $this->cosy);
        self::assertInstanceOf(Message::class, $message);
        self::assertEquals(Message::NOT_UPDATED, $message->getType());
        self::assertEquals(['package' => 'all:123'], $message->getContext());
        // The output from composer update should be logged.
        $this->assertOutputContainsMessage('stdout from composer update', $this->cosy);
        $this->assertOutputContainsMessage('stderr from composer update', $this->cosy);
    }

    /**
     * @return array<string, array{int, bool}>
     */
    public static function notUpdatedProvider() : array
    {
        return [
            'composer update fails' => [1, true],
            'composer update changes nothing' => [0, false],
        ];
    }

    public function testOtherErrorsAreLogged() : void
    {
        $this->getMockProvider()
            ->method('createPullRequest')
            ->willThrowException(new \RuntimeException('Could not create the pull request'));
        $this->cosy->run();
        self::assertTrue($this->foundCommit);
        $this->assertOutputContainsMessage('Caught exception while running update all: Could not create the pull request', $this->cosy);
    }

    protected function setupMockExecuter() : void
    {
        $executor = $this->getMockExecuterWithReturnCallback(function ($command) {
            $this->lastCommand = $command;
            if ($command === ['composer', 'update']) {
                $this->foundCommand = true;
                if ($this->composerUpdateChangesLockFile) {
                    $this->placeComposerLockContentsFromFixture($this->composerLock . '.updated', $this->dir);
                }
                return $this->composerUpdateExitCode;
            }
            if (mb_strpos(implode(' ', $command), 'Update all dependencies') !== false) {
                $this->foundCommit = true;
            }
            return 0;
        });
        $this->ensureMockExecuterProvidesLastOutput($executor);
        $this->cosy->setExecuter($executor);
    }

    /**
     * @param array<string, string> $output
     */
    protected function processLastOutput(array &$output) : void
    {
        if ($this->lastCommand === ['composer', 'update']) {
            $output['stdout'] = 'stdout from composer update';
            $output['stderr'] = 'stderr from composer update';
        }
    }
}
