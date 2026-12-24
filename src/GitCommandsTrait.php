<?php

namespace eiriksm\CosyComposer;

use eiriksm\CosyComposer\Exceptions\GitPushException;
use eiriksm\ViolinistMessages\UpdateListItem;
use Symfony\Component\Yaml\Yaml;
use Violinist\CommitMessageCreator\Constant\Type;
use Violinist\CommitMessageCreator\Creator;
use Violinist\Config\Config;

trait GitCommandsTrait
{
    /**
     * @var string
     */
    protected $commitMessage;

    protected function switchBranch($branch_name, $clean = true) : void
    {
        $this->log('Checking out new branch: ' . $branch_name);
        $result = $this->execCommand(['git', 'checkout', '-b', $branch_name], false);
        if ($result) {
            $this->log($this->getLastStdErr());
            throw new \Exception(sprintf('There was an error checking out branch %s. Exit code was %d', $branch_name, $result));
        }
        if ($clean) {
            // Make sure we do not have any uncommitted changes.
            $this->execCommand(['git', 'checkout', '.'], false);
        }
    }

    protected function cleanRepoForCommit() : void
    {
        // Clean up the composer.lock file if it was not part of the repo.
        $this->execCommand(['git', 'clean', '-f', 'composer.*']);
    }

    /**
     * @param UpdateListItem|UpdateListItem[]|null $item
     * @param \DateTimeImmutable|null $open_since
     *   When the package got the first of the update requests this one
     *   replaces, if any are still open.
     */
    protected function commitFiles($msg, $item = null, string $updateType = 'unknown', ?\DateTimeImmutable $open_since = null) : void
    {
        $command = array_filter([
            'git', "commit",
            'composer.json',
            $this->getlockFileContents() ? 'composer.lock' : '',
            '-m',
            $msg,
        ]);
        $metadata = $this->getCommitMetadata($item, $updateType, $open_since);
        if (!empty($metadata)) {
            $command[] = '-m';
            $command[] = sprintf("%s\n%s", Helpers::getCommitMessageSeparator(), Yaml::dump($metadata));
        }
        if ($this->execCommand($command, false, 120)) {
            $this->log($this->getLastStdOut());
            $this->log($this->getLastStdErr());
            $this->execCommand(['git', 'checkout', '.']);
            throw new \Exception('Error committing the composer files. They are probably not changed.');
        }
        $this->commitMessage = $msg;
    }

    /**
     * @param UpdateListItem|UpdateListItem[]|null $item
     * @return array<string, mixed>
     */
    protected function getCommitMetadata($item, string $updateType, ?\DateTimeImmutable $open_since = null) : array
    {
        $metadata = [
            'violinist_metadata' => [
                'source' => 'violinist',
                'type' => $updateType,
            ],
        ];
        if ($open_since) {
            $metadata['violinist_metadata']['open_since'] = $open_since->format(\DateTimeInterface::ATOM);
        }
        if ($item instanceof UpdateListItem) {
            $metadata['update_data'] = [
                'package' => $item->getPackageName(),
                'from' => $item->getOldVersion(),
                'to' => $item->getNewVersion(),
            ];
        } elseif (is_array($item)) {
            $metadata['update_data'] = array_map(function (UpdateListItem $update) {
                return [
                    'package' => $update->getPackageName(),
                    'from' => $update->getOldVersion(),
                    'to' => $update->getNewVersion(),
                ];
            }, $item);
        }
        return $metadata;
    }

    protected function getCommitCreator(Config $config) : Creator
    {
        $creator = new Creator();
        $type = Type::NONE;
        $creator->setType($type);
        try {
            $creator->setType($config->getCommitMessageConvention());
        } catch (\InvalidArgumentException $e) {
            // Fall back to using none.
        }
        return $creator;
    }

    protected function commitFilesForPackage(UpdateListItem $item, Config $config, $is_dev = false, ?\DateTimeImmutable $open_since = null) : void
    {
        $this->cleanRepoForCommit();
        $creator = $this->getCommitCreator($config);
        $msg = $creator->generateMessage($item, $is_dev);
        $this->commitFiles($msg, $item, 'package', $open_since);
    }

    /**
     * @param UpdateListItem[] $update_list
     */
    protected function commitFilesForGroup(string $group_name, Config $config, array $update_list = []) : void
    {
        $this->cleanRepoForCommit();
        $creator = $this->getCommitCreator($config);
        $msg = $creator->generateMessageForGroup($group_name);
        $this->commitFiles($msg, !empty($update_list) ? $update_list : null, 'group');
    }

    /**
     * @param bool $push_to_up_to_date_pr
     *   Push even if there is an open PR for the branch based on the latest
     *   commit. Needed when the content of that PR has to change.
     * @param string|null $target_branch
     *   The branch the PR should be merged into, if not the default branch.
     */
    protected function pushCode($branch_name, $default_base, $lock_file_contents, string $default_branch, bool $push_to_up_to_date_pr = false, ?string $target_branch = null) : void
    {
        if ($this->isPrivate) {
            $origin = 'origin';
            // Let's double check if we don't still have a PR that is actually
            // open, and is up to date.
            $main_sha = $this->getPrClient()->getDefaultBase($this->getSlug(), $default_branch);
            if ($main_sha !== $default_base) {
                throw new \Exception('The main branch has changed since we started. Aborting to be safe.');
            }
            // OK, now look at all the PRs we have, and see if we can find one
            // with the branch name we are about to push.
            $all_prs = $this->getPrClient()->getPrsNamed($this->getSlug());
            $all_of_them = $all_prs->getAllPrsNamed();
            if (!$push_to_up_to_date_pr && !empty($all_of_them[$branch_name]["base"]["sha"])) {
                if ($all_of_them[$branch_name]["base"]["sha"] === $main_sha || $all_of_them[$branch_name]["base"]["sha"] === $this->getTargetBase($target_branch ?? $default_branch, $default_branch, $main_sha)) {
                    $this->log('A pull request already exists for branch ' . $branch_name . ' and it is up to date. Not pushing any code.');
                    return;
                }
            }
            if ($this->execCommand(["git", 'push', $origin, $branch_name, '--force'])) {
                $this->log($this->getLastStdOut());
                $this->log($this->getLastStdErr());
                throw new GitPushException('Could not push to ' . $branch_name);
            }
        } else {
            $this->preparePrClient();
            /** @var \eiriksm\CosyComposer\Providers\PublicGithubWrapper $this_client */
            $this_client = $this->client;
            $this_client->forceUpdateBranch($branch_name, $default_base);
            $msg = $this->commitMessage;
            $this_client->commitNewFiles($this->tmpDir, $default_base, $branch_name, $msg, $lock_file_contents);
        }
    }

    /**
     * Get the commit a PR against the target branch would have as its base.
     *
     * @param mixed $default_base
     *
     * @return mixed
     */
    protected function getTargetBase(string $target_branch, string $default_branch, $default_base)
    {
        if ($target_branch === $default_branch) {
            return $default_base;
        }
        return $this->getPrClient()->getDefaultBase($this->getSlug(), $target_branch);
    }

    /**
     * @return mixed
     */
    protected function createPullrequest($pr_params)
    {
        $this->log('Creating pull request from ' . $pr_params['head']);
        return $this->getPrClient()->createPullRequest($this->slug, $pr_params);
    }
}
