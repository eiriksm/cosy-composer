<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Exceptions\PullRequestNotOpenException;
use eiriksm\CosyComposer\Providers\NamedPrs;
use Violinist\Slug\Slug;

/**
 * Test errors when closing old PRs after a new PR is created.
 *
 * Scenario: PRs are open for older updates of psr/log, and an update run
 * creates a PR for 1.0.0 -> 1.1.4. One old PR is already closed, closing one
 * fails, and one is closed. We can also not find out who we are authenticated
 * as, so we can not skip PRs opened by others.
 */
class CloseOutdatedNewPrErrorsTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.close.outdated';
    /**
     * @var bool
     */
    protected $checkPrUrl = true;

    /**
     * @var int[]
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
            ->method('getAuthenticatedUsername')
            ->willThrowException(new \RuntimeException('Could not get the authenticated user'));
        $this->getMockProvider()
            ->method('closePullRequestWithComment')
            ->willReturnCallback(function (Slug $slug, $pr_id, $comment) {
                $this->attemptedPrs[] = $pr_id;
                if ($pr_id === 789) {
                    throw new PullRequestNotOpenException('The PR is not open');
                }
                if ($pr_id === 790) {
                    throw new \RuntimeException('Could not close the PR');
                }
                $this->closedPrs[] = $pr_id;
            });
    }

    public function testCloseErrorsAreLogged() : void
    {
        $this->runtestExpectedOutput();
        // The PRs are opened by someone, but since we do not know who we
        // are, none of them are skipped.
        self::assertEquals([789, 790, 791], $this->attemptedPrs);
        self::assertEquals([791], $this->closedPrs);
        $this->assertOutputContainsMessage('Not closing PR 789, since it is no longer open', $this->cosy);
        $this->assertOutputContainsMessage("Caught an exception trying to close pr 790. The message was 'Could not close the PR'", $this->cosy);
        $this->assertOutputContainsMessage('Successfully closed PR 791', $this->cosy);
    }

    protected function getPrsNamed() : NamedPrs
    {
        $named_prs = new NamedPrs();
        $fake_commit = 'test commit
------
update_data:
  package: psr/log';
        foreach ([789 => 'psrlog100101', 790 => 'psrlog100102', 791 => 'psrlog100103'] as $number => $branch) {
            $named_prs->addFromCommit($fake_commit, [
                'number' => $number,
                'title' => 'Update psr/log',
                'base' => [
                    'ref' => 'master',
                    'sha' => '123',
                ],
                'head' => [
                    'ref' => $branch,
                ],
                'user' => [
                    'login' => 'someone',
                ],
            ]);
        }
        return $named_prs;
    }
}
