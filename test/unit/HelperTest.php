<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\Helpers;
use eiriksm\CosyComposer\ProviderInterface;
use eiriksm\CosyComposer\Providers\NamedPrs;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Violinist\Config\Config;
use Violinist\Slug\Slug;

class HelperTest extends TestCase
{

    /**
     * Unit test for the createBranchName method.
     *
     * @dataProvider branchNameProvider
     */
    public function testBranchName($item, $one_per_package, $config, $expected) : void
    {
        $this->assertEquals($expected, Helpers::createBranchName($item, $one_per_package, $config));
    }

    /**
     * Unit test for the createBranchNameForGroup method.
     *
     * @dataProvider branchNameProviderGroup
     */
    public function testGroupBranch(\stdClass $rule, Config $config, $expected) : void
    {
        self::assertEquals($expected, Helpers::createBranchNameForGroup($rule, $config));
    }

    /**
     * @param array<string, mixed> $violinist_config
     */
    private static function createConfig(array $violinist_config) : Config
    {
        return Config::createFromComposerData((object) [
            'extra' => (object) [
                'violinist' => (object) $violinist_config,
            ],
        ]);
    }

    /**
     * @dataProvider securityUpdateBypassesConcurrentLimitProvider
     *
     * @param array<string, mixed> $violinist_config
     */
    public function testSecurityUpdateBypassesConcurrentLimit(array $violinist_config, bool $security_update, bool $expected): void
    {
        self::assertSame($expected, Helpers::securityUpdateBypassesConcurrentLimit(self::createConfig($violinist_config), $security_update));
    }

    /**
     * @return array<string, array{array<string, mixed>, bool, bool}>
     */
    public static function securityUpdateBypassesConcurrentLimitProvider(): array
    {
        return [
            'security update allowed through the limit' => [
                ['allow_security_updates_on_concurrent_limit' => 1],
                true,
                true,
            ],
            'security update not allowed through the limit' => [
                [],
                true,
                false,
            ],
            'not a security update' => [
                ['allow_security_updates_on_concurrent_limit' => 1],
                false,
                false,
            ],
        ];
    }

    /**
     * @dataProvider getConcurrentLimitBypassPackageProvider
     *
     * @param array<string, mixed> $violinist_config
     * @param string[] $package_names
     */
    public function testGetConcurrentLimitBypassPackage(array $violinist_config, array $package_names, ?string $expected): void
    {
        self::assertSame($expected, Helpers::getConcurrentLimitBypassPackage(self::createConfig($violinist_config), $package_names));
    }

    /**
     * @return array<string, array{array<string, mixed>, string[], string|null}>
     */
    public static function getConcurrentLimitBypassPackageProvider(): array
    {
        return [
            'no bypass list' => [
                [],
                ['vendor/package'],
                null,
            ],
            'no package matches' => [
                ['concurrent_updates_bypass_packages' => ['other/*']],
                ['vendor/package'],
                null,
            ],
            'the first package that matches' => [
                ['concurrent_updates_bypass_packages' => ['vendor/*']],
                ['other/package', 'vendor/package', 'vendor/second'],
                'vendor/package',
            ],
        ];
    }

    /**
     * @dataProvider countsTowardsConcurrentLimitProvider
     *
     * @param array<string, mixed> $violinist_config
     * @param string[] $package_names
     */
    public function testCountsTowardsConcurrentLimit(array $violinist_config, array $package_names, bool $security_bypasses_limit, bool $expected): void
    {
        self::assertSame($expected, Helpers::countsTowardsConcurrentLimit(self::createConfig($violinist_config), $package_names, $security_bypasses_limit));
    }

    /**
     * @return array<string, array{array<string, mixed>, string[], bool, bool}>
     */
    public static function countsTowardsConcurrentLimitProvider(): array
    {
        return [
            'no limit set' => [
                ['concurrent_updates_bypass_packages' => ['vendor/*']],
                ['vendor/package'],
                false,
                true,
            ],
            'no limit set, security update' => [
                [],
                ['vendor/package'],
                true,
                true,
            ],
            'not exempt' => [
                ['number_of_concurrent_updates' => 1, 'concurrent_updates_bypass_packages' => ['other/*']],
                ['vendor/package'],
                false,
                true,
            ],
            'bypass package' => [
                ['number_of_concurrent_updates' => 1, 'concurrent_updates_bypass_packages' => ['vendor/*']],
                ['vendor/package'],
                false,
                false,
            ],
            'one package of a group bypasses' => [
                ['number_of_concurrent_updates' => 1, 'concurrent_updates_bypass_packages' => ['vendor/*']],
                ['other/package', 'vendor/package'],
                false,
                false,
            ],
            'security update allowed through the limit' => [
                ['number_of_concurrent_updates' => 1],
                ['vendor/package'],
                true,
                false,
            ],
        ];
    }

