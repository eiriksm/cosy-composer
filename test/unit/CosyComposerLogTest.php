<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\CosyComposer;
use eiriksm\CosyComposer\ProviderInterface;
use eiriksm\CosyComposerTest\GetCosyTrait;
use PHPUnit\Framework\TestCase;
use Violinist\Config\Config;
use Wa72\SimpleLogger\ArrayLogger;

/**
 * Tests for log messages about labels and extends in CosyComposer.
 *
 * The methods are protected, so they are tested directly. To make the chain of
 * extends fail to resolve, a mock of the config is used.
 */
class CosyComposerLogTest extends TestCase
{
    use GetCosyTrait;

    /**
     * @param array<string, string[]> $violinist_config
     *
     * @dataProvider labelsProvider
     */
    public function testLabelsNeedAgencyOrEnterpriseRole(array $violinist_config, bool $security_update) : void
    {
        // The project from getMockCosy() has no roles.
        $cosy = $this->getMockCosy();
        $cosy->setLogger(new ArrayLogger());
        $client = $this->createMock(ProviderInterface::class);
        $client->expects($this->never())
            ->method('addLabels');
        $this->setPrivateProperty($cosy, 'isPrivate', true);
        $this->setPrivateProperty($cosy, 'privateClient', $client);
        $config = Config::createFromComposerData((object) [
            'extra' => (object) [
                'violinist' => (object) $violinist_config,
            ],
        ]);
        $this->invokePrivateMethod($cosy, 'handleLabels', $config, ['number' => 123], $security_update);
        self::assertContains('Not adding labels to the PR, since the project does not have an agency or enterprise role', $this->getMessages($cosy));
    }

    /**
     * @return array<string, array{array<string, string[]>, bool}>
     */
    public static function labelsProvider() : array
    {
        return [
            'labels' => [['labels' => ['dependencies']], false],
            'security labels on a security update' => [['labels_security' => ['security']], true],
        ];
    }

    public function testExtendsChainThatCanNotBeResolved() : void
    {
        $cosy = $this->getMockCosy();
        $cosy->setLogger(new ArrayLogger());
        $config = $this->createMock(Config::class);
        $config->method('getExtendNameForKey')
            ->willReturn('vendor/extends-config');
        $config->method('getReadableChainForExtendName')
            ->willThrowException(new \RuntimeException('Could not find the parent of vendor/extends-config in extends chain'));
        $this->invokePrivateMethod($cosy, 'logConfigOverride', $config, 'number_of_concurrent_updates');
        $messages = $this->getMessages($cosy);
        self::assertContains('The config option number_of_concurrent_updates was set by the extends config vendor/extends-config', $messages);
        self::assertContains('Could not resolve the chain of extends for vendor/extends-config: Could not find the parent of vendor/extends-config in extends chain', $messages);
        self::assertCount(2, $messages);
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
     */
    private function invokePrivateMethod(CosyComposer $cosy, string $method_name, ...$arguments) : void
    {
        $method = new \ReflectionMethod($cosy, $method_name);
        $method->setAccessible(true);
        $method->invoke($cosy, ...$arguments);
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
}
