<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\CommandExecuter;
use eiriksm\CosyComposer\CosyComposer;
use eiriksm\CosyComposer\ProviderFactory;
use eiriksm\CosyComposer\Providers\Github;
use eiriksm\CosyComposer\Providers\PublicGithubWrapper;
use eiriksm\CosyComposerTest\GetCosyTrait;
use PHPUnit\Framework\TestCase;
use Violinist\Slug\Slug;
use Wa72\SimpleLogger\ArrayLogger;

/**
 * Tests for how CosyComposer sets up the provider clients.
 *
 * These are private methods. They are tested directly, since the cases here
 * either need a real provider client, or can not happen during a normal run.
 */
class CosyComposerProviderClientTest extends TestCase
{
    use GetCosyTrait;

    public function tearDown() : void
    {
        parent::tearDown();
        putenv('USE_GITHUB_PUBLIC_WRAPPER');
    }

    public function testPreparePrClientKeepsClientWhenPublicWrapperIsNotEnabled() : void
    {
        $cosy = $this->getMockCosy();
        $cosy->setLogger(new ArrayLogger());
        $client = $this->createMock(Github::class);
        $this->setPrivateProperty($cosy, 'client', $client);
        $this->invokePrivateMethod($cosy, 'preparePrClient');
        self::assertSame($client, $this->getPrivateProperty($cosy, 'client'));
        self::assertContains('Public github wrapper not enabled', $this->getMessages($cosy));
    }

    public function testPreparePrClientUsesPublicWrapperForPublicRepos() : void
    {
        putenv('USE_GITHUB_PUBLIC_WRAPPER=true');
        $cosy = $this->getMockCosy();
        $cosy->setLogger(new ArrayLogger());
        $this->setPrivateProperty($cosy, 'client', $this->createMock(Github::class));
        $this->setPrivateProperty($cosy, 'isPrivate', false);
        $this->invokePrivateMethod($cosy, 'preparePrClient');
        self::assertInstanceOf(PublicGithubWrapper::class, $this->getPrivateProperty($cosy, 'client'));
        self::assertContains('Public github wrapper enabled', $this->getMessages($cosy));
    }

    public function testGetClientCreatesProviderFactoryWhenNotSet() : void
    {
        $cosy = new CosyComposer($this->createMock(CommandExecuter::class));
        $cosy->setUrl('https://github.com/a/b');
        $client = $this->invokePrivateMethod($cosy, 'getClient', Slug::createFromUrl('https://github.com/a/b'));
        self::assertInstanceOf(Github::class, $client);
        self::assertInstanceOf(ProviderFactory::class, $this->getPrivateProperty($cosy, 'providerFactory'));
    }

    /**
     * @return string[]
     */
    private function getMessages(CosyComposer $cosy) : array
    {
        $messages = [];
        foreach ($cosy->getOutput() as $message) {
            $messages[] = $message->getMessage();
        }
        return $messages;
    }

    /**
     * @param mixed ...$arguments
     *
     * @return mixed
     */
    private function invokePrivateMethod(CosyComposer $cosy, string $method_name, ...$arguments)
    {
        $method = new \ReflectionMethod($cosy, $method_name);
        $method->setAccessible(true);
        return $method->invoke($cosy, ...$arguments);
    }

    /**
     * @param mixed $value
     */
    private function setPrivateProperty(CosyComposer $cosy, string $property_name, $value) : void
    {
        $property = new \ReflectionProperty($cosy, $property_name);
        $property->setAccessible(true);
        $property->setValue($cosy, $value);
    }

    /**
     * @return mixed
     */
    private function getPrivateProperty(CosyComposer $cosy, string $property_name)
    {
        $property = new \ReflectionProperty($cosy, $property_name);
        $property->setAccessible(true);
        return $property->getValue($cosy);
    }
}