    /**
     * @return array<int, array{\stdClass, bool, Config|null, string}>
     */
    public static function branchNameProvider() : array
    {
        return [
            [
                (object) [
                    'name' => 'test',
                    'version' => '1.0.0',
                    'latest' => '1.0.2',
                ],
                false,
                null,
                'test100102',
            ],
            [
                (object) [
                    'name' => 'test',
                    'version' => '1.0.0',
                    'latest' => '1.0.2',
                ],
                true,
                null,
                'violinisttest',
            ],
            [
                (object) [
                    'name' => 'test',
                    'version' => '1.0.0',
                    'latest' => '1.0.2',
                ],
                false,
                Config::createFromComposerData((object) [
                    'extra' => (object) [
                        'violinist' => (object) [
                            'branch_prefix' => 'test-',
                        ],
                    ],
                ]),
                'test-test100102',
            ],
            [
                (object) [
                    'name' => 'test',
                    'version' => '1.0.0',
                    'latest' => '1.0.2',
                ],
                true,
                Config::createFromComposerData((object) [
                    'extra' => (object) [
                        'violinist' => (object) [
                            'branch_prefix' => 'test-',
                        ],
                    ],
                ]),
                'test-violinisttest',
            ],
        ];
    }

    /**
     * @return array<int, array{\stdClass, Config, string}>
     */
    public static function branchNameProviderGroup() : array
    {
        return [
            [
                (object) [
                    'name' => 'test',
                    'slug' => 'slug',
                ],
                Config::createFromComposerData((object) [
                    'extra' => (object) [
                        'violinist' => (object) [
                            'branch_prefix' => 'test-',
                        ],
                    ],
                ]),
                'test-slug',
            ],
            [
                (object) [
                    'name' => 'test',
                    'slug' => '',
                ],
                Config::createFromComposerData((object) [
                    'extra' => (object) [
                        'violinist' => (object) [
                            'branch_prefix' => 'test-',
                        ],
                    ],
                ]),
                'test-test',
            ],
            [
                (object) [
                    'name' => 'test',
                    'slug' => '',
                ],
                Config::createFromComposerData((object) []),
                'test',
            ],
            [
                (object) [
                    'name' => 'test',
                    'slug' => 'slug',
                ],
                Config::createFromComposerData((object) []),
                'slug',
            ],
            // A branch_prefix set in the group rule config takes precedence
            // over the global branch_prefix.
            [
                (object) [
                    'name' => 'test',
                    'slug' => 'slug',
                    'config' => (object) [
                        'branch_prefix' => 'group-',
                    ],
                ],
                Config::createFromComposerData((object) [
                    'extra' => (object) [
                        'violinist' => (object) [
                            'branch_prefix' => 'test-',
                        ],
                    ],
                ]),
                'group-slug',
            ],
            // A branch_prefix in the group rule config also works when there
            // is no global branch_prefix.
            [
                (object) [
                    'name' => 'test',
                    'slug' => '',
                    'config' => (object) [
                        'branch_prefix' => 'group-',
                    ],
                ],
                Config::createFromComposerData((object) []),
                'group-test',
            ],
            // When the group rule config does not set a branch_prefix, the
            // global branch_prefix is still used.
            [
                (object) [
                    'name' => 'test',
                    'slug' => 'slug',
                    'config' => (object) [
                        'default_branch' => 'some-branch',
                    ],
                ],
                Config::createFromComposerData((object) [
                    'extra' => (object) [
                        'violinist' => (object) [
                            'branch_prefix' => 'test-',
                        ],
                    ],
                ]),
                'test-slug',
            ],
        ];
    }

