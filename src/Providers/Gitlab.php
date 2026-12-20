<?php

namespace eiriksm\CosyComposer\Providers;

use eiriksm\CosyComposer\Exceptions\PullRequestNotOpenException;
use Gitlab\Client;
use Gitlab\ResultPager;
use Violinist\Slug\Slug;

class Gitlab extends AbstractProvider
{
    const MERGE_REQUEST_STATE_OPENED = 'opened';

    protected $client;

    public function __construct(Client $client)
    {
        $this->client = $client;
    }

    public function authenticate(string $user, ?string $token) : void
    {
        $this->client->authenticate($user, Client::AUTH_OAUTH_TOKEN);
    }

    public function authenticatePrivate(string $user, ?string $token) : void
    {
        $this->client->authenticate($user, Client::AUTH_OAUTH_TOKEN);
    }

    public function authenticatePersonalAccessToken($user, $token)
    {
        $this->client->authenticate($user, Client::AUTH_OAUTH_TOKEN);
    }

    public function repoIsPrivate(Slug $slug)
    {
        // Consider all gitlab things private, since we have the API key to do so anyway.
        return true;
    }

    protected function getRepoIdentifier(Slug $slug) : string
    {
        // GitLab identifies a project by the full path of its URL. We can not
        // rebuild that from the user name and repo of the slug, since a
        // project in a nested group (group/subgroup/repo) has more than two
        // parts. Guessing could mean a call for another project, so we refuse.
        if (!$slug->getUrl()) {
            throw new \InvalidArgumentException('A GitLab project can only be identified by a slug with a URL');
        }
        return self::getProjectId($slug->getUrl());
    }

    protected function getRepo(Slug $slug) : array
    {
        $project_id = $this->getRepoIdentifier($slug);
        return $this->wrapLookupInCache(
            $this->getRepoCacheKey(self::REPO_CACHE_KEY, $slug),
            fn () => $this->client->projects()->show($project_id)
        );
    }

    public function getDefaultBranch(Slug $slug)
    {
        return $this->getRepo($slug)['default_branch'];
    }

    protected function getBranches(Slug $slug) : array
    {
        $project_id = $this->getRepoIdentifier($slug);
        return $this->wrapLookupInCache(
            $this->getRepoCacheKey(self::BRANCHES_CACHE_KEY, $slug),
            function () use ($project_id) {
                $pager = new ResultPager($this->client);
                return $pager->fetchAll($this->client->repositories(), 'branches', [$project_id]);
            }
        );
    }

    public function getBranchesFlattened(Slug $slug)
    {
        $branches = $this->getBranches($slug);

        $branches_flattened = [];
        foreach ($branches as $branch) {
            $branches_flattened[] = $branch['name'];
        }
        return $branches_flattened;
    }

    public function getPrsNamed(Slug $slug) : NamedPrs
    {
        $pager = new ResultPager($this->client);
        $api = $this->client->mergeRequests();
        $method = 'all';
        $prs = $pager->fetchAll($api, $method, [self::getProjectId($slug->getUrl()), [
            'state' => 'opened',
        ]]);
        $prs_named = new NamedPrs();
        foreach ($prs as $pr) {
            if ($pr['state'] !== self::MERGE_REQUEST_STATE_OPENED) {
                continue;
            }
            // Now get the last commits for this branch.
            $commits = $this->client->repositories()->commits(self::getProjectId($slug->getUrl()), [
                'ref_name' => $pr['source_branch'],
            ]);
            $data = [
                'title' => $pr['title'],
                'body' => !empty($pr['description']) ? $pr['description'] : '',
                'html_url' => !empty($pr['web_url']) ? $pr['web_url'] : '',
                'number' => $pr["iid"],
                'base' => [
                    'sha' => !empty($commits[1]["id"]) ? $commits[1]["id"] : $pr['sha'],
                    'ref' => $pr["target_branch"],
                ],
                'user' => [
                    'login' => !empty($pr['author']['username']) ? $pr['author']['username'] : null,
                ],
                'head' => [
                    'ref' => $pr['source_branch'],
                ],
            ];
            $prs_named->addFromPrData($data);
            if (!empty($commits[0]["id"]) && !empty($commits[0]["message"])) {
                $prs_named->addFromCommit($commits[0]["message"], $data);
            }
        }
        return $prs_named;
    }

