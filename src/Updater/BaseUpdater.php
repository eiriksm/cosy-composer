<?php

namespace eiriksm\CosyComposer\Updater;

use eiriksm\CosyComposer\AssigneesAllowedTrait;
use eiriksm\CosyComposer\ComposerInstallTrait;
use eiriksm\CosyComposer\Exceptions\PullRequestNotOpenException;
use eiriksm\CosyComposer\GitCommandsTrait;
use eiriksm\CosyComposer\Helpers;
use eiriksm\CosyComposer\Message;
use eiriksm\CosyComposer\PrCounterTrait;
use eiriksm\CosyComposer\ProcessFactoryWrapper;
use eiriksm\CosyComposer\ProviderInterface;
use eiriksm\CosyComposer\Providers\NamedPrs;
use eiriksm\CosyComposer\SlugAwareTrait;
use eiriksm\CosyComposer\TemporaryDirectoryAwareTrait;
use eiriksm\CosyComposer\TokenAwareTrait;
use eiriksm\CosyComposer\TokenChooser;
use eiriksm\ViolinistMessages\ViolinistMessages;
use Psr\Log\LoggerAwareTrait;
use Psr\Log\LoggerInterface;
use Violinist\ChangelogFetcher\ChangelogRetriever;
use Violinist\ChangelogFetcher\DependencyRepoRetriever;
use Violinist\ComposerLockData\ComposerLockData;
use Violinist\Config\Config;
use Violinist\GitLogFormat\ChangeLogData;
use Violinist\ProjectData\ProjectData;
use Violinist\Slug\Slug;
use Wa72\SimpleLogger\ArrayLogger;
use function peterpostmann\uri\parse_uri;

abstract class BaseUpdater implements UpdaterInterface
{
    use LoggerAwareTrait;
    use ComposerInstallTrait;
    use PrCounterTrait;
    use GitCommandsTrait;
    use SlugAwareTrait;
    use TokenAwareTrait;
    use AssigneesAllowedTrait;
    use TemporaryDirectoryAwareTrait;

    /**
     * @var bool
     */
    protected $isPrivate = false;

    /**
     * @var \eiriksm\CosyComposer\CommandExecuter
     */
    protected $executer;

    /**
     * @var string
     */
    protected $cwd;

    /**
     * @var string
     */
    protected $initialComposerLockData;

    /**
     * @var \eiriksm\ViolinistMessages\ViolinistMessages
     */
    protected $messageFactory;

    /**
     * @var ProviderInterface
     */
    protected $client;

    /**
     * @var ProjectData
     */
    protected $projectData;

    /**
     * @var ChangelogRetriever
     */
    protected $fetcher;

    /**
     * @var string
     */
    protected $forkUser;

    protected ?string $authenticatedUsername = null;

    protected bool $authenticatedUsernameFetched = false;

    public function setForkUser(string $user) : void
    {
        $this->forkUser = $user;
    }

    public function setIsPrivate($is_private) : void
    {
        $this->isPrivate = $is_private;
    }

    protected function preparePrClient() : void
    {
        // No-op, we just want it compatible with the interface.
    }

    protected function getPrClient() : ProviderInterface
    {
        return $this->client;
    }

    protected function getAuthenticatedUsername() : ?string
    {
        if (!$this->authenticatedUsernameFetched) {
            $this->authenticatedUsernameFetched = true;
            try {
                $this->authenticatedUsername = $this->getPrClient()->getAuthenticatedUsername();
            } catch (\Throwable $e) {
                $this->authenticatedUsername = null;
            }
        }
        return $this->authenticatedUsername;
    }

    protected function getBranchSlug() : Slug
    {
        if ($this->isPrivate || empty($this->forkUser)) {
            return $this->slug;
        }
        $branch_slug = new Slug();
        $branch_slug->setProvider($this->slug->getProvider());
        $branch_slug->setUserName($this->forkUser);
        $branch_slug->setUserRepo($this->slug->getUserRepo());
        return $branch_slug;
    }

    /**
     * @param array<string, mixed> $pr
     */
    protected function isPullRequestOwnedByAuthenticatedUser(array $pr) : ?bool
    {
        $pr_author = $pr['user']['login'] ?? null;
        $authenticated_username = $this->getAuthenticatedUsername();
        if ($pr_author === null || $authenticated_username === null) {
            return null;
        }
        return $pr_author === $authenticated_username;
    }

