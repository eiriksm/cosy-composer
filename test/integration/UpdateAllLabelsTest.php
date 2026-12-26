<?php

namespace eiriksm\CosyComposerTest\integration;

use Violinist\ProjectData\ProjectData;
use Violinist\Slug\Slug;
use Violinist\SymfonyCloudSecurityChecker\SecurityChecker;

/**
 * Test that a new pull request with all updates gets the configured labels.
 */
class UpdateAllLabelsTest extends UpdateAllBase
{
    /** @var string */
    protected $composerJson = 'composer.allow_all_labels.json';

    /**
     * @dataProvider labelsProvider
     *
     * @param list<string> $roles
     * @param array<string, bool> $alerts
     * @param list<list<string>> $expected_labels
     */
    public function testLabelsOnNewPullRequest(array $roles, array $alerts, array $expected_labels) : void
    {
        $project = new ProjectData();
        $project->setRoles($roles);
        $this->cosy->setProject($project);
        $checker = $this->createMock(SecurityChecker::class);
        $checker->method('checkDirectory')
            ->willReturn($alerts);
        $this->cosy->getCheckerFactory()->setChecker($checker);
        $created = 0;
        $this->getMockProvider()->method('createPullRequest')
            ->willReturnCallback(function () use (&$created) {
                $created++;
                return [
                    'html_url' => 'http://example.com/my/pr/1',
                    'number' => 1,
                ];
            });
        $added_labels = [];
        $this->getMockProvider()->method('addLabels')
            ->willReturnCallback(function (array $pr_data, Slug $slug, array $labels) use (&$added_labels) {
                self::assertSame(1, $pr_data['number']);
                $added_labels[] = $labels;
                return true;
            });
        $this->cosy->run();
        self::assertSame(1, $created);
        self::assertSame($expected_labels, $added_labels);
    }

    /**
     * @return array<string, array{list<string>, array<string, bool>, list<list<string>>}>
     */
    public function labelsProvider() : array
    {
        return [
            'regular update' => [['agency'], [], [['dependencies']]],
            'security update' => [['agency'], ['psr/log' => true], [['dependencies', 'security']]],
            'role without labels' => [[], [], []],
        ];
    }
}
