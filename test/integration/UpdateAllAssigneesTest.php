<?php

namespace eiriksm\CosyComposerTest\integration;

use Violinist\ProjectData\ProjectData;

class UpdateAllAssigneesTest extends UpdateAllBase
{

    protected $composerJson = 'composer.allow_all_assignees.json';

    public function testUpdateAllAssignees() : void
    {
        $project = new ProjectData();
        $project->setRoles(['agency']);
        $this->cosy->setProject($project);
        $found_assignees = false;
        $this->getMockProvider()->method('createPullRequest')
            ->willReturnCallback(function ($slug, $pr_params) use (&$found_assignees) {
                if (empty($pr_params["assignees"])) {
                    return;
                }
                foreach ($pr_params["assignees"] as $assignee) {
                    foreach (['user1', 'user2'] as $user) {
                        if ($assignee === $user) {
                            continue 2;
                        }
                    }
                    return;
                }
                $found_assignees = true;
            });
        $this->cosy->run();
        self::assertEquals($found_assignees, true);
    }

    /**
     * Test the assignees when the project has no agency or enterprise role.
     *
     * @param string[] $expected_assignees
     *
     * @dataProvider assigneesProvider
     */
    public function testUpdateAllAssigneesProgrammatic(bool $setting, array $expected_assignees) : void
    {
        $this->cosy->setAssigneesAllowed($setting);
        $assignees = null;
        $this->getMockProvider()->method('createPullRequest')
            ->willReturnCallback(function ($slug, $pr_params) use (&$assignees) {
                $assignees = $pr_params['assignees'];
                return [
                    'html_url' => 'https://example.com/pr/1',
                ];
            });
        $this->cosy->run();
        self::assertFalse($this->findMessage('Caught exception while running update all', $this->cosy));
        self::assertSame($expected_assignees, $assignees);
        $ignored_message = $this->findMessage('Configuration was detected for assignees, but will be ignored', $this->cosy);
        self::assertSame(!$setting, (bool) $ignored_message);
    }

    /**
     * @return array<string, array{bool, string[]}>
     */
    public static function assigneesProvider() : array
    {
        return [
            'allowed' => [true, ['user1', 'user2']],
            'not allowed' => [false, []],
        ];
    }
}