    public function setClient(ProviderInterface $client) : void
    {
        $this->client = $client;
    }

    public function setProjectData(ProjectData $projectData) : void
    {
        $this->projectData = $projectData;
    }

    public function setMessageFactory(ViolinistMessages $messageFactory) : void
    {
        $this->messageFactory = $messageFactory;
    }

    protected function getlockFileContents()
    {
        return $this->initialComposerLockData;
    }

    protected function log($message, $type = 'message', $context = []) : void
    {
        $this->getLogger()->log('info', new Message($message, $type), $context);
    }

    /**
     * @return LoggerInterface
     */
    public function getLogger()
    {
        if (!$this->logger instanceof LoggerInterface) {
            $this->logger = new ArrayLogger();
        }
        return $this->logger;
    }

    /**
     * Executes a command.
     *
     * @param string[] $command
     */
    protected function execCommand(array $command, $log = true, $timeout = 120, $env = [])
    {
        $this->executer->setCwd($this->getCwd());
        return $this->executer->executeCommand($command, $log, $timeout, $env);
    }

    public function setCWD($dir) : void
    {
        $this->cwd = $dir;
    }

    /**
     * @return string
     */
    public function getCwd()
    {
        return $this->cwd;
    }

    /**
     * @param \eiriksm\CosyComposer\CommandExecuter $executer
     */
    public function setExecuter($executer) : void
    {
        $this->executer = $executer;
    }

    /**
     * Resolves a clean URL for a package's repository from lock data.
     */
    public function getRepoUrl(string $package_name, object $lockdata) : ?string
    {
        $lock_data_obj = new ComposerLockData();
        $lock_data_obj->setData($lockdata);
        $data = $lock_data_obj->getPackageData($package_name);
        if (empty($data->source->url)) {
            return null;
        }
        $git_url = Helpers::stripGitSuffix($data->source->url);
        $repo_parsed = parse_uri($git_url);
        if (!empty($repo_parsed)) {
            switch ($repo_parsed['_protocol']) {
                case 'git@github.com':
                    $git_url = sprintf('https://github.com/%s', $repo_parsed['path']);
                    break;
                case 'git@bitbucket.org':
                    $git_url = sprintf('https://bitbucket.org/%s', $repo_parsed['path']);
                    break;
                case 'git@gitlab.com':
                    $git_url = sprintf('https://gitlab.com/%s', $repo_parsed['path']);
                    break;
            }
        }
        return $git_url;
    }

    /**
     * Resolves the package name, and its pre/post lock data, to use for changelog related
     * lookups (changelog, changed files, release links), based on any configured
     * changelog_package_aliases option.
     *
     * The package that actually got updated is not always the one we want a changelog
     * for (for example drupal/core-recommended aliased to drupal/core). The aliased
     * package is a different git repository, so its own "before" and "after" lock data
     * (references, tags, etc) has to be looked up instead of reusing the updated
     * package's own SHAs, which would not resolve in that other repository.
     *
     * @param string $package_name
     * @param object $lockdata
     * @param object $new_lockdata
     * @param object|null $pre_update_data
     * @param object|null $post_update_data
     * @return array{0: string, 1: object|null, 2: object|null}
     */
    protected function resolveChangelogAlias($package_name, $lockdata, $new_lockdata, $pre_update_data, $post_update_data, ?Config $config) : array
    {
        if (!$config) {
            return [$package_name, $pre_update_data, $post_update_data];
        }
        $aliased_name = $config->getChangelogAliasForPackage($package_name);
        if ($aliased_name === $package_name) {
            return [$package_name, $pre_update_data, $post_update_data];
        }
        try {
            $pre_lock = new ComposerLockData();
            $pre_lock->setData($lockdata);
            $aliased_pre_data = $pre_lock->getPackageData($aliased_name);
            $post_lock = new ComposerLockData();
            $post_lock->setData($new_lockdata);
            $aliased_post_data = $post_lock->getPackageData($aliased_name);
        } catch (\Throwable $e) {
            // The aliased package could not be found in one of the two lock files. Fall
            // back to the original package rather than mixing mismatched data.
            return [$package_name, $pre_update_data, $post_update_data];
        }
        return [$aliased_name, $aliased_pre_data, $aliased_post_data];
    }

