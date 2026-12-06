<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\CommandExecuter;
use eiriksm\CosyComposer\Message;
use eiriksm\CosyComposer\ProcessFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class CommandExecuterTest extends TestCase
{
    public function testExecuteCommand(): void
    {
        $process_mock = $this->createMock(ProcessFactory::class);
        $logger_mock = $this->createMock(LoggerInterface::class);
        $command = ['echo', 'eirik'];
        $called_correctly = false;
        $logger_mock->expects($this->once())
            ->method('log')
            ->willReturnCallback(function ($level, $message) use (&$called_correctly) {
                if ($message->getMessage() == 'Creating command echo eirik'
                    && $message->getType() == Message::COMMAND) {
                    $called_correctly = true;
                }
                return true;
            });
        $ce = new CommandExecuter($logger_mock, $process_mock);
        $process = $this->createMock(Process::class);
        $process->expects($this->once())
            ->method('setTimeout')
            ->with(120);
        $process->expects($this->once())
            ->method('run');
        $process_mock->expects($this->once())
            ->method('getProcess')
            ->willReturn($process);
        $process->expects($this->once())
            ->method('getOutput')
            ->willReturn('STDOUT');
        $process->expects($this->once())
            ->method('getErrorOutput')
            ->willReturn('STDERR');
        $ce->setCwd('eirik');
        $this->assertEquals($ce->getCwd(), 'eirik');
        $ce->executeCommand($command, true);
        $output = $ce->getLastOutput();
        $this->assertEquals('STDOUT', $output['stdout']);
        $this->assertEquals('STDERR', $output['stderr']);
        $this->assertEquals(true, $called_correctly);
    }

    /**
     * A process that times out is stopped, and the output so far is kept.
     */
    public function testExecuteCommandTimesOut(): void
    {
        $process_mock = $this->createMock(ProcessFactory::class);
        $ce = new CommandExecuter($this->createMock(LoggerInterface::class), $process_mock);
        $timed_out_process = new Process(['composer', 'update']);
        $timed_out_process->setTimeout(240);
        $timeout = new ProcessTimedOutException($timed_out_process, ProcessTimedOutException::TYPE_GENERAL);
        $process = $this->createMock(Process::class);
        $process->expects($this->once())
            ->method('setTimeout')
            ->with(240);
        $process->method('run')
            ->willThrowException($timeout);
        $process->expects($this->once())
            ->method('stop');
        $process->method('getOutput')
            ->willReturn('stdout until the timeout');
        $process->method('getErrorOutput')
            ->willReturn('stderr until the timeout');
        $process_mock->method('getProcess')
            ->willReturn($process);
        try {
            $ce->executeCommand(['composer', 'update'], false, 240);
            $this->fail('Expected the command to time out');
        } catch (ProcessTimedOutException $e) {
            $this->assertSame($timeout, $e);
        }
        $this->assertEquals([
            'stdout' => 'stdout until the timeout',
            'stderr' => 'stderr until the timeout',
        ], $ce->getLastOutput());
    }

    public function testSetIgnorePlatformRequirementsTrue(): void
    {
        $process_mock = $this->createMock(ProcessFactory::class);
        $logger_mock = $this->createMock(LoggerInterface::class);
        $ce = new CommandExecuter($logger_mock, $process_mock);

        $captured_env = null;
        $process = $this->createMock(Process::class);
        $process->method('setTimeout');
        $process->method('run');
        $process->method('getOutput')->willReturn('');
        $process->method('getErrorOutput')->willReturn('');
        $process->method('getExitCode')->willReturn(0);

        $process_mock->expects($this->once())
            ->method('getProcess')
            ->willReturnCallback(function ($command, $cwd, $env) use (&$captured_env, $process) {
                $captured_env = $env;
                return $process;
            });

        $ce->setIgnorePlatformRequirements(true);
        $ce->executeCommand(['composer', 'update'], false);

        $this->assertArrayHasKey('COMPOSER_IGNORE_PLATFORM_REQS', $captured_env);
        $this->assertEquals('1', $captured_env['COMPOSER_IGNORE_PLATFORM_REQS']);
    }

    public function testSetIgnorePlatformRequirementsFalse(): void
    {
        $process_mock = $this->createMock(ProcessFactory::class);
        $logger_mock = $this->createMock(LoggerInterface::class);
        $ce = new CommandExecuter($logger_mock, $process_mock);

        $captured_env = null;
        $process = $this->createMock(Process::class);
        $process->method('setTimeout');
        $process->method('run');
        $process->method('getOutput')->willReturn('');
        $process->method('getErrorOutput')->willReturn('');
        $process->method('getExitCode')->willReturn(0);

        $process_mock->expects($this->once())
            ->method('getProcess')
            ->willReturnCallback(function ($command, $cwd, $env) use (&$captured_env, $process) {
                $captured_env = $env;
                return $process;
            });

        // First enable, then disable
        $ce->setIgnorePlatformRequirements(true);
        $ce->setIgnorePlatformRequirements(false);
        $ce->executeCommand(['composer', 'update'], false);

        $this->assertArrayNotHasKey('COMPOSER_IGNORE_PLATFORM_REQS', $captured_env);
    }
}
