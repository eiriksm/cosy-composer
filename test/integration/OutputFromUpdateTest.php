<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\CommandExecuter;
use eiriksm\CosyComposer\CosyComposer;
use eiriksm\CosyComposer\Message;

class OutputFromUpdateTest extends Base
{
    /**
     * Test that when we invoke the updater, the message log gets populated with the commands that are run.
     */
    public function testUpdateOutput() : void
    {
        $c = $this->cosy;
        $dir = $this->dir;
        $this->getMockOutputWithUpdate('eirik/private-pack', '1.0.0', '1.0.2');
        $this->createComposerFileFromFixtures($dir, 'composer-json-private.json');
        $mock_executer = $this->createMock(CommandExecuter::class);
        $mock_executer->method('executeCommand')
            ->willReturnCallback(function ($cmd) {
                $this->lastCommand = $cmd;
                return 0;
            });
        $this->ensureMockExecuterProvidesLastOutput($mock_executer);
        $c->setExecuter($mock_executer);
        $this->registerProviderFactory($c);
        $this->placeComposerLockContentsFromFixture('composer-lock-private.lock', $dir);
        $c->run();
        $this->assertOutputContainsMessage('Creating command composer update -n --no-ansi eirik/private-pack --with-dependencies', $c);
        $this->assertEquals(true, true);
    }

    public function testTokenIsMaskedInOutput(): void
    {
        $c = $this->cosy;
        $token = 'user-token';
        $c->setAuthentication($token);
        $c->getLogger()->log('info', new Message('Some message containing ' . $token . ' in the middle'));
        $c->getLogger()->log('info', new Message('Command with token https://x-token:' . $token . '@github.com/a/b', Message::COMMAND));
        foreach ($c->getOutput() as $msg) {
            $this->assertStringNotContainsString($token, $msg->getMessage(), 'Token must not appear in output');
        }
        $masked = CosyComposer::maskToken($token);
        $this->assertOutputContainsMessage('Some message containing ' . $masked, $c);
        $this->assertOutputContainsMessage('https://x-token:' . $masked, $c);
    }
}