    /**
     * Helper to retrieve changelog.
     */
    public function retrieveChangeLog($package_name, $lockdata, $version_from, $version_to) : ChangeLogData
    {
        $lock_data_obj = new ComposerLockData();
        $lock_data_obj->setData($lockdata);
        $data = $lock_data_obj->getPackageData($package_name);
        if (empty($data->source->url)) {
            throw new \Exception('Unknown source or non-git source found for vendor/package. Aborting.');
        }
        $fetcher = $this->getFetcherForUrl($data->source->url);
        $log_obj = $fetcher->retrieveChangelog($package_name, $lockdata, $version_from, $version_to);
        $changelog_string = '';
        $json = json_decode($log_obj->getAsJson());
        foreach ($json as $item) {
            $changelog_string .= sprintf("%s %s\n", $item->hash, $item->message);
        }
        if (mb_strlen($changelog_string) > 60000) {
            // Truncate it to 60K.
            $changelog_string = mb_substr($changelog_string, 0, 60000);
            // Then split it into lines.
            $lines = explode("\n", $changelog_string);
            // Cut off the last one, since it could be partial.
            array_pop($lines);
            // Then append a line saying the changelog was too long.
            $lines[] = sprintf('%s ...more commits found, but message is too long for PR', $version_to);
            $changelog_string = implode("\n", $lines);
        }
        $log = ChangeLogData::createFromString($changelog_string);
        $git_url = $this->getRepoUrl($package_name, $lockdata);
        if ($git_url) {
            $log->setGitSource($git_url);
        }
        return $log;
    }

    /**
     * @return string[]
     */
    protected function retrieveChangedFiles($package_name, $lockdata, $version_from, $version_to) : array
    {
        $lock_data_obj = new ComposerLockData();
        $lock_data_obj->setData($lockdata);
        $data = $lock_data_obj->getPackageData($package_name);
        if (empty($data) || empty($data->source->url)) {
            throw new \Exception('Unknown source or non-git source found for vendor/package. Aborting.');
        }
        return $this->getFetcherForUrl($data->source->url)
            ->retrieveChangedFiles($package_name, $lockdata, $version_from, $version_to);
    }

    /**
     * @param $lockdata
     * @param $package_name
     * @param $pre_update_data
     * @param $post_update_data
     * @return string[]
     * @throws \Exception
     */
    public function getReleaseLinks($lockdata, $package_name, $pre_update_data, $post_update_data) : array
    {
        $extra_info = '';
        if (empty($pre_update_data->source->reference) || empty($post_update_data->source->reference)) {
            throw new \Exception('No SHAs to use to compare and retrieve tags for release links');
        }
        // The tags are retrieved by cloning the URL of the package in
        // $lockdata. The token is chosen for that URL, and the links are built
        // from it too, since that is where the tag names come from. The URL in
        // the post update data can point to another host.
        $lock_data_obj = new ComposerLockData();
        $lock_data_obj->setData($lockdata);
        $clone_data = $lock_data_obj->getPackageData($package_name);
        if (empty($clone_data) || empty($clone_data->source->url)) {
            throw new \Exception('Unknown source or non-git source found for vendor/package. Aborting.');
        }
        $data = $this->getFetcherForUrl($clone_data->source->url)->retrieveTagsBetweenShas($lockdata, $package_name, $pre_update_data->source->reference, $post_update_data->source->reference);
        $url = Helpers::stripGitSuffix($clone_data->source->url);
        $url_parsed = parse_url($url);
        if (empty($url_parsed['host'])) {
            throw new \Exception('No URL to parse in lock data source');
        }
        $link_pattern = null;
        $links = [];
        switch ($url_parsed['host']) {
            case 'github.com':
                $link_pattern = "$url/releases/tag/%s";
                break;

            case 'git.drupalcode.org':
            case 'git.drupal.org':
                if (empty($url_parsed['path'])) {
                    throw new \Exception('No path to parse in post update data source');
                }
                $project_name = str_replace('/project/', '', $url_parsed['path']);
                $link_pattern = "https://www.drupal.org/project/$project_name/releases/%s";
                break;

            default:
                throw new \Exception('Git URL host not supported.');
        }
        foreach ($data as $item) {
            $link = sprintf($link_pattern, $item);
            $links[] = sprintf('- [Release notes for tag %s](%s)', $item, $link);
        }
        return $links;
    }

