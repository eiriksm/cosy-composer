<?php

namespace eiriksm\CosyComposerTest\unit\Providers;

use eiriksm\CosyComposer\Exceptions\PullRequestNotOpenException;
use eiriksm\CosyComposer\Helpers;
use eiriksm\CosyComposer\ProviderInterface;
use eiriksm\CosyComposer\Providers\Gitlab;
use Gitlab\Api\MergeRequests;
use Gitlab\Api\Projects;
use Gitlab\Api\Repositories;
use Gitlab\Api\Users;
use Gitlab\Client;
use PHPUnit\Framework\MockObject\MockObject;
use Violinist\Slug\Slug;

class GitlabProviderTest extends ProvidersTestBase
{
    /** @var list<string|null> */
    protected $authenticateArguments = [
        'testUser',
        Client::AUTH_OAUTH_TOKEN,
    ];

    /** @var list<string|null> */
    protected $authenticatePrivateArguments = [
        'testUser',
        Client::AUTH_OAUTH_TOKEN,
    ];

    public function testRepoIsPrivate()
    {
        $slug = Slug::createFromUrl('http://gitlab.com/testUser/testRepo');
        $client = $this->getMockClient();
        $provider = $this->getProvider($client);
        $this->assertEquals(true, $provider->repoIsPrivate($slug));
    }