    /**
     * @dataProvider composerOutdatedCommandProvider
     */
    public function testCreateComposerOutdatedCommandFromConfig($outdated_flag, $direct, $expected) : void
    {
        $config = $this->getMockBuilder(Config::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getComposerOutdatedFlag'])
            ->getMock();
        $config
            ->expects(self::once())
            ->method('getComposerOutdatedFlag')
            ->willReturn($outdated_flag);

        self::assertSame($expected, Helpers::createComposerOutdatedCommandFromConfig($config, $direct));
    }

    /**
     * @dataProvider shouldUpdatePrProvider
     */
    public function testShouldUpdatePr($branch_name, $pr_params, NamedPrs $prs_named, $expected) : void
    {
        self::assertSame($expected, Helpers::shouldUpdatePr($branch_name, $pr_params, $prs_named));
    }

    /**
     * @return array<string, array{string, array<string, string>, NamedPrs, bool}>
     */
    public static function shouldUpdatePrProvider() : array
    {
        $base_pr = [
            'head' => ['ref' => 'my-branch'],
            'title' => 'Update package to 1.0.1',
            'body' => 'This updates package from 1.0.0 to 1.0.1.',
        ];

        return [
            'cleared body returns true' => [
                'my-branch',
                ['title' => $base_pr['title'], 'body' => $base_pr['body']],
                NamedPrs::createFromArray([['body' => null] + $base_pr]),
                true,
            ],
            'empty branch name returns false' => [
                '',
                ['title' => 'Update', 'body' => 'body'],
                NamedPrs::createFromArray([$base_pr]),
                false,
            ],
            'empty pr_params returns false' => [
                'my-branch',
                [],
                NamedPrs::createFromArray([$base_pr]),
                false,
            ],
            'no change returns false' => [
                'my-branch',
                ['title' => 'Update package to 1.0.1', 'body' => 'This updates package from 1.0.0 to 1.0.1.'],
                NamedPrs::createFromArray([$base_pr]),
                false,
            ],
            'title changed returns true' => [
                'my-branch',
                ['title' => 'Security update for package to 1.0.1', 'body' => 'This updates package from 1.0.0 to 1.0.1.'],
                NamedPrs::createFromArray([$base_pr]),
                true,
            ],
            'body changed returns true' => [
                'my-branch',
                ['title' => 'Update package to 1.0.1', 'body' => 'This updates package from 1.0.0 to 1.0.2 with additional packages.'],
                NamedPrs::createFromArray([$base_pr]),
                true,
            ],
            'both title and body changed returns true' => [
                'my-branch',
                ['title' => 'New title', 'body' => 'New body'],
                NamedPrs::createFromArray([$base_pr]),
                true,
            ],
            'branch not in named prs returns false' => [
                'unknown-branch',
                ['title' => 'Update', 'body' => 'body'],
                NamedPrs::createFromArray([$base_pr]),
                false,
            ],
            'body with whitespace difference returns false' => [
                'my-branch',
                ['title' => 'Update package to 1.0.1', 'body' => '  This updates package from 1.0.0 to 1.0.1.  '],
                NamedPrs::createFromArray([$base_pr]),
                false,
            ],
        ];
    }

    public function testHandleAutoMergeDoesNotPropagateExceptionFromProvider(): void
    {
        $config = Config::createFromComposerData((object) [
            'extra' => (object) [
                'violinist' => (object) [
                    'automerge' => 1,
                ],
            ],
        ]);
        $slug = Slug::createFromUrl('http://github.com/testUser/testRepo');
        $client = $this->createMock(ProviderInterface::class);
        $client->expects(self::once())
            ->method('enableAutomerge')
            ->willThrowException(new \RuntimeException('Network error'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::atLeastOnce())
            ->method('log')
            ->with('info', self::isType('string'));

        // This should not throw, even though the provider does.
        Helpers::handleAutoMerge($client, $logger, $slug, $config, ['number' => 1]);
    }

    public function testHandleAutoMergeLogsWhenProviderCanNotEnableIt(): void
    {
        $config = Config::createFromComposerData((object) [
            'extra' => (object) [
                'violinist' => (object) [
                    'automerge' => 1,
                ],
            ],
        ]);
        $client = $this->createMock(ProviderInterface::class);
        $client->expects(self::once())
            ->method('enableAutomerge')
            ->willReturn(false);
        $messages = [];
        Helpers::handleAutoMerge($client, $this->getLoggerCollecting($messages), Slug::createFromUrl('http://github.com/testUser/testRepo'), $config, ['number' => 1]);
        self::assertContains('Enabling automerge failed.', $messages);
    }

    /**
     * @dataProvider addLabelsResultProvider
     */
    public function testHandleLabelsLogsTheResult(bool $result, string $expected_message): void
    {
        $config = Config::createFromComposerData((object) [
            'extra' => (object) [
                'violinist' => (object) [
                    'labels' => ['dependencies'],
                ],
            ],
        ]);
        $client = $this->createMock(ProviderInterface::class);
        $client->expects(self::once())
            ->method('addLabels')
            ->with(['number' => 1], self::isInstanceOf(Slug::class), ['dependencies'])
            ->willReturn($result);
        $messages = [];
        Helpers::handleLabels($client, $this->getLoggerCollecting($messages), Slug::createFromUrl('http://github.com/testUser/testRepo'), $config, ['number' => 1]);
        self::assertContains($expected_message, $messages);
    }

    /**
     * @return array<string, array{bool, string}>
     */
    public static function addLabelsResultProvider(): array
    {
        return [
            'labels added' => [true, 'Labels added successfully'],
            'labels not added' => [false, 'Error adding labels'],
        ];
    }

    /**
     * A logger that collects the messages it gets.
     *
     * @param string[] $messages
     */
    private function getLoggerCollecting(array &$messages): LoggerInterface
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('log')
            ->willReturnCallback(function ($level, $message) use (&$messages) {
                $messages[] = (string) $message;
            });
        return $logger;
    }

    /**
     * @return array<string, array{string, bool, string[]}>
     */
    public static function composerOutdatedCommandProvider() : array
    {
        return [
            'patch and direct' => [
                'patch',
                true,
                ['composer', 'outdated', '--format=json', '--no-interaction', '--direct', '--patch-only'],
            ],
            'minor' => [
                'minor',
                false,
                ['composer', 'outdated', '--format=json', '--no-interaction', '--minor-only'],
            ],
            'major only' => [
                'major-only',
                false,
                ['composer', 'outdated', '--format=json', '--no-interaction', '--major-only'],
            ],
            'major' => [
                'major',
                true,
                ['composer', 'outdated', '--format=json', '--no-interaction', '--direct'],
            ],
            'unknown defaults to minor only' => [
                'unexpected',
                false,
                ['composer', 'outdated', '--format=json', '--no-interaction', '--minor-only'],
            ],
        ];
    }
}
