<?php

namespace eiriksm\CosyComposer;

use eiriksm\CosyComposer\Providers\NamedPrs;
use Violinist\Slug\Slug;

interface ProviderInterface
{
    const MERGE_METHOD_MERGE = 'merge';
    const MERGE_METHOD_REBASE = 'rebase';
    const MERGE_METHOD_SQUASH = 'squash';

    /**
     * @param array<string, mixed> $pr_data
     *   The pull request, as returned by createPullRequest().
     * @param string[] $labels
     */
    public function addLabels(array $pr_data, Slug $slug, array $labels) : bool;

    /**
     * @param array<string, mixed> $pr_data
     *   The pull request, as returned by createPullRequest().
     */
    public function enableAutomerge(array $pr_data, Slug $slug, $merge_method = self::MERGE_METHOD_MERGE) : bool;

    public function authenticate(string $user, ?string $token) : void;

    public function authenticatePrivate(string $user, ?string $token) : void;

    /**
     * @return bool
     */
    public function repoIsPrivate(Slug $slug);

    /**
     * @return string|null
     */
    public function getDefaultBranch(Slug $slug);

    /**
     * @return string[]
     */
    public function getBranchesFlattened(Slug $slug);

    public function getPrsNamed(Slug $slug) : NamedPrs;

    /**
     * The username/identifier of the currently authenticated user, if it can be determined.
     */
    public function getAuthenticatedUsername() : ?string;

    public function getDefaultBase(Slug $slug, $default_branch);

    public function getDefaultBaseTimestamp(Slug $slug, string $default_branch) : ?string;

    /**
     * @return mixed
     */
    public function createFork($user, $repo, $fork_user);

    /**
     * Close a pull request, and then comment on it.
     *
     * Implementations must not comment unless the pull request was actually
     * closed by this call. A pull request that was merged or closed in the
     * meantime must be left alone, and this should throw instead.
     */
    public function closePullRequestWithComment(Slug $slug, $pr_id, $comment) : void;

    /**
     * Delete a branch. A branch that is already absent should be treated as successfully deleted.
     *
     * @return bool
     *   TRUE if the branch is gone, FALSE if it could not be deleted. Implementations should not throw.
     */
    public function deleteBranch(Slug $slug, string $branch_name) : bool;

    /**
     * @param Slug $slug
     * @param array<string, mixed> $params
     *   An array that consists of the following:
     *   - base (a base branch).
     *   - head (I think the branch name to pull in?)
     *   - title (PR title)
     *   - body (PR body)
     *   - assignees (an array of usernames (github) or user ids (gitlab). Gitlab only supports one assignee, so only
     *   the first element of the array will be used.
     *
     * @return mixed
     */
    public function createPullRequest(Slug $slug, $params);

    /**
     * @return mixed
     */
    public function updatePullRequest(Slug $slug, $id, $params);
}
