<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\GroupUpdateItem;
use eiriksm\CosyComposer\IndividualUpdateItem;
use eiriksm\CosyComposer\Providers\NamedPrs;
use eiriksm\CosyComposer\UpdateItemInterface;
use eiriksm\CosyComposer\Updater\IndividualUpdater;
use PHPUnit\Framework\TestCase;
use Violinist\Config\Config;
use Violinist\ProjectData\ProjectData;
use Wa72\SimpleLogger\ArrayLogger;

class IndividualUpdaterTest extends TestCase
{
    /**
     * @dataProvider getTestCreateGroups
     */
    public function testCreateGroups(array $items, Config $config, $expected)
    {
        $object_items = array_map(function ($item) {
            return new IndividualUpdateItem($item);
        }, $items);
        // Just throwing an invalid item in there for coverage.
        $object_items[] = 'invalid item';
        $actual = IndividualUpdater::createGroups($object_items, $config);
        self::assertEquals($expected, $actual);
    }

    public static function getTestCreateGroups()
    {
        $simple_rules_config = Config::createFromComposerData((object) [
            'extra' => (object) [
                'violinist' => (object) [
                    'rules' => [
                        (object) [
                            'name' => 'test',
                            'slug' => 'psr-log',
                            'matchRules' => [
                                (object) [
                                    'type' => 'names',
                                    'values' => [
                                        'psr/*',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);
        $simple_group_item = new GroupUpdateItem((object) [
            'name' => 'test',
            'slug' => 'psr-log',
            'matchRules' => [
                (object) [
                    'type' => 'names',
                    'values' => [
                        'psr/*',
                    ],
                ],
            ],
        ], (object) [
            'name' => 'psr/log',
            'version' => '1.0.0',
            'latest' => '1.0.2',
        ], $simple_rules_config);
        $simple_group_item->addData((object) [
            'name' => 'psr/cache',
            'version' => '1.0.0',
            'latest' => '1.0.2',
        ]);
        $hash = md5(json_encode($simple_rules_config->getRules()[0]));
        return [
            [
                [
                    (object) [
                        'name' => 'psr/log',
                        'version' => '1.0.0',
                        'latest' => '1.0.2',
                    ],
                ],
                new Config(),
                [],
            ],
            [
                [
                    (object) [
                        'name' => 'psr/log',
                        'version' => '1.0.0',
                        'latest' => '1.0.2',
                    ],
                ],
                Config::createFromComposerData((object) [
                    'extra' => (object) [
                        'violinist' => (object) [
                            'rules' => [
                                (object) [
                                    'name' => 'test',
                                    'slug' => 'psr-log',
                                ],
                            ],
                        ],
                    ],
                ]),
                [],
            ],
            [
                [
                    (object) [
                        'name' => 'psr/log',
                        'version' => '1.0.0',
                        'latest' => '1.0.2',
                    ],
                    (object) [
                        'name' => 'psr/cache',
                        'version' => '1.0.0',
                        'latest' => '1.0.2',
                    ],
                ],
                $simple_rules_config,
                [
                     $hash => $simple_group_item,
                ],
            ],
        ];
    }

    /**
     * Only constraints we can reason about are used to update beyond them.
     */
    public function testGroupRequireBeyondConstraint() : void
    {
        $packages = [
            // Needs to go beyond its constraint, so it keeps the operator.
            'vendor/beyond' => ['^1.0', '2.0.0'],
            // Starts with 0, which has no operator to keep.
            'vendor/zero' => ['0.5.*', '1.0.0'],
            // A dev constraint is left to the regular update path.
            'vendor/dev' => ['dev-main', '2.0.0'],
            // A constraint semver can not parse is left to the regular update
            // path. Composer itself would also refuse it.
            'vendor/invalid' => ['~>1.0', '2.0.0'],
        ];
        $rule = (object) [
            'name' => 'Vendor',
            'matchRules' => [
                (object) [
                    'type' => 'names',
                    'values' => ['vendor/*'],
                ],
            ],
        ];
        $composer_json = (object) ['require' => (object) []];
        $group = null;
        foreach ($packages as $name => [$constraint, $latest]) {
            $composer_json->require->{$name} = $constraint;
            $data = (object) [
                'name' => $name,
                'version' => '1.0.0',
                'latest' => $latest,
            ];
            if (!$group) {
                $group = new GroupUpdateItem($rule, $data, new Config());
                continue;
            }
            $group->addData($data);
        }
        $method = new \ReflectionMethod(IndividualUpdater::class, 'getGroupRequireBeyondConstraint');
        $method->setAccessible(true);
        $require = $method->invoke(new IndividualUpdater(), $group, $composer_json, array_keys($packages));
        self::assertEquals([
            'vendor/beyond' => '^2.0.0',
            'vendor/zero' => '1.0.0',
        ], $require);
    }

    /**
     * @dataProvider composerJsonSectionProvider
     */
    public function testComposerJsonSection(string $package_name, string $expected_section, string $expected_constraint) : void
    {
        $composer_json = (object) [
            'require' => (object) [
                'psr/log' => ' ^1.0 ',
            ],
            'require-dev' => (object) [
                'phpunit/phpunit' => '^9.6',
            ],
        ];
        $updater = new IndividualUpdater();
        $get_require_section = new \ReflectionMethod($updater, 'getRequireSection');
        $get_require_section->setAccessible(true);
        $get_constraint = new \ReflectionMethod($updater, 'getConstraintFromComposerJson');
        $get_constraint->setAccessible(true);
        self::assertSame($expected_section, $get_require_section->invoke($updater, $composer_json, $package_name));
        self::assertSame($expected_constraint, $get_constraint->invoke($updater, $composer_json, $package_name));
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function composerJsonSectionProvider() : array
    {
        return [
            // The constraint is trimmed.
            'in require' => ['psr/log', 'require', '^1.0'],
            'in require-dev' => ['phpunit/phpunit', 'require-dev', '^9.6'],
            'not in composer.json' => ['vendor/missing', '', ''],
        ];
    }

    /**
     * Only groups and individual packages can be updated.
     */
    public function testUpdateItemOfUnknownType() : void
    {
        $item = new class implements UpdateItemInterface {
            public function getPackageName() : string
            {
                return 'vendor/package';
            }
        };
        $method = new \ReflectionMethod(IndividualUpdater::class, 'handleUpdateItem');
        $method->setAccessible(true);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The item object is not an instance of IndividualUpdateItem');
        $method->invoke(new IndividualUpdater(), $item, null, null, false, null, new NamedPrs(), null, null, null, false, new Config(), false);
    }

    /**
     * IndirectWithDirectFilterer always sets children_with_update to an array,
     * but the related package names do not rely on it.
     *
     * @param string[] $expected
     *
     * @dataProvider relatedPackageNamesProvider
     */
    public function testRelatedPackageNames(\stdClass $data, array $expected) : void
    {
        $method = new \ReflectionMethod(IndividualUpdater::class, 'getRelatedPackageNames');
        $method->setAccessible(true);
        self::assertSame($expected, $method->invoke(new IndividualUpdater(), new IndividualUpdateItem($data)));
    }

    /**
     * @return array<string, array{\stdClass, string[]}>
     */
    public static function relatedPackageNamesProvider() : array
    {
        return [
            'children_with_update that is not an array' => [
                (object) [
                    'name' => 'vendor/direct',
                    'children_with_update' => 'vendor/indirect',
                ],
                [],
            ],
            'only child_with_update' => [
                (object) [
                    'name' => 'vendor/direct',
                    'child_with_update' => 'vendor/indirect',
                ],
                ['vendor/indirect'],
            ],
        ];
    }

    public function testLabelsWithoutAgencyOrEnterpriseRole() : void
    {
        $config = Config::createFromComposerData((object) [
            'extra' => (object) [
                'violinist' => (object) [
                    'labels' => ['dependencies'],
                ],
            ],
        ]);
        $logger = new ArrayLogger();
        $updater = new IndividualUpdater();
        $updater->setLogger($logger);
        $updater->setProjectData(new ProjectData());
        $method = new \ReflectionMethod(IndividualUpdater::class, 'handleLabels');
        $method->setAccessible(true);
        // No client is set, so this would fail if it tried to add the labels.
        $method->invoke($updater, $config, ['number' => 123]);
        $messages = array_map(function (array $item) : string {
            return (string) $item['message'];
        }, $logger->get());
        self::assertContains('Not adding labels to the PR, since the project does not have an agency or enterprise role', $messages);
    }
}