    protected function getFetcherForUrl(string $url) : ChangelogRetriever
    {
        $token_chooser = new TokenChooser($this->slug->getUrl());
        $token_chooser->setUserToken($this->untouchedUserToken);
        $token_chooser->addTokens($this->tokens);
        $fetcher = $this->getFetcher();
        $fetcher->getRetriever()->setAuthToken($token_chooser->getChosenToken($url));
        return $fetcher;
    }

    protected function getFetcher() : ChangelogRetriever
    {
        if (!$this->fetcher instanceof ChangelogRetriever) {
            $cosy_factory_wrapper = new ProcessFactoryWrapper();
            $cosy_factory_wrapper->setExecutor($this->executer);
            $retriever = new DependencyRepoRetriever($cosy_factory_wrapper);
            $this->fetcher = new ChangelogRetriever($retriever, $cosy_factory_wrapper);
        }
        return $this->fetcher;
    }

    protected function closeOutdatedPrsForPackage($package_name, $current_version, Config $config, $pr_id, NamedPrs $prs_named, $default_branch, ?string $active_branch_name = null) : void
    {
        $fake_item = (object) [
            'name' => $package_name,
            'version' => $current_version,
            'latest' => '',
        ];
        $branch_name_prefix = Helpers::createBranchName($fake_item, false, $config);
        $relevant_prs = $prs_named->getPrsFromPackage($package_name);
        if (empty($relevant_prs)) {
            $this->getLogger()->info(new Message('No direct relevant PRs found for package ' . $package_name));
            $relevant_prs = $prs_named->getAllPrsNamed();
        }
        foreach ($relevant_prs as $pr) {
            $branch_name = $pr['head']['ref'] ?? '';
            if (!empty($pr["base"]["ref"])) {
                // The base ref should be what we are actually using for merge requests.
                if ($pr["base"]["ref"] != $default_branch) {
                    continue;
                }
            }
            if ($pr["number"] == $pr_id) {
                // We really don't want to close the one we are considering as the latest one, do we?
                continue;
            }
            // We are just going to assume, if the number of the PR does not match. And the branch name does
            // indeed "match", well. Match as in it updates the exact package from the exact same version. Then
            // the current/recent PR will update to a newer version. Or it could also be that the branch was
            // created while the project was using one PR per version, and then they switched. Either way. These
            // two scenarios are both scenarios we want to handle in such a way that we are closing this PR that
            // is matching.
            if (strpos($branch_name, $branch_name_prefix) === false) {
                continue;
            }
            $pr_author = $pr['user']['login'] ?? null;
            $is_owned = $this->isPullRequestOwnedByAuthenticatedUser($pr);
            if ($is_owned === false) {
                // The branch name matches, but this pull request was not opened by us. Someone else's pull
                // request just happening to use the same branch naming convention is not "ours" to close.
                $this->getLogger()->log('info', new Message("Not closing PR number {$pr['number']}, since it was not opened by us (opened by $pr_author)"));
                continue;
            }
            $comment = $this->messageFactory->getPullRequestClosedMessage($pr_id);
            $pr_number = $pr['number'];
            $this->getLogger()->log('info', new Message("Trying to close PR number $pr_number since it has been superseded by $pr_id"));
            try {
                $this->getPrClient()->closePullRequestWithComment($this->slug, $pr_number, $comment);
                $this->getLogger()->log('info', new Message("Successfully closed PR $pr_number"));
                if ($is_owned === true && $branch_name !== '' && $branch_name !== $default_branch && $branch_name !== $active_branch_name) {
                    if ($this->getPrClient()->deleteBranch($this->getBranchSlug(), $branch_name)) {
                        $this->getLogger()->log('info', new Message("Successfully deleted branch $branch_name after closing PR $pr_number"));
                    } else {
                        $this->getLogger()->log('error', new Message("Could not delete branch $branch_name after closing PR $pr_number"));
                    }
                }
            } catch (PullRequestNotOpenException $e) {
                $this->getLogger()->log('info', new Message("Not closing PR $pr_number, since it is no longer open"));
            } catch (\Throwable $e) {
                $msg = $e->getMessage();
                $this->getLogger()->log('error', new Message("Caught an exception trying to close pr $pr_number. The message was '$msg'"));
            }
        }
    }
}
