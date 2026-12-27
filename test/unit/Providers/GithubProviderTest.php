<?php

namespace eiriksm\CosyComposerTest\unit\Providers;

use eiriksm\CosyComposer\Exceptions\PullRequestNotOpenException;
use eiriksm\CosyComposer\Helpers;
use eiriksm\CosyComposer\ProviderInterface;
use eiriksm\CosyComposer\Providers\Github;
use Github\Api\CurrentUser;
use Github\Api\GraphQL;
use Github\Api\Issue;
use Github\Api\Issue\Comments;
use Github\Api\Issue\Labels;
use Github\Api\PullRequest;
use Github\Api\Repo;
use Github\Api\Repository\Commits;
use Github\Api\Repository\Forks;
use Github\AuthMethod;
use Github\Client;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Http\Message\ResponseInterface;
use Violinist\Slug\Slug;

class GithubProviderTest extends ProvidersTestBase
{
    /** @var list<string|null> */
    protected $authenticateArguments = [
        'testUser', null, AuthMethod::ACCESS_TOKEN,
    ];

    /** @var list<string|null> */
    protected $authenticatePrivateArguments = [
        'testUser', null, AuthMethod::ACCESS_TOKEN,
    ];

    public function testRepoIsPrivate()
    {
        $slug = Slug::createFromUrl('http://github.com/testUser/testRepo');
        $mock_repo_api = $this->createMock(Repo::class);
        $mock_repo_api->expects($this->once())
            ->method('show')
            ->with($slug->getUserName(), $slug->getUserRepo())
            ->willReturn([
                'private' => true,
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('api')
            ->with('repo')
            ->willReturn($mock_repo_api);
        $g = new Github($mock_client);
        $this->assertEquals(true, $g->repoIsPrivate($slug));
    }

    public function testRepoIsPublic()
    {
        $slug = Slug::createFromUrl('http://github.com/testUser/testRepo');
        $mock_repo_api = $this->createMock(Repo::class);
        $mock_repo_api->expects($this->once())
            ->method('show')
            ->with($slug->getUserName(), $slug->getUserRepo())
            ->willReturn([
                'private' => false,
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('api')
            ->with('repo')
            ->willReturn($mock_repo_api);
        $g = new Github($mock_client);
        $this->assertEquals(false, $g->repoIsPrivate($slug));
    }

    public function testDefaultBase()
    {
        $slug = Slug::createFromUrl('http://github.com/testUser/testRepo');
        $mock_repo_api = $this->createMock(Repo::class);
        $mock_repo_api->expects($this->once())
            ->method('branches')
            ->with($slug->getUserName(), $slug->getUserRepo())
            ->willReturn([
                [
                    'name' => 'master',
                    'commit' => [
                        'sha' => 'abcd',
                    ],
                ],
                [
                    'name' => 'develop',
                    'commit' => [
                        'sha' => '1234',
                    ],
                ],
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('api')
            ->with('repo')
            ->willReturn($mock_repo_api);
        $mock_response = $this->createMock(ResponseInterface::class);
        $mock_response->method('getHeader')
            ->willReturn([]);
        $mock_client->expects($this->once())
            ->method('getLastResponse')
            ->willReturn($mock_response);
        $g = new Github($mock_client);
        $this->assertEquals('abcd', $g->getDefaultBase($slug, 'master'));
    }

    public function testDefaultBaseTimestamp(): void
    {
        $slug = Slug::createFromUrl('http://github.com/testUser/testRepo');
        $mock_repo_api = $this->createMock(Repo::class);
        $mock_repo_api->expects($this->once())
            ->method('branches')
            ->with($slug->getUserName(), $slug->getUserRepo(), 'master')
            ->willReturn([
                'name' => 'master',
                'commit' => [
                    'sha' => 'abcd',
                    'commit' => [
                        'committer' => [
                            'date' => '2025-01-15T10:30:00Z',
                        ],
                    ],
                ],
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('api')
            ->with('repo')
            ->willReturn($mock_repo_api);
        $g = new Github($mock_client);
        $this->assertEquals('2025-01-15T10:30:00Z', $g->getDefaultBaseTimestamp($slug, 'master'));
    }

    public function testDefaultBaseTimestampReturnsNullOnMissingData(): void
    {
        $slug = Slug::createFromUrl('http://github.com/testUser/testRepo');
        $mock_repo_api = $this->createMock(Repo::class);
        $mock_repo_api->expects($this->once())
            ->method('branches')
            ->with($slug->getUserName(), $slug->getUserRepo(), 'master')
            ->willReturn([
                'name' => 'master',
                'commit' => [
                    'sha' => 'abcd',
                ],
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('api')
            ->with('repo')
            ->willReturn($mock_repo_api);
        $g = new Github($mock_client);
        $this->assertNull($g->getDefaultBaseTimestamp($slug, 'master'));
    }

    public function testDefaultBaseTimestampReturnsNullOnException(): void
    {
        $slug = Slug::createFromUrl('http://github.com/testUser/testRepo');
        $mock_repo_api = $this->createMock(Repo::class);
        $mock_repo_api->expects($this->once())
            ->method('branches')
            ->willThrowException(new \RuntimeException('Not found'));
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('api')
            ->with('repo')
            ->willReturn($mock_repo_api);
        $g = new Github($mock_client);
        $this->assertNull($g->getDefaultBaseTimestamp($slug, 'master'));
    }

    public function testCreateFork()
    {
        $user = 'testUser';
        $repo = 'testRepo';
        $fork_user = 'forkUser';
        $testresponse = 'testresponse';
        $mock_forks = $this->createMock(Forks::class);
        $mock_forks->expects($this->once())
            ->method('create')
            ->with($user, $repo, ['organization' => $fork_user])
            ->willReturn($testresponse);
        $mock_repo_api = $this->createMock(Repo::class);
        $mock_repo_api->expects($this->once())
            ->method('forks')
            ->willReturn($mock_forks);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('api')
            ->with('repo')
            ->willReturn($mock_repo_api);
        $g = new Github($mock_client);
        $this->assertEquals($testresponse, $g->createFork($user, $repo, $fork_user));
    }

    public function testCreatePR()
    {
        list($user, $repo, $params) = $this->getPrData();
        $slug = Slug::createFromUrl('http://github.com/' . $user . '/' . $repo);
        $testresponse = 'testresponse';
        $mock_pr_api = $this->createMock(PullRequest::class);
        $mock_pr_api->expects($this->once())
            ->method('create')
            ->with($user, $repo, $params)
            ->willReturn($testresponse);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('api')
            ->with('pull_request')
            ->willReturn($mock_pr_api);
        $g = new Github($mock_client);
        $this->assertEquals($testresponse, $g->createPullRequest($slug, $params));
    }

    public function testUpdatePR()
    {
        list($user, $repo, $params) = $this->getPrData();
        $id = 42;
        $slug = Slug::createFromUrl("http://github.com/$user/$repo");
        $testresponse = 'testresponse';
        $mock_pr_api = $this->createMock(PullRequest::class);
        $mock_pr_api->expects($this->once())
            ->method('update')
            ->with($user, $repo, $id, $params)
            ->willReturn($testresponse);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('api')
            ->with('pull_request')
            ->willReturn($mock_pr_api);
        $g = new Github($mock_client);
        $this->assertEquals($testresponse, $g->updatePullRequest($slug, $id, $params));
    }

    public function testClosePullRequestWithComment() : void
    {
        list($user, $repo) = $this->getPrData();
        $pr_id = 42;
        $slug = Slug::createFromUrl("http://github.com/$user/$repo");
        $calls = [];
        $mock_comments_api = $this->createMock(Comments::class);
        $mock_comments_api->expects($this->once())
            ->method('create')
            ->with($user, $repo, $pr_id, [
                'body' => 'comment',
            ])
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'comment';
                return [];
            });
        $mock_client = $this->getMockClient();
        $mock_issue_api = $this->createMock(Issue::class);
        $mock_issue_api->expects($this->once())
            ->method('comments')
            ->willReturn($mock_comments_api);
        $mock_pr_api = $this->createMock(PullRequest::class);
        $mock_pr_api->expects($this->once())
            ->method('show')
            ->with($user, $repo, $pr_id)
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'show';
                return [
                    'state' => 'open',
                    'merged' => false,
                ];
            });
        $mock_pr_api->expects($this->once())
            ->method('update')
            ->with($user, $repo, $pr_id, [
                'state' => 'closed',
            ])
            ->willReturnCallback(function () use (&$calls) {
                $calls[] = 'close';
                return [];
            });
        $mock_client->method('api')
            ->willReturnCallback(function ($api) use ($mock_issue_api, $mock_pr_api) {
                if ($api == 'issue') {
                    return $mock_issue_api;
                }
                if ($api == 'pull_request') {
                    return $mock_pr_api;
                }
                $this->fail("Unexpected api requested: $api");
            });
        $g = new Github($mock_client);
        $g->closePullRequestWithComment($slug, $pr_id, 'comment');
        $this->assertEquals(['show', 'close', 'comment'], $calls);
    }

    /**
     * A pull request that is no longer open is neither closed nor commented on.
     *
     * Closing it again would succeed on GitHub, so this is about the state check.
     *
     * @dataProvider notOpenPullRequestProvider
     *
     * @param array<string, mixed> $pr
     */
    public function testClosePullRequestWithCommentLeavesPullRequestThatIsNotOpen(array $pr) : void
    {
        list($user, $repo) = $this->getPrData();
        $pr_id = 42;
        $slug = Slug::createFromUrl("http://github.com/$user/$repo");
        $mock_pr_api = $this->createMock(PullRequest::class);
        $mock_pr_api->expects($this->once())
            ->method('show')
            ->with($user, $repo, $pr_id)
            ->willReturn($pr);
        $mock_pr_api->expects($this->never())
            ->method('update');
        $mock_client = $this->getMockClient();
        $mock_client->method('api')
            ->willReturnCallback(function ($api) use ($mock_pr_api) {
                if ($api == 'pull_request') {
                    return $mock_pr_api;
                }
                $this->fail("Unexpected api requested: $api");
            });
        $g = new Github($mock_client);
        $this->expectException(PullRequestNotOpenException::class);
        $g->closePullRequestWithComment($slug, $pr_id, 'comment');
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function notOpenPullRequestProvider() : array
    {
        return [
            'merged' => [
                [
                    'state' => 'closed',
                    'merged' => true,
                ],
            ],
            'closed' => [
                [
                    'state' => 'closed',
                    'merged' => false,
                ],
            ],
        ];
    }

    public function testGetAuthenticatedUsername(): void
    {
        $mock_current_user_api = $this->createMock(CurrentUser::class);
        $mock_current_user_api->expects($this->once())
            ->method('show')
            ->willReturn([
                'login' => 'violinist-bot',
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->once())
            ->method('api')
            ->with('current_user')
            ->willReturn($mock_current_user_api);
        $g = new Github($mock_client);
        $this->assertEquals('violinist-bot', $g->getAuthenticatedUsername());
        // A second call should be served from cache, not hit the api again.
        $this->assertEquals('violinist-bot', $g->getAuthenticatedUsername());
    }

    public function testGetAuthenticatedUsernameReturnsNullOnException(): void
    {
        $mock_client = $this->getMockClient();
        $mock_client->method('api')
            ->willThrowException(new \RuntimeException('API error'));
        $g = new Github($mock_client);
        $this->assertNull($g->getAuthenticatedUsername());
    }

    public function testAutomergeReturnsFalseOnException(): void
    {
        $slug = Slug::createFromUrl('http://github.com/testUser/testRepo');
        $mock_graphql = $this->createMock(GraphQL::class);
        $mock_graphql->method('execute')
            ->willThrowException(new \RuntimeException('API error'));
        $mock_client = $this->getMockClient();
        $mock_client->method('api')
            ->willReturn($mock_graphql);
        $g = new Github($mock_client);
        $result = $g->enableAutomerge([
            'node_id' => 12345,
            'number' => 12345,
        ], $slug);
        $this->assertFalse($result);
    }

    public function testAutomergeWithoutNodeId() : void
    {
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->never())
            ->method('api');
        $g = new Github($mock_client);
        $this->assertFalse($g->enableAutomerge([
            'number' => 42,
        ], Slug::createFromUrl('http://github.com/testUser/testRepo')));
    }

    /**
     * @dataProvider mergeMethodProvider
     */
    public function testAutomergeMergeMethod(string $merge_method, string $expected_api_merge_method) : void
    {
        $mock_graphql = $this->createMock(GraphQL::class);
        $mock_graphql->expects($this->once())
            ->method('execute')
            ->with($this->anything(), [
                'input' => [
                    'pullRequestId' => 'PR_node_id',
                    'mergeMethod' => $expected_api_merge_method,
                ],
            ])
            ->willReturn([
                'data' => [],
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->method('api')
            ->with('graphql')
            ->willReturn($mock_graphql);
        $g = new Github($mock_client);
        $this->assertTrue($g->enableAutomerge([
            'node_id' => 'PR_node_id',
            'number' => 42,
        ], Slug::createFromUrl('http://github.com/testUser/testRepo'), $merge_method));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function mergeMethodProvider() : array
    {
        return [
            'merge' => [ProviderInterface::MERGE_METHOD_MERGE, 'MERGE'],
            'rebase' => [ProviderInterface::MERGE_METHOD_REBASE, 'REBASE'],
            'squash' => [ProviderInterface::MERGE_METHOD_SQUASH, 'SQUASH'],
        ];
    }

    public function testAutomergeReturnsFalseOnErrors() : void
    {
        $mock_graphql = $this->createMock(GraphQL::class);
        $mock_graphql->method('execute')
            ->willReturn([
                'errors' => [
                    [
                        'message' => 'Pull request is in clean status',
                    ],
                ],
            ]);
        $mock_client = $this->getMockClient();
        $mock_client->method('api')
            ->willReturn($mock_graphql);
        $g = new Github($mock_client);
        $this->assertFalse($g->enableAutomerge([
            'node_id' => 'PR_node_id',
            'number' => 42,
        ], Slug::createFromUrl('http://github.com/testUser/testRepo')));
    }

    public function testAddLabels() : void
    {
        [$user, $repo] = $this->getPrData();
        $mock_labels_api = $this->createMock(Labels::class);
        $mock_labels_api->expects($this->once())
            ->method('add')
            ->with($user, $repo, 42, ['dependencies', 'security'])
            ->willReturn([
                [
                    'id' => 1,
                    'name' => 'dependencies',
                ],
                [
                    'id' => 2,
                    'name' => 'security',
                ],
            ]);
        $g = new Github($this->getMockClientWithLabelsApi($mock_labels_api));
        $this->assertTrue($g->addLabels([
            'number' => 42,
        ], Slug::createFromUrl("http://github.com/$user/$repo"), ['dependencies', 'security']));
    }

    public function testAddLabelsWithoutPrNumber() : void
    {
        $mock_client = $this->getMockClient();
        $mock_client->expects($this->never())
            ->method('__call');
        $g = new Github($mock_client);
        $this->assertFalse($g->addLabels([], Slug::createFromUrl('http://github.com/testUser/testRepo'), ['dependencies']));
    }

    public function testAddLabelsWithoutLabelsInResponse() : void
    {
        $mock_labels_api = $this->createMock(Labels::class);
        $mock_labels_api->method('add')
            ->willReturn([]);
        $g = new Github($this->getMockClientWithLabelsApi($mock_labels_api));
        $this->assertFalse($g->addLabels([
            'number' => 42,
        ], Slug::createFromUrl('http://github.com/testUser/testRepo'), ['dependencies']));
    }

    public function testAddLabelsReturnsFalseOnException() : void
    {
        $mock_labels_api = $this->createMock(Labels::class);
        $mock_labels_api->method('add')
            ->willThrowException(new \RuntimeException('API error'));
        $g = new Github($this->getMockClientWithLabelsApi($mock_labels_api));
        $this->assertFalse($g->addLabels([
            'number' => 42,
        ], Slug::createFromUrl('http://github.com/testUser/testRepo'), ['dependencies']));
    }

    public function testPrsNamedReadsPackageFromCommitMessage() : void
    {
        [$user, $repo] = $this->getPrData();
        $pr = [
            'number' => 42,
            'title' => 'Update psr/log from 1.0.0 to 1.1.4',
            'head' => [
                'ref' => 'psrlog100114',
                'sha' => 'abc123',
            ],
        ];
        $mock_prs_api = $this->createMock(PullRequest::class);
        $mock_prs_api->method('all')
            ->willReturn([$pr]);
        $mock_commits_api = $this->createMock(Commits::class);
        $mock_commits_api->expects($this->once())
            ->method('show')
            ->with($user, $repo, 'abc123')
            ->willReturn([
                'commit' => [
                    'message' => sprintf("Update psr/log\n%s\nupdate_data:\n  package: psr/log", Helpers::getCommitMessageSeparator()),
                ],
            ]);
        $mock_repo_api = $this->createMock(Repo::class);
        $mock_repo_api->method('commits')
            ->willReturn($mock_commits_api);
        $mock_client = $this->getMockClient();
        $mock_client->method('api')
            ->willReturnCallback(function ($api) use ($mock_prs_api, $mock_repo_api) {
                if ($api === 'pr') {
                    return $mock_prs_api;
                }
                if ($api === 'repo') {
                    return $mock_repo_api;
                }
                $this->fail("Unexpected api requested: $api");
            });
        $this->configureLastResponse($mock_client);
        $g = new Github($mock_client);
        $prs_named = $g->getPrsNamed(Slug::createFromUrl("http://github.com/$user/$repo"));
        $this->assertEquals([$pr], $prs_named->getPrsFromPackage('psr/log'));
    }

    public function testCreatePullRequestWithAssignees() : void
    {
        [$user, $repo] = $this->getPrData();
        $params = [
            'title' => 'Update psr/log',
            'assignees' => ['someone'],
        ];
        $mock_pr_api = $this->createMock(PullRequest::class);
        $mock_pr_api->method('create')
            ->willReturn([
                'number' => 42,
            ]);
        $mock_issue_api = $this->createMock(Issue::class);
        $mock_issue_api->expects($this->once())
            ->method('update')
            ->with($user, $repo, 42, [
                'assignees' => ['someone'],
            ]);
        $g = new Github($this->getMockClientWithPrAndIssueApi($mock_pr_api, $mock_issue_api));
        $this->assertEquals([
            'number' => 42,
        ], $g->createPullRequest(Slug::createFromUrl("http://github.com/$user/$repo"), $params));
    }

    public function testCreatePullRequestIgnoresAssigneeErrors() : void
    {
        [$user, $repo] = $this->getPrData();
        $mock_pr_api = $this->createMock(PullRequest::class);
        $mock_pr_api->method('create')
            ->willReturn([
                'number' => 42,
            ]);
        $mock_issue_api = $this->createMock(Issue::class);
        $mock_issue_api->method('update')
            ->willThrowException(new \RuntimeException('Could not assign'));
        $g = new Github($this->getMockClientWithPrAndIssueApi($mock_pr_api, $mock_issue_api));
        // The pull request is still created, even if the assignees could not
        // be added.
        $this->assertEquals([
            'number' => 42,
        ], $g->createPullRequest(Slug::createFromUrl("http://github.com/$user/$repo"), [
            'title' => 'Update psr/log',
            'assignees' => ['someone'],
        ]));
    }

    /**
     * @return Client&MockObject
     */
    private function getMockClientWithLabelsApi(MockObject $labels_api) : MockObject
    {
        $mock_issue_api = $this->createMock(Issue::class);
        $mock_issue_api->method('labels')
            ->willReturn($labels_api);
        $mock_client = $this->getMockClient();
        // issue() is a magic method on the client, so it goes through __call().
        $mock_client->method('__call')
            ->with('issue')
            ->willReturn($mock_issue_api);
        return $mock_client;
    }

    /**
     * @return Client&MockObject
     */
    private function getMockClientWithPrAndIssueApi(MockObject $pr_api, MockObject $issue_api) : MockObject
    {
        $mock_client = $this->getMockClient();
        $mock_client->method('api')
            ->willReturnCallback(function ($api) use ($pr_api, $issue_api) {
                if ($api === 'pull_request') {
                    return $pr_api;
                }
                if ($api === 'issues') {
                    return $issue_api;
                }
                $this->fail("Unexpected api requested: $api");
            });
        return $mock_client;
    }

    public function getProvider(object $client) : ProviderInterface
    {
        return new Github($client);
    }

    public function getMockClient()
    {
        return $this->createMock(Client::class);
    }
}
