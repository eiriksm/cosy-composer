<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Exceptions\PullRequestNotOpenException;
use eiriksm\CosyComposer\Providers\NamedPrs;
use Violinist\Slug\Slug;

/**
 * Test that problems with closing PRs are logged and do not stop the run.
 *
 * This covers both closing PRs that are superseded by an existing PR for the
 * same package, and closing PRs for packages that are no longer outdated.
 *
 * psr/log has an existing, up to date PR (456), so the other PRs for psr/log
 * are closed as outdated. psr/cache is not in the lock file any more, so all
 * PRs for psr/cache are closed as no longer relevant.
 */
class ClosePrsErrorsTest extends ComposerUpdateIntegrationBase
{
    private const NOT_OPEN_PRS = [124, 790];

    private const FAILING_PRS = [125, 791];

    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.close.outdated';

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
            ->method('closePullRequestWithComment')
            ->willReturnCallback(function (Slug $slug, $pr_id, $comment) {
                $this->attemptedPrs[] = $pr_id;
                if (in_array($pr_id, self::NOT_OPEN_PRS, true)) {
                    throw new PullRequestNotOpenException('The PR is not open');
                }
                if (in_array($pr_id, self::FAILING_PRS, true)) {
                    throw new \RuntimeException('Could not close the PR');
                }
                $this->closedPrs[] = $pr_id;
            });
    }

    public function testCloseErrorsAreLogged() : void
    {
        $this->runtestExpectedOutput();
        self::assertNotEmpty($this->findMessage('No updates that have not already been pushed.', $this->cosy));

        // PRs 123 and 789 are against another base branch, so we should not
        // even try to close them.
        self::assertEqualsCanonicalizing([124, 125, 126, 790, 791, 792], $this->attemptedPrs);
        self::assertEqualsCanonicalizing([126, 792], $this->closedPrs);

        // Outdated PRs for psr/log.
        $this->assertOutputContainsMessage('Not closing PR 124, since it is no longer open', $this->cosy);
        $this->assertOutputContainsMessage("Caught an exception trying to close pr 125. The message was 'Could not close the PR'", $this->cosy);
        $this->assertOutputContainsMessage('Successfully closed PR 126', $this->cosy);

        // PRs for psr/cache, which is no longer in the lock file.
        $this->assertOutputContainsMessage('Not closing PR 790, since it is no longer open', $this->cosy);
        $this->assertOutputContainsMessage("Caught an exception trying to close pr 791. The message was 'Could not close the PR'", $this->cosy);
        $this->assertOutputContainsMessage('Successfully closed PR 792', $this->cosy);
    }

    protected function getPrsNamed() : NamedPrs
    {
        $named_prs = new NamedPrs();
        $psr_log_prs = [
            // The existing PR for the update we would make, which is up to
            // date. This makes us close the other PRs for psr/log.
            $this->createPr(456, 'psrlog100114', null, 'Update psr/log from 1.0.0 to 1.1.4'),
            $this->createPr(123, 'psrlog100113', 'notmaster'),
            $this->createPr(124, 'psrlog100112'),
            $this->createPr(125, 'psrlog100111'),
            $this->createPr(126, 'psrlog100110'),
        ];
        foreach ($psr_log_prs as $pr) {
            $named_prs->addFromCommit($this->createCommitMessage('psr/log'), $pr);
        }
        $psr_cache_prs = [
            $this->createPr(789, 'psrcache100101', 'notmaster'),
            $this->createPr(790, 'psrcache100102'),
            $this->createPr(791, 'psrcache100103'),
            $this->createPr(792, 'psrcache100104'),
        ];
        foreach ($psr_cache_prs as $pr) {
            $named_prs->addFromCommit($this->createCommitMessage('psr/cache'), $pr);
        }
        return $named_prs;
    }

    private function createCommitMessage(string $package) : string
    {
        return "test commit\n------\nupdate_data:\n  package: $package";
    }

    /**
     * @return array<string, mixed>
     */
    private function createPr(int $number, string $branch, ?string $base_ref = null, string $title = 'Test update') : array
    {
        $base = [
            'sha' => '123',
        ];
        if ($base_ref) {
            $base['ref'] = $base_ref;
        }
        return [
            'number' => $number,
            'title' => $title,
            'base' => $base,
            'head' => [
                'ref' => $branch,
            ],
        ];
    }
}
