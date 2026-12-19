<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\ProviderFactory;
use eiriksm\CosyComposer\Providers\Gitlab;
use Gitlab\Api\MergeRequests;
use Gitlab\Api\Projects;
use Gitlab\Api\Repositories;
use Gitlab\Client;
use Gitlab\Exception\RuntimeException;

/**
 * Test that the branches of a GitLab project are looked up for that project.
 *
 * GitLab identifies projects by the path of the URL, so CosyComposer must look
 * up the existing branches with a slug that has the URL. A slug built from just
 * the user name and repo must never end up as an api call for another project.
 */
class GitlabBranchesLookupTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'composer.close.outdated';

    public function testBranchesAreLookedUpForTheProject() : void
    {
        $project_ids_for_branches = [];
        $mock_repositories = $this->createMock(Repositories::class);
        $mock_repositories->method('branches')
            ->willReturnCallback(function ($project_id) use (&$project_ids_for_branches) {
                $project_ids_for_branches[] = $project_id;
                if ($project_id !== 'user/repo') {
                    // This is what the GitLab api does for a project that does
                    // not exist.
                    throw new RuntimeException('404 Project Not Found', 404);
                }
                return [
                    [
                        'name' => 'master',
                        'commit' => [
                            'id' => 'abababababab',
                            'committed_date' => '2026-01-01T00:00:00.000+00:00',
                        ],
                    ],
                ];
            });
        $mock_projects = $this->createMock(Projects::class);
        $mock_projects->method('show')
            ->with('user/repo')
            ->willReturn([
                'default_branch' => 'master',
            ]);
        $mock_merge_requests = $this->createMock(MergeRequests::class);
        $mock_merge_requests->method('all')
            ->willReturn([]);
        $mock_merge_requests->method('create')
            ->willReturn([
                'iid' => 456,
                'web_url' => $this->fakePrUrl,
            ]);
        $mock_client = $this->createMock(Client::class);
        $mock_client->method('repositories')
            ->willReturn($mock_repositories);
        $mock_client->method('projects')
            ->willReturn($mock_projects);
        $mock_client->method('mergeRequests')
            ->willReturn($mock_merge_requests);
        $mock_provider_factory = $this->createMock(ProviderFactory::class);
        $mock_provider_factory->method('createFromHost')
            ->willReturn(new Gitlab($mock_client));
        $this->cosy->setProviderFactory($mock_provider_factory);
        $this->cosy->setAuthentication('verysecret');
        $this->cosy->setUrl('https://gitlab.com/user/repo');

        $this->cosy->run();

        // The branches are looked up once, for the project. Every later lookup
        // of the branches for that project should be served from the cache.
        self::assertSame(
            ['user/repo'],
            $project_ids_for_branches,
            'Branches should be looked up exactly once, for the GitLab project'
        );
    }
}
