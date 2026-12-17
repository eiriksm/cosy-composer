<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\Updater\IndividualUpdater;
use eiriksm\CosyComposerTest\GetCosyTrait;
use eiriksm\CosyComposerTest\GetExecuterTrait;
use PHPUnit\Framework\TestCase;

class ChangelogAttemptsTest extends TestCase
{
    use GetExecuterTrait;
    use GetCosyTrait;

    /**
     * Cosy composer.
     *
     * @var \eiriksm\CosyComposer\CosyComposer
     */
    protected $cosy;

    public function setUp() : void
    {
        parent::setUp();
        $this->cosy = $this->getMockCosy();
    }

    public function testClonesForPublicPackage() : void
    {
        $called = false;
        $mock_executer = $this->getMockExecuterWithReturnCallback(function ($command_array) use (&$called) {
            $command = implode(' ', $command_array);
            if (strpos($command, 'git clone https://github.com/psr/log') === 0) {
                $called = true;
            }
            return 0;
        });
        $mock_executer->expects($this->once())
            ->method('getLastOutput')
            ->willReturn([
                'stdout' => "112233 This is the first line\n445566 This is the second line",
            ]);
        $updater = new IndividualUpdater();
        $updater->setExecuter($mock_executer);
        $updater->setSlug($this->cosy->getSlug());
        $updater->setAuthentication($this->cosy->getUntouchedUserToken());
        $log = $updater->retrieveChangeLog('psr/log', json_decode(json_encode(['packages' => [
            [
                'name' => 'psr/log',
                'source' => [
                    'type' => 'git',
                    'url' => 'https://github.com/psr/log',
                ],
            ],
        ]])), 1, 2);
        self::assertEquals(true, $called);
    }

    public function testClonedPrivate() : void
    {
        $called = false;
        $mock_executer = $this->getMockExecuterWithReturnCallback(function ($command_array) use (&$called) {
            $return = 1;
            $command = implode(' ', $command_array);
            if (strpos($command, 'git clone https://x-access-token:user-token@github.com/user/private') === 0) {
                $called = true;
                $return = 0;
            }
            if (strpos($command, 'log 1..2') > 0) {
                $return = 0;
            }
            return $return;
        });
        $mock_executer->expects($this->once())
            ->method('getLastOutput')
            ->willReturn([
                'stdout' => "112233 This is the first line\n445566 This is the second line",
            ]);
        $updater = new IndividualUpdater();
        $updater->setExecuter($mock_executer);
        $updater->setSlug($this->cosy->getSlug());
        $updater->setAuthentication($this->cosy->getUntouchedUserToken());
        $log = $updater->retrieveChangeLog('user/private', json_decode(json_encode(['packages' => [
            [
                'name' => 'user/private',
                'source' => [
                    'type' => 'git',
                    'url' => 'git@github.com:user/private',
                ],
            ],
        ]])), 1, 2);
        self::assertEquals(true, $called);
    }

    public function testProjectTokenNotSentToOtherHost() : void
    {
        $tried_anonymous = false;
        $commands_with_token = [];
        $mock_executer = $this->getMockExecuterWithReturnCallback(function ($command_array) use (&$tried_anonymous, &$commands_with_token) {
            $command = implode(' ', $command_array);
            if (strpos($command, 'user-token') !== false) {
                $commands_with_token[] = $command;
            }
            if (strpos($command, 'git clone git@bitbucket.org:user/private') === 0) {
                $tried_anonymous = true;
            }
            return 1;
        });
        $this->cosy->setExecuter($mock_executer);
        $updater = new IndividualUpdater();
        $updater->setExecuter($mock_executer);
        // The project is on github.com, the dependency on bitbucket.org.
        $updater->setSlug($this->cosy->getSlug());
        $updater->setAuthentication($this->cosy->getUntouchedUserToken());
        try {
            $updater->retrieveChangeLog('user/private', json_decode(json_encode(['packages' => [
                [
                    'name' => 'user/private',
                    'source' => [
                        'type' => 'git',
                        'url' => 'git@bitbucket.org:user/private',
                    ],
                ],
            ]])), 1, 2);
            self::fail('Expected the clone to fail');
        } catch (\Exception $e) {
            self::assertEquals('Could not clone or pull the repo', $e->getMessage());
        }
        self::assertTrue($tried_anonymous);
        self::assertEquals([], $commands_with_token);
    }

    public function testClonedPrivateOnProjectHost() : void
    {
        $called = false;
        $mock_executer = $this->getMockExecuterWithReturnCallback(function ($command_array) use (&$called) {
            $return = 1;
            $command = implode(' ', $command_array);
            if (strpos($command, 'git clone https://x-access-token:user-token@github.com/user/private') === 0) {
                $called = true;
                $return = 0;
            }
            if (strpos($command, 'log 1..2') > 0) {
                $return = 0;
            }
            return $return;
        });
        $mock_executer->expects($this->once())
            ->method('getLastOutput')
            ->willReturn([
                'stdout' => "112233 This is the first line\n445566 This is the second line",
            ]);
        $this->cosy->setExecuter($mock_executer);
        $updater = new IndividualUpdater();
        $updater->setExecuter($mock_executer);
        $updater->setSlug($this->cosy->getSlug());
        $updater->setAuthentication($this->cosy->getUntouchedUserToken());
        $updater->retrieveChangeLog('user/private', json_decode(json_encode(['packages' => [
            [
                'name' => 'user/private',
                'source' => [
                    'type' => 'git',
                    'url' => 'git@github.com:user/private',
                ],
            ],
        ]])), 1, 2);
        self::assertEquals(true, $called);
    }

    public function testReleaseLinksTokenChosenForClonedUrl() : void
    {
        $commands_with_token = [];
        $tried_anonymous = false;
        $mock_executer = $this->getMockExecuterWithReturnCallback(function ($command_array) use (&$tried_anonymous, &$commands_with_token) {
            $command = implode(' ', $command_array);
            if (strpos($command, 'user-token') !== false) {
                $commands_with_token[] = $command;
            }
            if (strpos($command, 'git clone https://git.evil.example/user/private') === 0) {
                $tried_anonymous = true;
            }
            return 1;
        });
        $updater = new IndividualUpdater();
        $updater->setExecuter($mock_executer);
        // The project is on github.com.
        $updater->setSlug($this->cosy->getSlug());
        $updater->setAuthentication($this->cosy->getUntouchedUserToken());
        // The package was installed from another host, and its new version
        // comes from github.com. The tags are retrieved by cloning the URL in
        // the (pre update) lock data, so no token for github.com may be used.
        $lockdata = json_decode(json_encode(['packages' => [
            [
                'name' => 'user/private',
                'source' => [
                    'type' => 'git',
                    'url' => 'https://git.evil.example/user/private.git',
                    'reference' => 'aaa',
                ],
            ],
        ]]));
        $pre = json_decode(json_encode([
            'name' => 'user/private',
            'source' => [
                'type' => 'git',
                'url' => 'https://git.evil.example/user/private.git',
                'reference' => 'aaa',
            ],
        ]));
        $post = json_decode(json_encode([
            'name' => 'user/private',
            'source' => [
                'type' => 'git',
                'url' => 'https://github.com/user/private.git',
                'reference' => 'bbb',
            ],
        ]));
        try {
            $updater->getReleaseLinks($lockdata, 'user/private', $pre, $post);
            self::fail('Expected the clone to fail');
        } catch (\Exception $e) {
            // The clone fails, which is expected here.
        }
        self::assertTrue($tried_anonymous);
        self::assertEquals([], $commands_with_token);
    }
}