    public function getAuthenticatedUsername() : ?string
    {
        try {
            return $this->wrapLookupInCache(self::AUTHENTICATED_USERNAME_CACHE_KEY, function () {
                $user = $this->client->users()->me();
                return $user['username'] ?? null;
            });
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function getDefaultBase(Slug $slug, $default_branch)
    {
        $branches = $this->getBranches($slug);
        $default_base = null;
        foreach ($branches as $branch) {
            if ($branch['name'] == $default_branch) {
                $default_base = $branch['commit']['id'];
            }
        }
        return $default_base;
    }

    public function getDefaultBaseTimestamp(Slug $slug, string $default_branch) : ?string
    {
        $branches = $this->getBranches($slug);
        foreach ($branches as $branch) {
            if ($branch['name'] === $default_branch) {
                if (!empty($branch['commit']['committed_date'])) {
                    return $branch['commit']['committed_date'];
                }
            }
        }
        return null;
    }

    public function createFork($user, $repo, $fork_user)
    {
        throw new \Exception('Gitlab integration only support creating PRs as the authenticated user.');
    }

    public function closePullRequestWithComment(Slug $slug, $pr_id, $comment) : void
    {
        $project_id = self::getProjectId($slug->getUrl());
        // The merge request might have been merged or closed since we listed
        // it. GitLab silently ignores closing a merge request that is not open,
        // so we check the state first. We do not want a comment saying it was
        // superseded on a merge request that is not open.
        $mr = $this->client->mergeRequests()->show($project_id, $pr_id);
        $state = $mr['state'] ?? null;
        if ($state !== self::MERGE_REQUEST_STATE_OPENED) {
            throw new PullRequestNotOpenException(sprintf('Merge request %s is not open (state: %s)', $pr_id, $state ?? 'unknown'));
        }
        $this->client->mergeRequests()->update($project_id, $pr_id, [
            'state_event' => 'close',
        ]);
        $this->client->mergeRequests()->addNote($project_id, $pr_id, $comment);
    }

    public function deleteBranch(Slug $slug, string $branch_name) : bool
    {
        try {
            $this->client->repositories()->deleteBranch(self::getProjectId($slug->getUrl()), $branch_name);
        } catch (\Throwable $e) {
            if ((int) $e->getCode() !== 404) {
                return false;
            }
        }
        unset($this->cache['branches']);
        return true;
    }

    public function createPullRequest(Slug $slug, $params)
    {
        /** @var \Gitlab\Api\MergeRequests $mr */
        $mr = $this->client->mergeRequests();
        $data = $mr->create(self::getProjectId($slug->getUrl()), $params['head'], $params['base'], $params['title'], [
            'description' => $params['body'],
        ]);
        if (!empty($data['web_url'])) {
            $data['html_url'] = $data['web_url'];
        }
        if (!empty($data['iid'])) {
            $data['number'] = $data['iid'];
        }
        // Try to update with assignees.
        if (!empty($params['assignees'])) {
            $new_data = [
                'assignee_ids' => $params['assignees'],
            ];
            $mr->update(self::getProjectId($slug->getUrl()), $data["iid"], $new_data);
        }
        return $data;
    }

    public function updatePullRequest(Slug $slug, $id, $params)
    {

        $gitlab_params = [
            'source_branch' => $params['head'],
            'target_branch' => $params['base'],
            'title' => $params['title'],
            'assignee_ids' => $params['assignees'],
            'target_project_id' => null,
            'description' => $params['body'],
        ];
        return $this->client->mergeRequests()->update(self::getProjectId($slug->getUrl()), $id, $gitlab_params);
    }

    public static function getProjectId($url)
    {
        $url = parse_url($url);
        if (empty($url['path'])) {
            $url['path'] = '/';
        }
        return ltrim($url['path'], '/');
    }

    public function addLabels(array $pr_data, Slug $slug, array $labels): bool
    {
        $gitlab_params = [
            'labels' => implode(',', $labels),
        ];
        $id = $pr_data['number'];
        try {
            $data = $this->client->mergeRequests()->update(self::getProjectId($slug->getUrl()), $id, $gitlab_params);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function enableAutomerge(array $pr_data, Slug $slug, $merge_method = self::MERGE_METHOD_MERGE) : bool
    {
        if (empty($pr_data['number']) && !empty($pr_data["iid"])) {
            $pr_data['number'] = $pr_data["iid"];
        }
        if ($merge_method === self::MERGE_METHOD_REBASE) {
            // Not supported on gitlab.
            return false;
        }
        $data = [
            'merge_when_pipeline_succeeds' => true,
        ];
        if ($merge_method === self::MERGE_METHOD_SQUASH) {
            $data['squash'] = true;
        }
        $project_id = self::getProjectId($slug->getUrl());
        $retries = 0;
        $mr = $this->client->mergeRequests();
        while (true) {
            try {
                $result = $mr->merge($project_id, $pr_data["number"], $data);
                if (!empty($result["merge_when_pipeline_succeeds"])) {
                    return true;
                }
            } catch (\Throwable $e) {
            }
            $retries++;
            if ($retries > 20) {
                return false;
            }
            $this->waitBeforeRetry($retries);
        }
    }

    /**
     * Wait before the next attempt to enable automerge.
     *
     * @param int $attempt
     *   How many attempts have been made so far.
     */
    protected function waitBeforeRetry(int $attempt) : void
    {
        // Sleep for 40 ms with a linear backoff. Max sleep time will be 800
        // ms. We want to keep it under 1 second because as it says in the
        // PHP documentation:
        // "Note: Values larger than 1000000 (i.e. sleeping for more than a
        // second) may not be supported by the operating system. Use sleep()
        // instead."
        usleep($attempt * (1000 * 40));
    }
}
