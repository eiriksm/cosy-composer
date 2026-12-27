<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\NativeComposerChecker;
use Symfony\Component\Process\Process;
use Violinist\ProcessFactory\ProcessFactoryInterface;

class NativeCheckerTest extends ComposerUpdateIntegrationBase
{
    protected ?string $composerAssetFiles = 'composer.drupal1021';
    protected ?string $packageForUpdateOutput = 'drupal/core-recommended';
    protected ?string $packageVersionForFromUpdateOutput = '10.2.1';
    protected ?string $packageVersionForToUpdateOutput = '10.2.2';

    public function testNativeChecker() : void
    {
        $native_checker = new NativeComposerChecker();
        $mock_process_factory = $this->createMock(ProcessFactoryInterface::class);
        $mock_process = $this->createMock(Process::class);
        $mock_process_factory->method('getProcess')
            ->willReturn($mock_process);
        $mock_process->method('getOutput')
            ->willReturnCallback(function () {
                return '{
    "abandoned": {},
    "advisories": {
        "vendor/super-secure": {},
        "drupal/core": {
            "60": {
                "advisoryId": "SA-CORE-2024-001",
                "packageName": "drupal/core",
                "affectedVersions": ">=8.0 <10.1.8 || >=10.2 <10.2.2",
                "title": "Drupal core - Moderately critical - Denial of Service - SA-CORE-2024-001",
                "cve": null,
                "link": "https://www.drupal.org/sa-core-2024-001",
                "reportedAt": "2024-01-17T17:04:39+00:00",
                "sources": [
                    {
                        "name": "Drupal core - Moderately critical - Denial of Service - SA-CORE-2024-001",
                        "remoteId": "SA-CORE-2024-001"
                    }
                ]
            }
        }
    }
}';
            });
        $native_checker->setProcessFactory($mock_process_factory);
        $this->cosy->getCheckerFactory()->setChecker($native_checker);
        $this->runtestExpectedOutput();
        self::assertEquals('[SECURITY] Update drupal/core-recommended from 10.2.1 to 10.2.2', $this->prParams["title"]);
    }

    public function testNativeCheckerEmptyOutput() : void
    {
        $native_checker = new NativeComposerChecker();
        $mock_process_factory = $this->createMock(ProcessFactoryInterface::class);
        $mock_process = $this->createMock(Process::class);
        $mock_process_factory->method('getProcess')
            ->willReturn($mock_process);
        $mock_process->method('getOutput')
            ->willReturnCallback(function () {
                return '';
            });
        $native_checker->setProcessFactory($mock_process_factory);
        $this->cosy->getCheckerFactory()->setChecker($native_checker);
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('No output from the composer audit command', $this->cosy);
    }

    public function testNativeCheckerBadJson() : void
    {
        $native_checker = new NativeComposerChecker();
        $mock_process_factory = $this->createMock(ProcessFactoryInterface::class);
        $mock_process = $this->createMock(Process::class);
        $mock_process_factory->method('getProcess')
            ->willReturn($mock_process);
        $mock_process->method('getOutput')
            ->willReturnCallback(function () {
                return '{ba"d: json]';
            });
        $native_checker->setProcessFactory($mock_process_factory);
        $this->cosy->getCheckerFactory()->setChecker($native_checker);
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Invalid JSON found from parsing the security check data', $this->cosy);
    }

    public function testNativeCheckerAbandonedMessage() : void
    {
        $native_checker = new NativeComposerChecker();
        $mock_process_factory = $this->createMock(ProcessFactoryInterface::class);
        $mock_process = $this->createMock(Process::class);
        $mock_process_factory->method('getProcess')
            ->willReturn($mock_process);
        $mock_process->method('getOutput')
            ->willReturnCallback(function () {
                return '{
    "abandoned": {
        "drupal/core": "drupal/new-core"
    }
}';
            });
        $native_checker->setProcessFactory($mock_process_factory);
        $this->cosy->getCheckerFactory()->setChecker($native_checker);
        $this->runtestExpectedOutput();
        self::assertNotEquals('[SECURITY] Update drupal/core-recommended from 10.2.1 to 10.2.2', $this->prParams["title"]);
        self::assertEquals('Update drupal/core-recommended from 10.2.1 to 10.2.2', $this->prParams["title"]);
    }

    /**
     * Composer before 2.4 has no audit command, for example Composer 2.2 LTS.
     *
     * Then the checker falls back to the symfony security checker.
     */
    public function testNativeCheckerFallsBackWhenAuditIsNotAvailable() : void
    {
        $native_checker = new NativeComposerChecker();
        $commands = [];
        $mock_process_factory = $this->createMock(ProcessFactoryInterface::class);
        $mock_process_factory->method('getProcess')
            ->willReturnCallback(function (array $command) use (&$commands) {
                $commands[] = $command[0] . ' ' . ($command[1] ?? '');
                $mock_process = $this->createMock(Process::class);
                if (in_array('audit', $command, true)) {
                    $mock_process->method('getErrorOutput')
                        ->willReturn('Command "audit" is not defined.');
                }
                if (in_array('security:check', $command, true)) {
                    $mock_process->method('getOutput')
                        ->willReturn(json_encode([
                            'drupal/core' => [
                                'version' => '10.2.1',
                                'advisories' => [
                                    [
                                        'title' => 'Drupal core - Moderately critical - Denial of Service - SA-CORE-2024-001',
                                        'link' => 'https://www.drupal.org/sa-core-2024-001',
                                        'cve' => null,
                                    ],
                                ],
                            ],
                        ]));
                }
                return $mock_process;
            });
        $native_checker->setProcessFactory($mock_process_factory);
        $this->cosy->getCheckerFactory()->setChecker($native_checker);
        $this->runtestExpectedOutput();
        self::assertContains('symfony security:check', $commands);
        // The title has a non-breaking space after [SECURITY].
        self::assertEquals("[SECURITY]\u{00a0}Update drupal/core-recommended from 10.2.1 to 10.2.2", $this->prParams["title"]);
    }
}
