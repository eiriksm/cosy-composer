<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Exceptions\PullRequestNotOpenException;
use eiriksm\CosyComposer\Providers\NamedPrs;
use Violinist\Slug\Slug;

/**
 * Test the edge cases and errors when closing group PRs.
 *
 * Only psr/log is outdated, and none of the group rules match it. So all the
 * group PRs below are no longer relevant, but only some of them can be closed:
 *
 * - 801 is against another base branch, so it is left alone.
 * - One PR has no number, so it is left alone.
 * - 802 only has packages that are no longer in the lock file, and it is
 *   already closed.
 * - 803 has a package that is still in the lock file, and closing it fails.
 * - 804 is closed.
 *
 * The config also has a group rule without a name, and the branches of the PRs
 * do not belong to the named group rule, so the PRs are not kept open because
 * of a group rule.
 */
class CloseGroupPrsErrorsTest extends ComposerUpdateIntegrationBase
{
    private const NOT_OPEN_PRS = [802];

    private const FAILING_PRS = [803];

    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.1.3';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.close.group_rule_up_to_date';
    /** @var bool */
    protected $checkPrUrl = true;

    /**
     * @var array<int, string>
     */
    private array $attemptedPrs = [];

    /**
     * @var int[]
     */
    private array $closedPrs = [];

    public function setUp() : void
    {
        parent::setUp();
        $this->getMockProvider()
            ->method('closePullRequestWithComment')
            ->willReturnCallback(function (Slug $slug, $pr_id, $comment) {
                $this->attemptedPrs[$pr_id] = $comment;
                if (in_array($pr_id, self::NOT_OPEN_PRS, true)) {
                    throw new PullRequestNotOpenException('The PR is not open');
                }
                if (in_array($pr_id, self::FAILING_PRS, true)) {
                    throw new \RuntimeException('Could not close the PR');
                }
                $this->closedPrs[] = $pr_id;
            });
    }

    public function testCloseGroupPrsErrorsAreLogged() : void
    {
        $this->runtestExpectedOutput();

        self::assertEqualsCanonicalizing([802, 803, 804], array_keys($this->attemptedPrs));
        self::assertEquals([804], $this->closedPrs);
        self::assertStringContainsString('(vendor/removed-a, vendor/removed-b) have been removed from the project dependencies', $this->attemptedPrs[802]);
        self::assertStringContainsString('(psr/cache, vendor/removed-a) have been updated outside of this pull request', $this->attemptedPrs[803]);

        $this->assertOutputContainsMessage('Not closing PR 802, since it is no longer open', $this->cosy);
        $this->assertOutputContainsMessage("Caught an exception trying to close pr 803. The message was 'Could not close the PR'", $this->cosy);
        $this->assertOutputContainsMessage('Successfully closed PR 804', $this->cosy);
    }

    /**
     * @param string $dir
     * @param string $filename
     */
    protected function createComposerFileFromFixtures($dir, $filename) : void
    {
        parent::createComposerFileFromFixtures($dir, $filename);
        $composer_file = "$dir/composer.json";
        $composer_data = json_decode((string) file_get_contents($composer_file));
        // A group rule without a name. It does not match psr/log, so it does
        // not turn the update of psr/log into a group update.
        $composer_data->extra->violinist->rules[] = (object) [
            'matchRules' => [
                (object) [
                    'type' => 'names',
                    'values' => ['psr/cache'],
                ],
            ],
        ];
        file_put_contents($composer_file, json_encode($composer_data));
    }

    protected function getPrsNamed() : NamedPrs
    {
        $named_prs = new NamedPrs();
        $named_prs->addFromCommit($this->createGroupCommitMessage(['psr/cache']), $this->createPr(801, 'group-against-other-base', 'notmaster'));
        // A PR without a number or a branch. Without a branch, it is also not
        // added to the list of PRs by branch name.
        $named_prs->addFromCommit($this->createGroupCommitMessage(['psr/cache']), [
            'title' => 'Update group without a number',
            'base' => [
                'ref' => 'master',
                'sha' => '123',
            ],
        ]);
        $pr_without_branch = $this->createPr(802, 'not-used');
        unset($pr_without_branch['head']);
        $named_prs->addFromCommit($this->createGroupCommitMessage(['vendor/removed-a', 'vendor/removed-b']), $pr_without_branch);
        $named_prs->addFromCommit($this->createGroupCommitMessage(['psr/cache', 'vendor/removed-a']), $this->createPr(803, 'group-closing-fails'));
        $named_prs->addFromCommit($this->createGroupCommitMessage(['psr/cache']), $this->createPr(804, 'group-closed'));
        return $named_prs;
    }

    /**
     * @param string[] $packages
     */
    private function createGroupCommitMessage(array $packages) : string
    {
        $update_data = '';
        foreach ($packages as $package) {
            $update_data .= "\n    - { package: $package, from: 1.0.0, to: 1.0.1 }";
        }
        return "Update group my-group\n------\nviolinist_metadata:\n    source: violinist\n    type: group\nupdate_data:$update_data";
    }

    /**
     * @return array<string, mixed>
     */
    private function createPr(int $number, string $branch, string $base_ref = 'master') : array
    {
        return [
            'number' => $number,
            'title' => 'Update group my-group',
            'base' => [
                'ref' => $base_ref,
                'sha' => '123',
            ],
            'head' => [
                'ref' => $branch,
            ],
        ];
    }
}