    /**
     * A slug without a URL is refused, and never ends up as an api call.
     *
     * GitLab identifies a project by the full path of its URL. The user name
     * and repo of the slug are not enough for a project in a nested group, so
     * guessing could mean a call for another project.
     */
    public function testBranchesForSlugWithoutUrl() : void
    {
        $slug = new Slug();
        $slug->setUserName('testUser');
        $slug->setUserRepo('testRepo');
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->never())
            ->method('repositories');
        $provider = $this->getProvider($mock_client);
        $this->expectException(\InvalidArgumentException::class);
        $provider->getBranchesFlattened($slug);
    }

    /**
     * A project in a nested group is looked up by the full path of its URL.
     */
    public function testBranchesForNestedGroup() : void
    {
        $slug = Slug::createFromUrl('https://gitlab.com/group/subgroup/repo');
        $mock_branches_api = $this->createMock(Repositories::class);
        $mock_branches_api->expects($this->once())
            ->method('branches')
            ->with('group/subgroup/repo')
            ->willReturn([
                [
                    'name' => 'master',
                ],
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('repositories')
            ->willReturn($mock_branches_api);
        $provider = $this->getProvider($mock_client);
        $this->assertEquals(['master'], $provider->getBranchesFlattened($slug));
    }

    /**
     * Automerge gives up after 20 attempts, waiting a little longer each time.
     */
    public function testAutomergeGivesUpAfterTwentyAttempts() : void
    {
        $mock_mrs = $this->createMock(MergeRequests::class);
        $mock_mrs->expects($this->exactly(21))
            ->method('merge')
            ->willThrowException(new \RuntimeException('The pipeline is not created yet'));
        $mock_client = $this->getMockClient();
        $mock_client->method('mergeRequests')
            ->willReturn($mock_mrs);
        $waits = [];
        // Replace the wait, so the test does not have to sleep.
        $provider = $this->getMockBuilder(Gitlab::class)
            ->setConstructorArgs([$mock_client])
            ->onlyMethods(['waitBeforeRetry'])
            ->getMock();
        $provider->method('waitBeforeRetry')
            ->willReturnCallback(function (int $attempt) use (&$waits) {
                $waits[] = $attempt;
            });
        $this->assertFalse($provider->enableAutomerge([
            'number' => 42,
        ], Slug::createFromUrl('http://gitlab.com/testUser/testRepo')));
        $this->assertEquals(range(1, 20), $waits);
    }

    /**
     * The wait is 40 ms for each attempt so far.
     */
    public function testWaitBeforeRetry() : void
    {
        $provider = new Gitlab($this->getMockClient());
        $method = new \ReflectionMethod($provider, 'waitBeforeRetry');
        $method->setAccessible(true);
        $start = microtime(true);
        $method->invoke($provider, 2);
        $this->assertGreaterThanOrEqual(0.08, microtime(true) - $start);
    }

    public function testGetAuthenticatedUsername(): void
    {
        $mock_users_api = $this->createMock(Users::class);
        $mock_users_api->expects($this->once())
            ->method('me')
            ->willReturn([
                'username' => 'violinist-bot',
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('users')
            ->willReturn($mock_users_api);
        $g = new Gitlab($mock_client);
        $this->assertEquals('violinist-bot', $g->getAuthenticatedUsername());
        // A second call should be served from cache, not hit the api again.
        $this->assertEquals('violinist-bot', $g->getAuthenticatedUsername());
    }

    public function testGetAuthenticatedUsernameReturnsNullOnException(): void
    {
        $mock_client = $this->getMockClient();
        $mock_client->method('users')
            ->willThrowException(new \RuntimeException('API error'));
        $g = new Gitlab($mock_client);
        $this->assertNull($g->getAuthenticatedUsername());
    }

    public function testDefaultBaseTimestamp(): void
    {
        $slug = Slug::createFromUrl('http://gitlab.com/testUser/testRepo');
        $mock_repo_api = $this->createMock(Repositories::class);
        $mock_repo_api->expects($this->once())
            ->method('branches')
            ->with('testUser/testRepo')
            ->willReturn([
                [
                    'name' => 'main',
                    'commit' => [
                        'id' => 'abcd',
                        'committed_date' => '2025-01-15T10:30:00.000+00:00',
                    ],
                ],
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('repositories')
            ->willReturn($mock_repo_api);
        $mock_response = $this->createMock(\Psr\Http\Message\ResponseInterface::class);
        $mock_response->method('getHeader')
            ->willReturn([]);
        $provider = new Gitlab($mock_client);
        $this->assertEquals('2025-01-15T10:30:00.000+00:00', $provider->getDefaultBaseTimestamp($slug, 'main'));
    }

    public function testDefaultBase() : void
    {
        $slug = Slug::createFromUrl('http://gitlab.com/testUser/testRepo');
        $my_dummy_default_sha = 'codeba5e';
        $mock_repo_api = $this->createMock(Repositories::class);
        $mock_repo_api->expects($this->once())
            ->method('branches')
            ->with('testUser/testRepo')
            ->willReturn([
                [
                    'name' => 'main',
                    'commit' => [
                        'id' => $my_dummy_default_sha,
                        'committed_date' => '2025-01-15T10:30:00.000+00:00',
                    ],
                ],
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('repositories')
            ->willReturn($mock_repo_api);
        $mock_response = $this->createMock(\Psr\Http\Message\ResponseInterface::class);
        $mock_response->method('getHeader')
            ->willReturn([]);
        $provider = new Gitlab($mock_client);
        $this->assertEquals($my_dummy_default_sha, $provider->getDefaultBase($slug, 'main'));
    }

    /**
     * The state is checked, then the merge request is closed, then commented on.
     */
    public function testClosePullRequestWithComment() : void
    {
        $slug = Slug::createFromUrl('http://gitlab.com/testUser/testRepo');
        $calls = [];
        $mock_mrs = $this->createMock(MergeRequests::class);
        $mock_mrs->expects($this->once())
            ->method('show')
            ->with('testUser/testRepo', 42)
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'show';
                return [
                    'state' => Gitlab::MERGE_REQUEST_STATE_OPENED,
                ];
            });
        $mock_mrs->expects($this->once())
            ->method('update')
            ->with('testUser/testRepo', 42, [
                'state_event' => 'close',
            ])
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'close';
                return [];
            });
        $mock_mrs->expects($this->once())
            ->method('addNote')
            ->with('testUser/testRepo', 42, 'comment')
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'comment';
                return [];
            });
        $mock_client = $this->getMockClient();
        $mock_client->method('mergeRequests')
            ->willReturn($mock_mrs);
        $provider = new Gitlab($mock_client);
        $provider->closePullRequestWithComment($slug, 42, 'comment');
        $this->assertEquals(['show', 'close', 'comment'], $calls);
    }

    /**
     * A merge request that is no longer open is neither closed nor commented on.
     *
     * GitLab silently ignores closing it again, so this is about the state check.
     *
     * @dataProvider notOpenMergeRequestStateProvider
     */
    public function testClosePullRequestWithCommentLeavesMergeRequestThatIsNotOpen(string $state) : void
    {
        $slug = Slug::createFromUrl('http://gitlab.com/testUser/testRepo');
        $mock_mrs = $this->createMock(MergeRequests::class);
        $mock_mrs->expects($this->once())
            ->method('show')
            ->with('testUser/testRepo', 42)
            ->willReturn([
                'state' => $state,
            ]);
        $mock_mrs->expects($this->never())
            ->method('update');
        $mock_mrs->expects($this->never())
            ->method('addNote');
        $mock_client = $this->getMockClient();
        $mock_client->method('mergeRequests')
            ->willReturn($mock_mrs);
        $provider = new Gitlab($mock_client);
        $this->expectException(PullRequestNotOpenException::class);
        $provider->closePullRequestWithComment($slug, 42, 'comment');
    }

    /**
     * @return array<string, array{string}>
     */
    public static function notOpenMergeRequestStateProvider() : array
    {
        return [
            'merged' => ['merged'],
            'closed' => ['closed'],
            'locked' => ['locked'],
        ];
    }

    public function testDefaultBaseTimestampReturnsNullForMissingBranch(): void
    {
        $slug = Slug::createFromUrl('http://gitlab.com/testUser/testRepo');
        $mock_repo_api = $this->createMock(Repositories::class);
        $mock_repo_api->expects($this->once())
            ->method('branches')
            ->with('testUser/testRepo')
            ->willReturn([
                [
                    'name' => 'other',
                    'commit' => [
                        'id' => 'abcd',
                        'committed_date' => '2025-01-15T10:30:00.000+00:00',
                    ],
                ],
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('repositories')
            ->willReturn($mock_repo_api);
        $mock_response = $this->createMock(\Psr\Http\Message\ResponseInterface::class);
        $mock_response->method('getHeader')
            ->willReturn([]);
        $provider = new Gitlab($mock_client);
        $this->assertNull($provider->getDefaultBaseTimestamp($slug, 'main'));
    }

    public function testAuthenticatePersonalAccessToken() : void
    {
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('authenticate')
            ->with('user-token', Client::AUTH_OAUTH_TOKEN);
        $provider = $this->getGitlabProvider($mock_client);
        $provider->authenticatePersonalAccessToken('user-token', null);
    }

    public function testPrsNamedSkipsClosedMergeRequestsAndReadsPackageFromCommit() : void
    {
        $slug = Slug::createFromUrl('http://gitlab.com/testUser/testRepo');
        $mock_mrs = $this->createMock(MergeRequests::class);
        $mock_mrs->method('all')
            ->willReturn([
                [
                    'state' => Gitlab::MERGE_REQUEST_STATE_OPENED,
                    'source_branch' => 'psrlog100114',
                    'target_branch' => 'master',
                    'title' => 'Update psr/log from 1.0.0 to 1.1.4',
                    'iid' => 1,
                    'sha' => 'mr-sha',
                ],
                [
                    'state' => 'merged',
                    'source_branch' => 'psrlog100113',
                    'target_branch' => 'master',
                    'title' => 'Update psr/log from 1.0.0 to 1.1.3',
                    'iid' => 2,
                    'sha' => 'other-sha',
                ],
            ]);
        $mock_repositories = $this->createMock(Repositories::class);
        $mock_repositories->expects($this->once())
            ->method('commits')
            ->with('testUser/testRepo', [
                'ref_name' => 'psrlog100114',
            ])
            ->willReturn([
                [
                    'id' => 'update-commit',
                    'message' => sprintf("Update psr/log\n%s\nupdate_data:\n  package: psr/log", Helpers::getCommitMessageSeparator()),
                ],
                [
                    'id' => 'base-commit',
                ],
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->method('mergeRequests')
            ->willReturn($mock_mrs);
        $mock_client->method('repositories')
            ->willReturn($mock_repositories);
        $prs_named = $this->getGitlabProvider($mock_client)->getPrsNamed($slug);
        // The merged one is skipped.
        $this->assertEquals(['psrlog100114'], array_keys($prs_named->getAllPrsNamed()));
        $prs_for_package = $prs_named->getPrsFromPackage('psr/log');
        $this->assertCount(1, $prs_for_package);
        $this->assertEquals(1, $prs_for_package[0]['number']);
        $this->assertEquals('base-commit', $prs_for_package[0]['base']['sha']);
    }

    public function testCreateForkIsNotSupported() : void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Gitlab integration only support creating PRs as the authenticated user.');
        $this->getGitlabProvider($this->getMockClient())->createFork('testUser', 'testRepo', 'forkUser');
    }

    /**
     * @dataProvider assigneesProvider
     *
     * @param int[] $assignees
     */
    public function testCreatePullRequest(array $assignees, int $expected_updates) : void
    {
        $slug = Slug::createFromUrl('http://gitlab.com/testUser/testRepo');
        $mock_mrs = $this->createMock(MergeRequests::class);
        $mock_mrs->expects($this->once())
            ->method('create')
            ->with('testUser/testRepo', 'psrlog100114', 'master', 'Update psr/log', [
                'description' => 'The body',
            ])
            ->willReturn([
                'iid' => 42,
                'web_url' => 'https://gitlab.com/testUser/testRepo/-/merge_requests/42',
            ]);
        $mock_mrs->expects($this->exactly($expected_updates))
            ->method('update')
            ->with('testUser/testRepo', 42, [
                'assignee_ids' => $assignees,
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->method('mergeRequests')
            ->willReturn($mock_mrs);
        $data = $this->getGitlabProvider($mock_client)->createPullRequest($slug, [
            'head' => 'psrlog100114',
            'base' => 'master',
            'title' => 'Update psr/log',
            'body' => 'The body',
            'assignees' => $assignees,
        ]);
        // The GitLab names are also set with the names we use for GitHub.
        $this->assertEquals(42, $data['number']);
        $this->assertEquals('https://gitlab.com/testUser/testRepo/-/merge_requests/42', $data['html_url']);
    }

    /**
     * @return array<string, array{int[], int}>
     */
    public static function assigneesProvider() : array
    {
        return [
            'without assignees' => [[], 0],
            'with assignees' => [[7], 1],
        ];
    }

    /**
     * @dataProvider projectIdProvider
     */
    public function testGetProjectId(string $url, string $expected) : void
    {
        $this->assertEquals($expected, Gitlab::getProjectId($url));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function projectIdProvider() : array
    {
        return [
            'with path' => ['https://gitlab.com/testUser/testRepo', 'testUser/testRepo'],
            'without path' => ['https://gitlab.com', ''],
        ];
    }

    public function testAddLabels() : void
    {
        $mock_mrs = $this->createMock(MergeRequests::class);
        $mock_mrs->expects($this->once())
            ->method('update')
            ->with('testUser/testRepo', 42, [
                'labels' => 'dependencies,security',
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->method('mergeRequests')
            ->willReturn($mock_mrs);
        $this->assertTrue($this->getGitlabProvider($mock_client)->addLabels([
            'number' => 42,
        ], Slug::createFromUrl('http://gitlab.com/testUser/testRepo'), ['dependencies', 'security']));
    }

    public function testAddLabelsReturnsFalseOnException() : void
    {
        $mock_mrs = $this->createMock(MergeRequests::class);
        $mock_mrs->method('update')
            ->willThrowException(new \RuntimeException('API error'));
        $mock_client = $this->getMockClient();
        $mock_client->method('mergeRequests')
            ->willReturn($mock_mrs);
        $this->assertFalse($this->getGitlabProvider($mock_client)->addLabels([
            'number' => 42,
        ], Slug::createFromUrl('http://gitlab.com/testUser/testRepo'), ['dependencies']));
    }

    /**
     * @dataProvider automergeMethodProvider
     *
     * @param array<string, bool> $expected_data
     */
    public function testAutomergeMergeMethod(string $merge_method, array $expected_data) : void
    {
        $mock_mrs = $this->createMock(MergeRequests::class);
        $mock_mrs->expects($this->once())
            ->method('merge')
            ->with('testUser/testRepo', 42, $expected_data)
            ->willReturn([
                'merge_when_pipeline_succeeds' => true,
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->method('mergeRequests')
            ->willReturn($mock_mrs);
        $this->assertTrue($this->getGitlabProvider($mock_client)->enableAutomerge([
            'number' => 42,
        ], Slug::createFromUrl('http://gitlab.com/testUser/testRepo'), $merge_method));
    }

    /**
     * @return array<string, array{string, array<string, bool>}>
     */
    public static function automergeMethodProvider() : array
    {
        return [
            'merge' => [
                ProviderInterface::MERGE_METHOD_MERGE,
                [
                    'merge_when_pipeline_succeeds' => true,
                ],
            ],
            'squash' => [
                ProviderInterface::MERGE_METHOD_SQUASH,
                [
                    'merge_when_pipeline_succeeds' => true,
                    'squash' => true,
                ],
            ],
        ];
    }

    public function testAutomergeRebaseIsNotSupported() : void
    {
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->never())
            ->method('mergeRequests');
        $this->assertFalse($this->getGitlabProvider($mock_client)->enableAutomerge([
            'number' => 42,
        ], Slug::createFromUrl('http://gitlab.com/testUser/testRepo'), ProviderInterface::MERGE_METHOD_REBASE));
    }

    public function testAutomergeUsesIidWhenNumberIsMissing() : void
    {
        $mock_mrs = $this->createMock(MergeRequests::class);
        $mock_mrs->expects($this->once())
            ->method('merge')
            ->with('testUser/testRepo', 42)
            ->willReturn([
                'merge_when_pipeline_succeeds' => true,
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->method('mergeRequests')
            ->willReturn($mock_mrs);
        $this->assertTrue($this->getGitlabProvider($mock_client)->enableAutomerge([
            'iid' => 42,
        ], Slug::createFromUrl('http://gitlab.com/testUser/testRepo')));
    }

    public function testAutomergeRetriesWhenMergeFails() : void
    {
        $attempts = 0;
        $mock_mrs = $this->createMock(MergeRequests::class);
        $mock_mrs->expects($this->exactly(2))
            ->method('merge')
            ->willReturnCallback(function () use (&$attempts) {
                $attempts++;
                if ($attempts === 1) {
                    throw new \RuntimeException('The pipeline is not created yet');
                }
                return [
                    'merge_when_pipeline_succeeds' => true,
                ];
            });
        $mock_client = $this->getMockClient();
        $mock_client->method('mergeRequests')
            ->willReturn($mock_mrs);
        $this->assertTrue($this->getGitlabProvider($mock_client)->enableAutomerge([
            'number' => 42,
        ], Slug::createFromUrl('http://gitlab.com/testUser/testRepo')));
    }

    /**
     * The provider to test, which is SelfHostedGitlab in SelfHostedGitlabTest.
     */
    private function getGitlabProvider(object $client) : Gitlab
    {
        $provider = $this->getProvider($client);
        self::assertInstanceOf(Gitlab::class, $provider);
        return $provider;
    }

    public function getProvider(object $client) : ProviderInterface
    {
        return new Gitlab($client);
    }

    public function getMockClient()
    {
        return $this->createMock(Client::class);
    }

    protected function getRepoClassName($context)
    {
        if ($context === 'branches') {
            return Repositories::class;
        }
        return Projects::class;
    }

    protected function getPrClassName()
    {
        return MergeRequests::class;
    }

    protected function getPrApiMethod()
    {
        return 'mr';
    }

    protected function configureShowClient(MockObject $client, MockObject $show_api, string $user, string $repo) : void
    {
        $client->expects($this->once())
            ->method('projects')
            ->willReturn($show_api);
    }

    /** @return list<string> */
    protected function getShowArguments(string $user, string $repo) : array
    {
        return ["$user/$repo"];
    }

    protected function configureBranchesClient(
        MockObject $client,
        MockObject $branches_api,
        string $user,
        string $repo
    ) : void {
        $client->expects($this->once())
            ->method('repositories')
            ->willReturn($branches_api);
    }

    /** @return list<string> */
    protected function getBranchesArguments(string $user, string $repo) : array
    {
        return ["$user/$repo"];
    }

    protected function configureLastResponse(MockObject $client) : void
    {
        // Gitlab paginates through its own response history, so there is no last
        // response on the client to stub.
    }

    protected function configureAutomergeClient(MockObject $client) : void
    {
        $mock_merge_requests = $this->createMock(MergeRequests::class);
        $mock_merge_requests->method('merge')
            ->willReturn([
                'merge_when_pipeline_succeeds' => true,
            ]);
        $client->method('mergeRequests')
            ->willReturn($mock_merge_requests);
    }

    protected function configurePrsClient(MockObject $client, MockObject $prs_api, string $user, string $repo) : void
    {
        $client->method('mergeRequests')
            ->willReturn($prs_api);
        $client->method('repositories')
            ->willReturn($this->createMock(Repositories::class));
    }

    /** @return list<string> */
    protected function getPrsArguments(string $user, string $repo) : array
    {
        return ["$user/$repo"];
    }
}
