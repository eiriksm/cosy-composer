<?php

namespace eiriksm\CosyComposer\Updater;

use Composer\Semver\Comparator;
use Composer\Semver\Semver;
use eiriksm\CosyComposer\ConfigOverrideLoggerTrait;
use eiriksm\CosyComposer\CosyLogger;
use eiriksm\CosyComposer\GroupUpdateItem;
use eiriksm\CosyComposer\Helpers;
use eiriksm\CosyComposer\IndividualUpdateItem;
use eiriksm\CosyComposer\LockDataComparer;
use eiriksm\CosyComposer\Message;
use eiriksm\CosyComposer\ProcessFactoryWrapper;
use eiriksm\CosyComposer\Providers\NamedPrs;
use eiriksm\CosyComposer\PrParamsCreator;
use eiriksm\CosyComposer\UpdateItemInterface;
use eiriksm\ViolinistMessages\UpdateListItem;
use eiriksm\ViolinistMessages\ViolinistUpdate;
use Github\Exception\ValidationFailedException;
use Violinist\ComposerLockData\ComposerLockData;
use Violinist\ComposerUpdater\Exception\ComposerUpdateProcessFailedException;
use Violinist\ComposerUpdater\Exception\NotUpdatedException;
use Violinist\ComposerUpdater\Updater;
use Violinist\Config\Config;

class IndividualUpdater extends BaseUpdater
{
    use ConfigOverrideLoggerTrait;

    /**
     * @var string
     */
    private $composerJsonDir;

    public function __construct()
    {
    }

    public function setComposerJsonDir($dir)
    {
        $this->composerJsonDir = $dir;
    }

    /**
     * {@inheritdoc}
     */
    public function handleUpdate($data, $lockdata, $cdata, $one_pr_per_dependency, $initial_lock_file_data, NamedPrs $prs_named, $default_base, $hostname, $default_branch, $alerts, $is_allowed_out_of_date_pr, Config $config)
    {
        $this->initialComposerLockData = $initial_lock_file_data;
        $can_update_beyond = $config->shouldAllowUpdatesBeyondConstraint();
        $max_number_of_prs = $config->getNumberOfAllowedPrs();
        if ($max_number_of_prs) {
            $this->log('The option number_of_concurrent_updates is set to ' . $max_number_of_prs);
        } else {
            $this->log('The option number_of_concurrent_updates is not set, so we will not limit the number of concurrent updates');
        }
        $this->logConfigOverride($config, 'number_of_concurrent_updates');
        $data = $this->convertDataToDto($data);
        // And now convert the data to DTOs for the groups.
        $groups = self::createGroups($data, $config);
        // Now we have the groups, we can loop through them and handle them. In
        // the process we will also remove items from the individual items.
        foreach ($groups as $group) {
            // Alright, let's take the rule, and remove any items that are in
            // composer.json and also in the group.
            $has_match = false;
            foreach ($data as $key => $item) {
                // Now let's see if it matches the group, and remove it from the
                // updates.
                if (!$group->groupRuleMatches($item->getPackageName())) {
                    continue;
                }
                // Not sure how it can not have a match somewhere, but hey.
                $has_match = true;
                unset($data[$key]);
            }
            if ($has_match) {
                // Of course, also add it to the actual jobs we will be doing.
                $data[] = $group;
            }
        }
        foreach ($data as $item) {
            $item_name = $item->getPackageName();
            $package_name_in_composer_json = Helpers::getComposerJsonNameOrFallback($cdata, $item_name, $this->composerJsonDir);
            // The name of a group is the name of the rule, and not a package.
            $security_update = !$item instanceof GroupUpdateItem && isset($alerts[$package_name_in_composer_json]);
            // If the alerts are only for the related packages, we have to check
            // that the update actually changed one of them before we create a
            // security PR.
            $related_packages_with_alerts = $this->getPackagesWithAlerts($this->getRelatedPackageNames($item), $alerts, $cdata);
            $is_security_from_related = !$security_update && !empty($related_packages_with_alerts);
            $security_update = $security_update || $is_security_from_related;
            $this->logIndirectSecurityReasons($item, $alerts, $security_update, $cdata);
            if ($item instanceof GroupUpdateItem && $related_packages_with_alerts) {
                $this->log(sprintf('The group %s has packages with security alerts: %s. It is treated as a security update if any of them are updated', $item_name, implode(', ', $related_packages_with_alerts)));
            }
            if ($max_number_of_prs) {
                $this->log(sprintf('Current count of PRs is %d', $this->getPrCount()));
            }
            $counts_towards_concurrent_limit = true;
            $exceeds_limit_as_regular_update = false;
            if ($max_number_of_prs) {
                $item_config = $item instanceof GroupUpdateItem ? $config->getConfigForRuleObject($item->getRule()) : $config;
                $security_bypasses_limit = Helpers::securityUpdateBypassesConcurrentLimit($item_config, $security_update);
                $concurrent_limit_package_names = $this->getConcurrentLimitPackageNames($item, $package_name_in_composer_json);
                $counts_towards_concurrent_limit = Helpers::countsTowardsConcurrentLimit($config, $concurrent_limit_package_names, $security_bypasses_limit);
                if ($this->getPrCount() >= $max_number_of_prs) {
                    if ($security_bypasses_limit) {
                        $exceeds_limit_as_regular_update = !in_array($item_name, $is_allowed_out_of_date_pr)
                            && Helpers::countsTowardsConcurrentLimit($config, $concurrent_limit_package_names, false);
                        $this->log(sprintf('The concurrent limit (%d) is reached, but the update of %s is a security update, so we will try to update it anyway.', $max_number_of_prs, $package_name_in_composer_json));
                    } elseif (!in_array($item_name, $is_allowed_out_of_date_pr)) {
                        $bypass_package = Helpers::getConcurrentLimitBypassPackage($config, $concurrent_limit_package_names);
                        if ($bypass_package !== null) {
                            $this->log(sprintf('The concurrent limit (%d) is reached, but %s is configured to bypass the concurrent limit, so we will try to update it anyway.', $max_number_of_prs, $bypass_package));
                        } else {
                            $this->logConcurrentThrottled($item_name, $max_number_of_prs);
                            continue;
                        }
                    }
                }
            }
            $this->handleUpdateItem(
                $item,
                $lockdata,
                $cdata,
                $one_pr_per_dependency,
                $initial_lock_file_data,
                $prs_named,
                $default_base,
                $hostname,
                $default_branch,
                $security_update,
                $config,
                $can_update_beyond,
                $counts_towards_concurrent_limit,
                $related_packages_with_alerts,
                $is_security_from_related,
                $exceeds_limit_as_regular_update
            );
        }
    }

    private function logConcurrentThrottled(string $package_name, int $max_number_of_prs) : void
    {
        $this->log(
            sprintf(
                'Skipping %s because the number of max concurrent PRs (%d) seems to have been reached',
                $package_name,
                $max_number_of_prs
            ),
            Message::CONCURRENT_THROTTLED,
            [
                'package' => $package_name,
            ]
        );
    }

    /**
     * @return string[]
     */
    private function getConcurrentLimitPackageNames(UpdateItemInterface $item, string $package_name_in_composer_json): array
    {
        if (!$item instanceof GroupUpdateItem) {
            return [$package_name_in_composer_json];
        }

        $package_names = [];
        foreach ($item->getData() as $data) {
            if (!empty($data->name) && is_string($data->name)) {
                $package_names[] = $data->name;
            }
        }
        return $package_names;
    }

    /**
     * @param string[] $related_packages_with_alerts
     *   The packages in the group, and their children, with alerts.
     * @param bool $is_security_from_related
     *   Whether this is a security update only because of those packages.
     * @param bool $exceeds_limit_as_regular_update
     *   Whether a new PR is only allowed past the concurrent limit because this
     *   is a security update.
     */
    protected function handleGroup(GroupUpdateItem $item, $lockdata, $cdata, $one_pr_per_dependency, $lock_file_contents, NamedPrs $prs_named_object, $default_base, $hostname, $default_branch, bool $security_update, Config $global_config, $can_update_beyond, bool $counts_towards_concurrent_limit = true, array $related_packages_with_alerts = [], bool $is_security_from_related = false, bool $exceeds_limit_as_regular_update = false)
    {
        $prs_named = $prs_named_object->getAllPrsNamed();
        // @todo: This should rather take the config from the rule.
        $config = $global_config;
        $item_config = $config->getConfigForRuleObject($item->getRule());
        // Alright, its a group. Let's gather all the package names that are in
        // composer json, and also matches.
        $package_matches = [];
        $composer_json = json_decode(file_get_contents($this->composerJsonDir . '/composer.json'));
        if (!empty($composer_json->require)) {
            foreach ($composer_json->require as $key => $value) {
                if ($item->groupRuleMatches($key)) {
                    $package_matches[] = $key;
                }
            }
        }
        if (!empty($composer_json->{'require-dev'})) {
            foreach ($composer_json->{'require-dev'} as $key => $value) {
                if ($item->groupRuleMatches($key)) {
                    $package_matches[] = $key;
                }
            }
        }
        if (empty($package_matches)) {
            // That's very strange. Let's call it an error.
            throw new \RuntimeException('No packages found in composer.json that matches the group rule');
        }
        $branch_name = '';
        $lock_file_changes = [];
        $pr_params = [];
        try {
            // Create a branch. This should be specified in the rule config, yeah?
            $rule = $item->getRule();
            if (empty($rule->name)) {
                throw new \RuntimeException('The group rule does not have a name');
            }
            // The branch will be based on either the name, which we now know
            // exists, or a slug.
            $branch_name = Helpers::createBranchNameForGroup($rule, $config);
            $this->switchBranch($branch_name);
            // Now let's update them.
            $array_copy = $package_matches;
            $package_name = reset($package_matches);
            // If the rule allows updating beyond the constraint, figure out if
            // any of the packages in the group actually have a new version
            // available outside of their current constraint. If so, we have to
            // use a "composer require" to bump the constraints, since a
            // "composer update" would never move a package beyond its
            // constraint.
            $require_beyond = [];
            $require_section = '';
            if ($item_config->shouldAllowUpdatesBeyondConstraint()) {
                $require_beyond = $this->getGroupRequireBeyondConstraint($item, $composer_json, $package_matches);
            }
            if (!empty($require_beyond)) {
                // A composer require would move all of the packages into the
                // same section of composer.json. So if the packages we are about
                // to require are spread over both require and require-dev, we
                // can not do this in one single command, and we would rather
                // update inside the constraint than move a dev requirement into
                // the production requirements.
                $require_section = $this->getCommonRequireSection($composer_json, array_keys($require_beyond));
                if ($require_section === '') {
                    $this->log('The packages that need to go beyond their constraint are spread over both require and require-dev. Since a composer require would move them all into the same section, the group will be updated inside the constraint instead.');
                    $require_beyond = [];
                }
            }
            $lock_file_changes = $this->getLockFileChangesSinceUpdateCheck($package_matches, $lockdata);
            if (!$lock_file_contents) {
                throw new \Exception('The group update can not be run without a lock file');
            } elseif (!empty($require_beyond)) {
                $updater = $this->getGroupUpdater($package_name);
                $updater->setPackagesToCheckHasUpdated($package_matches);
                $updater->setRequirePackages($require_beyond);
                $updater->setDevPackage($require_section === 'require-dev');
                $updater->setWithUpdate($item_config->shouldUpdateWithDependencies());
                $updater->setRunScripts($item_config->shouldRunScripts());
                $this->log(sprintf('Running composer require to update the group beyond the constraint for the following packages: %s', implode(', ', array_keys($require_beyond))));
                $updater->executeRequire('');
            } else {
                $updater = $this->getUpdater($package_name);
                $updater->setPackagesToCheckHasUpdated($package_matches);
                array_shift($array_copy);
                if (!empty($array_copy)) {
                    $updater->setBundledPackages($array_copy);
                }
                $updater->setWithUpdate($item_config->shouldUpdateWithDependencies());
                $updater->setRunScripts($item_config->shouldRunScripts());
                $this->log('Running composer update for package ' . $package_name);
                $updater->executeUpdate();
            }
            // I guess at this point we know that something updated. Which is good. Let's create a PR then.
            $pr_params_creator = $this->getPrParamsCreator();
            $new_lock_data = json_decode(file_get_contents($this->composerJsonDir . '/composer.lock'));
            $post_update_lock = ComposerLockData::createFromString(json_encode($new_lock_data));
            $comparer = new LockDataComparer($lockdata, $new_lock_data);
            $package_lock_data = ComposerLockData::createFromString(json_encode($lockdata));
            $update_list = $comparer->getUpdateList();
            if ($is_security_from_related && !$this->hasUpdatedAnyPackage($update_list, $related_packages_with_alerts)) {
                $this->logNoAlertsAddressed($item->getPackageName(), $related_packages_with_alerts);
                $security_update = false;
                // The exemption from the concurrent limit for security updates
                // does not apply after all.
                $counts_towards_concurrent_limit = Helpers::countsTowardsConcurrentLimit($global_config, $this->getConcurrentLimitPackageNames($item, $item->getPackageName()), false);
                // An existing PR is already open, so updating that one does not
                // add to the number of PRs.
                if ($exceeds_limit_as_regular_update && !array_key_exists($branch_name, $prs_named)) {
                    $this->logConcurrentThrottled($item->getPackageName(), (int) $global_config->getNumberOfAllowedPrs());
                    $this->executePostUpdateStep($default_branch, $lock_file_contents, $config);
                    return;
                }
            }
            $update_array = array_map(function (UpdateListItem $update) use ($lockdata, $new_lock_data, $package_lock_data, $post_update_lock, $item_config) {
                $update_obj = new ViolinistUpdate();
                $update_obj->setName($update->getPackageName());
                $update_obj->setCurrentVersion($update->getOldVersion());
                $update_obj->setNewVersion($update->getNewVersion());
                $package_name = $update->getPackageName();
                // The package might be new (not in the pre-update lock) or
                // removed (not in the post-update lock). Either is fine here:
                // this data is only used for release links, which is optional.
                $pre_update_data = null;
                try {
                    $pre_update_data = $package_lock_data->getPackageData($package_name);
                } catch (\Exception $e) {
                }
                $post_update_data = null;
                try {
                    $post_update_data = $post_update_lock->getPackageData($package_name);
                } catch (\Exception $e) {
                }
                $version_from = $update->getOldVersion();
                $version_to = $update->getNewVersion();
                [$changelog_package_name, $changelog_pre_data, $changelog_post_data] = $this->resolveChangelogAlias($package_name, $lockdata, $new_lock_data, $pre_update_data, $post_update_data, $item_config);
                $changelog_version_from = $version_from;
                $changelog_version_to = $version_to;
                if (!empty($changelog_pre_data->source->reference) && !empty($changelog_post_data->source->reference)) {
                    $changelog_version_from = $changelog_pre_data->source->reference;
                    $changelog_version_to = $changelog_post_data->source->reference;
                }
                $this->log('Trying to retrieve changelog for ' . $package_name);
                $changelog = null;
                $changed_files = [];
                try {
                    $changelog = $this->retrieveChangeLog($changelog_package_name, $lockdata, $changelog_version_from, $changelog_version_to);
                    $update_obj->setChangelog($changelog->getAsMarkdown());
                    $this->log('Changelog retrieved');
                } catch (\Throwable $e) {
                    // If the changelog can not be retrieved, we can live with that.
                    $this->log('Exception for changelog: ' . $e->getMessage());
                    // A new package will not be present in the pre-update lock,
                    // so fall back to the post-update lock for the repo URL.
                    $repo_url = null;
                    foreach ([$lockdata, $new_lock_data] as $repo_url_lock) {
                        try {
                            $repo_url = $this->getRepoUrl($changelog_package_name, $repo_url_lock);
                            if ($repo_url) {
                                break;
                            }
                        } catch (\Throwable $e) {
                        }
                    }
                    if ($repo_url) {
                        $update_obj->setChangelog(sprintf('Could not retrieve changelog. See the [project page](%s) for more information.', $repo_url));
                    }
                }
                try {
                    $changed_files = $this->retrieveChangedFiles($changelog_package_name, $lockdata, $changelog_version_from, $changelog_version_to);
                    $update_obj->setChangedFiles($changed_files);
                    $this->log('Changed files retrieved');
                } catch (\Throwable $e) {
                    // If the changed files can not be retrieved, we can live with that.
                    $this->log('Exception for retrieving changed files: ' . $e->getMessage());
                }
                // Let's try to find all of the tags between those commit shas.
                $release_links = null;
                try {
                    $release_links = $this->getReleaseLinks($lockdata, $changelog_package_name, $changelog_pre_data, $changelog_post_data);
                    $update_obj->setPackageReleaseNotes($release_links);
                } catch (\Throwable $e) {
                    $this->log('Retrieving links to releases failed');
                }
                return $update_obj;
            }, $update_list);
            $body = $pr_params_creator->createBodyForGroup($rule->name, $update_array);
            // The space after the prefix is a non-breaking one, the same as in the
            // titles from the message factory.
            $title = sprintf('%sUpdate group `%s`', $security_update ? "[SECURITY]\u{00A0}" : '', $rule->name);
            // This is only the branch the PR should be merged into. The default
            // branch is still the one that is checked out locally, and the one we
            // compare with to see if anything changed while running.
            $target_branch = $default_branch;
            if ($item_config->getDefaultBranch($security_update)) {
                $target_branch = $item_config->getDefaultBranch($security_update);
                $this->log('Default target branch from config is set to ' . $target_branch);
            }
            $pr_params = $pr_params_creator->getPrParamsForGroup($this->forkUser, $this->isPrivate, $this->slug, $branch_name, $body, $title, $target_branch, $item_config);
            $this->commitFilesForGroup($rule->name, $item_config, $update_list);
            $this->runAuthExport($hostname);
            // If an existing PR is missing the fix for a package with an alert, it
            // needs the new code, and not only a new description.
            // With another target branch than the default one, we push if any of
            // the versions differ, so the PR never describes something else than
            // what is in the branch.
            $existing_pr = $prs_named[$branch_name] ?? [];
            $required_versions = $this->getUpdatedVersions($update_list, $target_branch === $default_branch ? $related_packages_with_alerts : null);
            $is_missing_update = !Helpers::prListsPackageVersions($existing_pr, $required_versions);
            $this->pushCode($branch_name, $default_base, $lock_file_contents, $default_branch, $is_missing_update, $target_branch);
            if (!empty($existing_pr['number']) && !empty($existing_pr['base']['ref']) && $existing_pr['base']['ref'] !== $target_branch) {
                // Creating a PR would not fail when the target branch is another
                // one, and we would end up with two PRs for the same group.
                $this->log(sprintf('Changing the target branch of the existing pull request for the group %s from %s to %s', $rule->name, $existing_pr['base']['ref'], $target_branch));
                $this->getPrClient()->updatePullRequest($this->slug, $existing_pr['number'], $pr_params);
                $pullRequest = $existing_pr;
            } else {
                $pullRequest = $this->createPullrequest($pr_params);
            }
            if (!empty($pullRequest['html_url'])) {
                $this->log($pullRequest['html_url'], Message::PR_URL, [
                    'package' => $package_name,
                ]);

                Helpers::handleAutoMerge($this->client, $this->logger, $this->slug, $item_config, $pullRequest, $security_update);
                $this->handleLabels($item_config, $pullRequest, $security_update);
                if (!empty($pullRequest['number'])) {
                    // @todo: Handle outdated here.
                }
            }
            if ($counts_towards_concurrent_limit) {
                $this->countPR($item->getPackageName());
            }
        } catch (NotUpdatedException $e) {
            // Not updated because of the composer command, not the
            // restriction itself. Unless the lock file is out of sync with
            // the data we based the update on, in which case there is nothing
            // to report.
            $item_data_items = $item->getData();
            if (!empty($lock_file_changes)) {
                $this->logLockFileOutOfSync($rule->name ?? $package_name, $lock_file_changes);
                $item_data_items = [];
            }
            foreach ($item_data_items as $update_item) {
                $why_not_name = $update_item->name;
                $why_not_version = trim($update_item->latest);
                $not_updated_context = [
                    'package' => $why_not_name,
                ];
                $command = [
                    'composer',
                    'why-not',
                    $why_not_name,
                    $why_not_version,
                ];
                $this->execCommand($command, false);
                $this->log($this->getLastStdErr(), Message::COMMAND, [
                    'command' => implode(' ', $command),
                    'package' => $why_not_name,
                    'type' => 'stderr',
                ]);
                $this->log($this->getLastStdOut(), Message::COMMAND, [
                    'command' => implode(' ', $command),
                    'package' => $why_not_name,
                    'type' => 'stdout',
                ]);
                $this->log(sprintf('Package %s was not updated', $update_item->name), Message::NOT_UPDATED, $not_updated_context);
            }
        } catch (ValidationFailedException $e) {
            // @todo: Do some better checking. Could be several things, this.
            $this->handlePossibleUpdatePrScenario($e, $branch_name, $pr_params, $prs_named_object, $item_config, $security_update);
            // If it failed validation because it already exists, we also want to make sure all outdated PRs are
            // closed.
            if (!empty($prs_named[$branch_name]['number'])) {
                if ($counts_towards_concurrent_limit) {
                    $this->countPR($item->getPackageName());
                }
            }
        } catch (\Gitlab\Exception\RuntimeException $e) {
            $this->handlePossibleUpdatePrScenario($e, $branch_name, $pr_params, $prs_named_object, $item_config, $security_update);
            if (!empty($prs_named[$branch_name]['number'])) {
                if ($counts_towards_concurrent_limit) {
                    $this->countPR($item->getPackageName());
                }
            }
        } catch (ComposerUpdateProcessFailedException $e) {
            $this->log('Caught an exception: ' . $e->getMessage(), 'error');
            $this->log($e->getErrorOutput(), Message::COMMAND, [
                'type' => 'exit_code_output',
                'package' => $package_name,
            ]);
        } catch (\Throwable $e) {
            // @todo: Should probably handle this in some way.
            $this->log('Caught an exception: ' . $e->getMessage(), 'error');
        }
        $this->executePostUpdateStep($default_branch, $lock_file_contents, $config);
    }

    /**
     * Figures out which packages in a group should be required beyond their
     * current constraint.
     *
     * The returned list contains all of the packages in the group that have an
     * update available, mapped to the constraint to require them with, but only
     * when at least one of them actually needs to move beyond its constraint. If
     * no package needs to go beyond, an empty array is returned, and the group
     * can be updated with a regular "composer update" instead.
     *
     * The packages that need to go beyond are mapped to their new constraint,
     * including the leading operator (for example "^2.0.1"). The rest of them
     * are mapped to the constraint they already have, since they only need to be
     * part of the require command for composer to actually update them.
     *
     * @param GroupUpdateItem $item
     * @param \stdClass $composer_json
     * @param string[] $package_matches
     *
     * @return array<string, string>
     */
    protected function getGroupRequireBeyondConstraint(GroupUpdateItem $item, \stdClass $composer_json, array $package_matches) : array
    {
        // Map the packages in the group to the latest version available.
        $latest_versions = [];
        foreach ($item->getData() as $data_item) {
            if (!empty($data_item->name) && !empty($data_item->latest)) {
                $latest_versions[$data_item->name] = $data_item->latest;
            }
        }
        $require = [];
        $has_beyond = false;
        foreach ($package_matches as $package_name) {
            if (empty($latest_versions[$package_name])) {
                // No new version available for this package.
                continue;
            }
            $latest = $latest_versions[$package_name];
            $req_item = $this->getConstraintFromComposerJson($composer_json, $package_name);
            if ($req_item === '' || strpos($req_item, 'dev') !== false) {
                // We can not reason about dev (or missing) constraints, so leave
                // those to the regular update path.
                continue;
            }
            try {
                $satisfies = Semver::satisfies($latest, $req_item);
            } catch (\Exception $e) {
                // A constraint semver can not parse. Leave it to the regular
                // update path.
                continue;
            }
            if (!$satisfies) {
                $has_beyond = true;
                $require[$package_name] = $this->getConstraintOperator($req_item) . $latest;
            } else {
                // This package can reach its latest version without going
                // beyond its constraint. It still has to be part of the require
                // command, since composer would not update it otherwise, but we
                // keep the constraint exactly as it is. That way composer.json is
                // left untouched for it, and we avoid narrowing down constraints
                // we can not express with an operator (for example turning
                // ">=1.13" into an exact version).
                $require[$package_name] = $req_item;
            }
        }
        // Only go beyond the constraint if at least one of the packages actually
        // needs it. Otherwise a regular "composer update" handles the group.
        if (!$has_beyond) {
            return [];
        }
        return $require;
    }

    protected function getConstraintFromComposerJson(\stdClass $composer_json, string $package_name) : string
    {
        $section = $this->getRequireSection($composer_json, $package_name);
        if ($section === '') {
            return '';
        }
        return trim((string) $composer_json->{$section}->{$package_name});
    }

    /**
     * Finds the section of composer.json a package is required in.
     *
     * @param \stdClass $composer_json
     * @param string $package_name
     *
     * @return string
     *   Either "require" or "require-dev", or an empty string if the package is
     *   not required in either of them.
     */
    protected function getRequireSection(\stdClass $composer_json, string $package_name) : string
    {
        if (isset($composer_json->require->{$package_name})) {
            return 'require';
        }
        if (isset($composer_json->{'require-dev'}->{$package_name})) {
            return 'require-dev';
        }
        return '';
    }

    /**
     * Finds the section of composer.json all of the packages are required in.
     *
     * @param \stdClass $composer_json
     * @param string[] $package_names
     *
     * @return string
     *   Either "require" or "require-dev", or an empty string if the packages
     *   are not all required in the same section (in which case they can not be
     *   required in one single composer require).
     */
    protected function getCommonRequireSection(\stdClass $composer_json, array $package_names) : string
    {
        $sections = [];
        foreach ($package_names as $package_name) {
            $sections[$this->getRequireSection($composer_json, $package_name)] = true;
        }
        if (count($sections) !== 1) {
            return '';
        }
        // The single key here is either "require", "require-dev" or an empty
        // string, if we did not find the package at all. Which means returning it
        // as it is also covers the case of not knowing where the package is.
        return (string) array_key_first($sections);
    }

    protected function getConstraintOperator(string $constraint) : string
    {
        if (empty($constraint[0])) {
            return '';
        }
        switch ($constraint[0]) {
            case '^':
                return '^';

            case '~':
                return '~';

            default:
                return '';
        }
    }

    /**
     * @param string[] $related_packages_with_alerts
     *   The packages with alerts, other than the item itself.
     * @param bool $is_security_from_related
     *   Whether this is a security update only because of those packages.
     * @param bool $exceeds_limit_as_regular_update
     *   Whether a new PR is only allowed past the concurrent limit because this
     *   is a security update.
     */
    protected function handleUpdateItem(UpdateItemInterface $item_object, $lockdata, $cdata, $one_pr_per_dependency, $lock_file_contents, NamedPrs $prs_named, $default_base, $hostname, $default_branch, bool $security_update, Config $global_config, $can_update_beyond, bool $counts_towards_concurrent_limit = true, array $related_packages_with_alerts = [], bool $is_security_from_related = false, bool $exceeds_limit_as_regular_update = false)
    {
        if ($item_object instanceof GroupUpdateItem) {
            return $this->handleGroup($item_object, $lockdata, $cdata, $one_pr_per_dependency, $lock_file_contents, $prs_named, $default_base, $hostname, $default_branch, $security_update, $global_config, $can_update_beyond, $counts_towards_concurrent_limit, $related_packages_with_alerts, $is_security_from_related, $exceeds_limit_as_regular_update);
        }
        if (!$item_object instanceof IndividualUpdateItem) {
            throw new \RuntimeException('The item object is not an instance of IndividualUpdateItem');
        }
        $item = $item_object->getRawData();
        // Default to global config.
        $config = $global_config;
        $should_indicate_can_not_update_if_unupdated = false;
        $lock_file_changes = [];
        $package_name = $item->name;
        $branch_name = '';
        $pr_params = [];
        // The branch the PR should be merged into. This can be different from the
        // default branch, which is the one that is checked out locally, and the
        // one we compare with to see if anything changed while running.
        $target_branch = $default_branch;
        try {
            $package_lock_data = ComposerLockData::createFromString(json_encode($lockdata));
            $pre_update_data = $package_lock_data->getPackageData($package_name);
            $version_from = $item_object->getVersion();
            $version_to = $item_object->getNewVersion();
            // See where this package is.
            try {
                $package_name_in_composer_json = Helpers::getComposerJsonName($cdata, $package_name, $this->composerJsonDir);
                $config = $global_config->getConfigForPackage($package_name_in_composer_json);
            } catch (\Exception $e) {
                // If this was a package that we somehow got because we have allowed to update other than direct
                // dependencies we can avoid re-throwing this.
                $config = $global_config->getConfigForPackage($package_name);
                if ($global_config->shouldCheckDirectOnly()) {
                    throw $e;
                }
                // Taking a risk :o.
                $package_name_in_composer_json = $package_name;
            }
            $req_item = '';
            $is_require_dev = false;
            if (!empty($cdata->{'require-dev'}->{$package_name_in_composer_json})) {
                $req_item = $cdata->{'require-dev'}->{$package_name_in_composer_json};
                $is_require_dev = true;
            } else {
                // @todo: Support getting req item from a merge plugin as well.
                if (isset($cdata->{'require'}->{$package_name_in_composer_json})) {
                    $req_item = $cdata->{'require'}->{$package_name_in_composer_json};
                }
            }
            $should_update_beyond = false;
            // See if the new version seems to satisfy the constraint. Unless the constraint is dev related somehow.
            try {
                if (strpos((string) $req_item, 'dev') === false && !Semver::satisfies($version_to, (string) $req_item)) {
                    // Well, unless we have actually disallowed this through config.
                    $should_update_beyond = true;
                    if (!$can_update_beyond) {
                        // Let's instead try to update within the constraint.
                        $should_update_beyond = false;
                        $should_indicate_can_not_update_if_unupdated = true;
                    }
                }
            } catch (\Exception $e) {
                // Could be, some times, that we try to check a constraint that semver does not recognize. That is
                // totally fine.
            }

            // Create a new branch.
            $branch_name = Helpers::createBranchName($item, $one_pr_per_dependency, $config);
            $this->switchBranch($branch_name);
            // Try to use the same version constraint.
            $version = (string) $req_item;
            // @todo: This is not nearly something that covers the world of constraints. Probably possible to use
            // something from composer itself here.
            $constraint = '';
            if (!empty($version[0])) {
                switch ($version[0]) {
                    case '^':
                        $constraint = '^';
                        break;

                    case '~':
                        $constraint = '~';
                        break;

                    default:
                        $constraint = '';
                        break;
                }
            }
            $update_with_deps = $config->shouldUpdateWithDependencies();
            $updater = $this->getUpdater($package_name);
            // See if this package has any bundled updates.
            $bundled_packages = $config->getBundledPackagesForPackage($package_name);
            if (!empty($bundled_packages)) {
                $updater->setBundledPackages(array_values(array_unique($bundled_packages)));
            }
            $updater->setWithUpdate($update_with_deps);
            $updater->setConstraint($constraint);
            $updater->setDevPackage($is_require_dev);
            $updater->setRunScripts($config->shouldRunScripts());
            if ($config->shouldUpdateIndirectWithDirect()) {
                $updater->setShouldThrowOnUnupdated(false);
                if (!empty($item->child_with_update)) {
                    $updater->setShouldThrowOnUnupdated(true);
                    $updater->setPackagesToCheckHasUpdated([$item->child_with_update]);
                }
                // But really, we should now have an array, shouldn't we?
                if (!empty($item->children_with_update) && is_array($item->children_with_update)) {
                    $updater->setShouldThrowOnUnupdated(true);
                    $updater->setPackagesToCheckHasUpdated($item->children_with_update);
                }
            }
            $packages_to_check = [$package_name];
            if (!empty($item->children_with_update) && is_array($item->children_with_update)) {
                $packages_to_check = $item->children_with_update;
            } elseif (!empty($item->child_with_update)) {
                $packages_to_check = [$item->child_with_update];
            }
            $lock_file_changes = $this->getLockFileChangesSinceUpdateCheck($packages_to_check, $lockdata);
            if (!$lock_file_contents || ($should_update_beyond && $can_update_beyond)) {
                $updater->executeRequire($version_to);
            } else {
                if (!empty($item->child_with_update)) {
                    $this->log(sprintf('Running composer update for package %s to update the indirect dependency %s', $package_name, $item->child_with_update));
                } else {
                    $this->log('Running composer update for package ' . $package_name);
                }
                $updater->executeUpdate();
            }
            $post_update_data = $updater->getPostUpdateData();
            if (isset($post_update_data->source) && $post_update_data->source->type == 'git' && isset($pre_update_data->source)) {
                $version_from = $pre_update_data->source->reference;
                $version_to = $post_update_data->source->reference;
            }
            // Now, see if the update was actually to the version we are expecting.
            // If we are updating to another dev version, composer show will tell us something like:
            // dev-master 15eb463
            // while the post update data version will still say:
            // dev-master.
            // So to compare these, we compare the hashes, if the version latest we are updating to
            // matches the dev regex.
            if (preg_match('/dev-\S* /', $item->latest)) {
                $sha = preg_replace('/dev-\S* /', '', $item->latest);
                // Now if the version_to matches this, we have updated to the expected version.
                if (strpos($version_to, $sha) === 0) {
                    $post_update_data->version = $item->latest;
                }
            }
            // If the item->latest key is set to dependencies, we actually want to allow the branch to change, since
            // the version of the package will of course be an actual version instead of the version called
            // "latest".
            if ('dependencies' !== $item->latest && $post_update_data->version != $item->latest) {
                $new_item = (object) [
                    'name' => $item->name,
                    'version' => $item->version,
                    'latest' => $post_update_data->version,
                ];
                $new_branch_name = Helpers::createBranchName($new_item, $config->shouldUseOnePullRequestPerPackage(), $config);
                $is_an_actual_upgrade = Comparator::greaterThan($post_update_data->version, $item->version);
                $old_item_is_branch = strpos($item->version, 'dev-') === 0;
                $new_item_is_branch = strpos($post_update_data->version, 'dev-') === 0;
                if (!$old_item_is_branch && !$new_item_is_branch && !$is_an_actual_upgrade) {
                    throw new NotUpdatedException('The new version is lower than the installed version');
                }
                if ($branch_name !== $new_branch_name) {
                    $this->log(sprintf('Changing branch because of an unexpected update result. We expected the branch name to be %s but instead we are now switching to %s.', $branch_name, $new_branch_name));
                    $this->switchBranch($new_branch_name, false);
                    $branch_name = $new_branch_name;
                }
            }
            $this->log('Successfully ran command composer update for package ' . $package_name);
            $new_lock_data = json_decode(file_get_contents($this->composerJsonDir . '/composer.lock'));
            $list_item = new UpdateListItem($package_name, $post_update_data->version, $item->version);
            [$changelog_package_name, $changelog_pre_data, $changelog_post_data] = $this->resolveChangelogAlias($package_name, $lockdata, $new_lock_data, $pre_update_data, $post_update_data, $config);
            $changelog_version_from = $version_from;
            $changelog_version_to = $version_to;
            if (!empty($changelog_pre_data->source->reference) && !empty($changelog_post_data->source->reference)) {
                $changelog_version_from = $changelog_pre_data->source->reference;
                $changelog_version_to = $changelog_post_data->source->reference;
            }
            $this->log('Trying to retrieve changelog for ' . $package_name);
            $changelog = null;
            $changed_files = [];
            try {
                $changelog = $this->retrieveChangeLog($changelog_package_name, $lockdata, $changelog_version_from, $changelog_version_to);
                $this->log('Changelog retrieved');
            } catch (\Throwable $e) {
                // If the changelog can not be retrieved, we can live with that.
                $this->log('Exception for changelog: ' . $e->getMessage());
            }
            $repo_url = $this->getRepoUrl($changelog_package_name, $lockdata);
            try {
                $changed_files = $this->retrieveChangedFiles($changelog_package_name, $lockdata, $changelog_version_from, $changelog_version_to);
                $this->log('Changed files retrieved');
            } catch (\Throwable $e) {
                // If the changed files can not be retrieved, we can live with that.
                $this->log('Exception for retrieving changed files: ' . $e->getMessage());
            }
            // Let's try to find all of the tags between those commit shas.
            $release_links = null;
            try {
                $release_links = $this->getReleaseLinks($lockdata, $changelog_package_name, $changelog_pre_data, $changelog_post_data);
            } catch (\Throwable $e) {
                $this->log('Retrieving links to releases failed');
            }
            $comparer = new LockDataComparer($lockdata, $new_lock_data);
            $update_list = $comparer->getUpdateList();
            $prs_named_array = $prs_named->getAllPrsNamed();
            if ($is_security_from_related && !$this->hasUpdatedAnyPackage($update_list, $related_packages_with_alerts)) {
                $this->logNoAlertsAddressed($package_name, $related_packages_with_alerts);
                $security_update = false;
                // The exemption from the concurrent limit for security updates
                // does not apply after all.
                $counts_towards_concurrent_limit = Helpers::countsTowardsConcurrentLimit($global_config, $this->getConcurrentLimitPackageNames($item_object, $package_name_in_composer_json), false);
                // An existing PR is already open, so updating that one does not
                // add to the number of PRs.
                if ($exceeds_limit_as_regular_update && !array_key_exists($branch_name, $prs_named_array)) {
                    $this->logConcurrentThrottled($package_name, (int) $global_config->getNumberOfAllowedPrs());
                    $this->executePostUpdateStep($default_branch, $lock_file_contents, $config);
                    return;
                }
            }
            $pr_params_creator = $this->getPrParamsCreator();
            $body = $pr_params_creator->createBody($item, $post_update_data, $changelog, $security_update, $update_list, $changed_files, $release_links, $repo_url);
            $title = $pr_params_creator->createTitle($item, $post_update_data, $security_update);
            if ($config->getDefaultBranch($security_update)) {
                $this->log('Default target branch branch from config is set to ' . $config->getDefaultBranch($security_update));
                $target_branch = $config->getDefaultBranch($security_update);
            }
            $pr_params = $pr_params_creator->getPrParams($this->forkUser, $this->isPrivate, $this->getSlug(), $branch_name, $body, $title, $target_branch, $config);
            // If an existing PR is missing the fix for a package with an alert, it
            // needs the new code, and not only a new description.
            // With another target branch than the default one, we push if any of
            // the versions differ, so the PR never describes something else than
            // what is in the branch.
            $required_versions = $this->getUpdatedVersions($update_list, $target_branch === $default_branch ? $related_packages_with_alerts : null);
            $is_missing_update = !Helpers::prListsPackageVersions($prs_named_array[$branch_name] ?? [], $required_versions);
            // Check if this new branch name has a pr up-to-date.
            if (!$is_missing_update && !Helpers::shouldUpdatePr($branch_name, $pr_params, $prs_named) && array_key_exists($branch_name, $prs_named_array)) {
                if (!$default_base) {
                    $this->log(sprintf('Skipping %s because a pull request already exists', $item->name), Message::PR_EXISTS, [
                        'package' => $item->name,
                    ]);
                    if ($counts_towards_concurrent_limit) {
                        $this->countPR($item->name);
                    }
                    $pr_id = $prs_named_array[$branch_name]['number'];
                    $this->closeOutdatedPrsForPackage($item->name, $item->version, $config, $pr_id, $prs_named, $target_branch);
                    return;
                }
                // Is the pr up to date?
                $existing_base = $prs_named_array[$branch_name]['base']['sha'];
                if ($existing_base == $default_base || $existing_base == $this->getTargetBase($target_branch, $default_branch, $default_base)) {
                    $this->log(sprintf('Skipping %s because a pull request already exists', $item->name), Message::PR_EXISTS, [
                        'package' => $item->name,
                    ]);
                    if ($counts_towards_concurrent_limit) {
                        $this->countPR($item->name);
                    }
                    $pr_id = $prs_named_array[$branch_name]['number'];
                    $this->closeOutdatedPrsForPackage($item->name, $item->version, $config, $pr_id, $prs_named, $target_branch);
                    return;
                }
            }
            $this->commitFilesForPackage($list_item, $config, $is_require_dev);
            $this->runAuthExport($hostname);
            $this->pushCode($branch_name, $default_base, $lock_file_contents, $default_branch, $is_missing_update, $target_branch);
            $pullRequest = $this->createPullrequest($pr_params);
            if (!empty($pullRequest['html_url'])) {
                $this->log($pullRequest['html_url'], Message::PR_URL, [
                    'package' => $package_name,
                ]);

                Helpers::handleAutoMerge($this->client, $this->logger, $this->slug, $config, $pullRequest, $security_update);
                $this->handleLabels($config, $pullRequest, $security_update);
                if (!empty($pullRequest['number'])) {
                    $this->closeOutdatedPrsForPackage($item->name, $item->version, $config, $pullRequest['number'], $prs_named, $target_branch);
                }
            }
            if ($counts_towards_concurrent_limit) {
                $this->countPR($item->name);
            }
        } catch (NotUpdatedException $e) {
            // Not updated because of the composer command, not the
            // restriction itself. Unless the lock file did not match the data
            // we based the update on, in which case it is not a failed update.
            if (!empty($lock_file_changes)) {
                $this->logLockFileOutOfSync($package_name, $lock_file_changes);
            } elseif ($should_indicate_can_not_update_if_unupdated && isset($package_name) && isset($req_item) && isset($version_to)) {
                $message = sprintf('Package %s with the constraint %s can not be updated to %s.', $package_name, $req_item, $version_to);
                $this->log($message, Message::UNUPDATEABLE, [
                    'package' => $package_name,
                ]);
            } else {
                $why_not_name = $original_name = $item->name;
                $why_not_version = trim($item->latest);
                $not_updated_context = [
                    'package' => $why_not_name,
                ];
                if (!empty($item->child_latest) && !empty($item->child_with_update)) {
                    $why_not_name = $item->child_with_update;
                    $why_not_version = trim($item->child_latest);
                    $not_updated_context['package'] = $why_not_name;
                    $not_updated_context['parent_package'] = $original_name;
                }
                $command = [
                    'composer',
                    'why-not',
                    $why_not_name,
                    $why_not_version,
                ];
                $this->execCommand($command, false);
                $this->log($this->getLastStdErr(), Message::COMMAND, [
                    'command' => implode(' ', $command),
                    'package' => $why_not_name,
                    'type' => 'stderr',
                ]);
                $this->log($this->getLastStdOut(), Message::COMMAND, [
                    'command' => implode(' ', $command),
                    'package' => $why_not_name,
                    'type' => 'stdout',
                ]);
                if (!empty($item->child_with_update)) {
                    $this->log(sprintf("%s was not updated running composer update for direct dependency %s", $item->child_with_update, $package_name), Message::NOT_UPDATED, $not_updated_context);
                } else {
                    $this->log("$package_name was not updated running composer update", Message::NOT_UPDATED, $not_updated_context);
                }
            }
        } catch (ValidationFailedException $e) {
            // @todo: Do some better checking. Could be several things, this.
            $this->handlePossibleUpdatePrScenario($e, $branch_name, $pr_params, $prs_named, $config, $security_update);
            // If it failed validation because it already exists, we also want to make sure all outdated PRs are
            // closed.
            $prs_named_array = $prs_named->getAllPrsNamed();
            if (!empty($prs_named_array[$branch_name]['number'])) {
                if ($counts_towards_concurrent_limit) {
                    $this->countPR($item->name);
                }
                $this->closeOutdatedPrsForPackage($item->name, $item->version, $config, $prs_named_array[$branch_name]['number'], $prs_named, $target_branch);
            }
        } catch (\Gitlab\Exception\RuntimeException $e) {
            $this->handlePossibleUpdatePrScenario($e, $branch_name, $pr_params, $prs_named, $config, $security_update);
            $prs_named_array = $prs_named->getAllPrsNamed();
            if (!empty($prs_named_array[$branch_name]['number'])) {
                if ($counts_towards_concurrent_limit) {
                    $this->countPR($item->name);
                }
                $this->closeOutdatedPrsForPackage($item->name, $item->version, $config, $prs_named_array[$branch_name]['number'], $prs_named, $target_branch);
            }
        } catch (ComposerUpdateProcessFailedException $e) {
            $this->log('Caught an exception: ' . $e->getMessage(), 'error');
            $this->log($e->getErrorOutput(), Message::COMMAND, [
                'type' => 'exit_code_output',
                'package' => $package_name,
            ]);
        } catch (\Throwable $e) {
            // @todo: Should probably handle this in some way.
            $this->log('Caught an exception: ' . $e->getMessage(), 'error', [
                'package' => $package_name,
            ]);
        }
        $this->executePostUpdateStep($default_branch, $lock_file_contents, $config);
    }

    /**
     * Finds packages where the lock file has moved on from our update data.
     *
     * The update data (composer outdated, security advisories and so on) is
     * based on the lock data we installed from. If the lock file on disk has
     * another version of a package than that, it was changed by something else
     * than this update. For example the default branch already having the
     * update. If composer then reports that nothing was updated, it is not
     * really a failed update.
     *
     * @param string[] $packages
     * @param mixed $lockdata
     *
     * @return string[]
     *   A description of each package that does not match.
     */
    protected function getLockFileChangesSinceUpdateCheck(array $packages, $lockdata) : array
    {
        $current_lock_contents = @file_get_contents($this->composerJsonDir . '/composer.lock');
        if (!$current_lock_contents || !$lockdata) {
            return [];
        }
        try {
            $current_lock = ComposerLockData::createFromString($current_lock_contents);
            $expected_lock = ComposerLockData::createFromString(json_encode($lockdata));
        } catch (\Throwable $e) {
            return [];
        }
        $changed = [];
        foreach ($packages as $package) {
            try {
                $expected = $expected_lock->getPackageData($package);
                $current = $current_lock->getPackageData($package);
            } catch (\Throwable $e) {
                continue;
            }
            $expected_reference = $expected->source->reference ?? null;
            $current_reference = $current->source->reference ?? null;
            if ($expected->version !== $current->version) {
                $changed[] = sprintf('%s (expected %s, found %s)', $package, $expected->version, $current->version);
            } elseif ($expected_reference !== $current_reference) {
                $changed[] = sprintf('%s (expected %s at %s, found %s at %s)', $package, $expected->version, $expected_reference, $current->version, $current_reference);
            }
        }
        return $changed;
    }

    /**
     * @param string[] $lock_file_changes
     */
    protected function logLockFileOutOfSync(string $update_name, array $lock_file_changes) : void
    {
        $this->log(sprintf('Skipping %s since the lock file did not match the data the update check was based on: %s. The default branch has probably been updated since the update check started.', $update_name, implode(', ', $lock_file_changes)));
    }

    protected function executePostUpdateStep($default_branch, $lock_file_contents, Config $config)
    {
        $this->log('Checking out default branch - ' . $default_branch);
        $checkout_default_exit_code = $this->execCommand(['git', 'checkout', $default_branch], false);
        if ($checkout_default_exit_code) {
            $this->log($this->getLastStdErr());
            throw new \Exception('There was an error trying to check out the default branch. The process ended with exit code ' . $checkout_default_exit_code);
        }
        // Also do a git checkout of the files, since we want them in the state they were on the default branch
        $this->execCommand(['git', 'checkout', '.'], false);
        // Re-do composer install to make output better, and to make the lock file actually be there for
        // consecutive updates, if it is a project without it.
        if (!$lock_file_contents) {
            $this->execCommand(['rm', 'composer.lock']);
        }
        try {
            $this->doComposerInstall($config);
        } catch (\Throwable $e) {
            $this->log('Rolling back state on the default branch was not successful. Subsequent updates may be affected');
        }
    }

    /**
     * Get the names of the packages, other than the item itself, an update
     * is done for.
     *
     * With allow_update_indirect_with_direct the update item is the direct
     * dependency, while the packages actually being updated are its indirect
     * dependencies (the children). For a group, this is all of the packages in
     * the group, and their children.
     *
     * @return string[]
     */
    protected function getRelatedPackageNames(UpdateItemInterface $item) : array
    {
        $raw_items = [];
        if ($item instanceof IndividualUpdateItem) {
            $raw_items[] = $item->getRawData();
        } elseif ($item instanceof GroupUpdateItem) {
            $raw_items = $item->getData();
        }
        $names = [];
        foreach ($raw_items as $raw) {
            if ($item instanceof GroupUpdateItem && !empty($raw->name) && is_string($raw->name)) {
                $names[] = $raw->name;
            }
            $children = $raw->children_with_update ?? [];
            if (!is_array($children)) {
                $children = [];
            }
            if (empty($children) && !empty($raw->child_with_update)) {
                $children = [$raw->child_with_update];
            }
            foreach ($children as $child) {
                if (is_string($child) && $child !== '') {
                    $names[] = $child;
                }
            }
        }
        if ($item instanceof IndividualUpdateItem) {
            $names = array_diff($names, [$item->getPackageName()]);
        }
        return array_values(array_unique($names));
    }

    /**
     * @param UpdateListItem[] $update_list
     * @param string[] $package_names
     */
    protected function hasUpdatedAnyPackage(array $update_list, array $package_names) : bool
    {
        foreach ($update_list as $update) {
            if (in_array($update->getPackageName(), $package_names, true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string[] $packages_with_alerts
     */
    private function logNoAlertsAddressed(string $name, array $packages_with_alerts) : void
    {
        $this->log(sprintf('None of the packages with security alerts (%s) were changed by updating %s. Treating it as a regular update', implode(', ', $packages_with_alerts), $name));
    }

    /**
     * Get the new versions in an update, keyed by package name.
     *
     * @param UpdateListItem[] $update_list
     * @param string[]|null $package_names
     *   Only include these packages. Use null to include all of them.
     *
     * @return array<string, string>
     */
    protected function getUpdatedVersions(array $update_list, ?array $package_names = null) : array
    {
        $versions = [];
        foreach ($update_list as $update) {
            if ($update->isRemoved()) {
                continue;
            }
            if ($package_names === null || in_array($update->getPackageName(), $package_names, true)) {
                $versions[$update->getPackageName()] = $update->getNewVersion();
            }
        }
        return $versions;
    }

    /**
     * Filter the package names to the ones that have security alerts.
     *
     * @param string[] $package_names
     * @param array<string, mixed> $alerts
     * @param \stdClass $cdata
     *
     * @return string[]
     */
    protected function getPackagesWithAlerts(array $package_names, array $alerts, $cdata) : array
    {
        return array_values(array_filter($package_names, function ($package_name) use ($alerts, $cdata) {
            if (isset($alerts[$package_name])) {
                return true;
            }
            try {
                $name_in_composer_json = Helpers::getComposerJsonName($cdata, $package_name, $this->composerJsonDir);
            } catch (\Exception $e) {
                return false;
            }
            return isset($alerts[$name_in_composer_json]);
        }));
    }

    /**
     * Log when an update is created to fix indirect dependencies.
     *
     * With allow_update_indirect_with_direct the update item is the direct
     * dependency, while the security alert might be for the indirect one. The
     * update is then treated as a security update.
     *
     * @param array<string, mixed> $alerts
     * @param \stdClass $cdata
     */
    protected function logIndirectSecurityReasons(UpdateItemInterface $item, array $alerts, bool $security_update, $cdata) : void
    {
        if (!$item instanceof IndividualUpdateItem) {
            return;
        }
        $children = $this->getRelatedPackageNames($item);
        if (empty($children)) {
            return;
        }
        $children_with_alerts = $this->getPackagesWithAlerts($children, $alerts, $cdata);
        $this->log(sprintf(
            'Update of %s is done to update the indirect dependencies %s. Of these, %s have security alerts. The update is treated as a %s update',
            $item->getPackageName(),
            implode(', ', $children),
            $children_with_alerts ? implode(', ', $children_with_alerts) : 'none',
            $security_update ? 'security' : 'regular (non-security)'
        ));
    }

    protected function handleLabels(Config $config, $pullRequest, $security_update = false) : void
    {
        if (!Helpers::hasAgencyOrEnterpriseRole($this->projectData)) {
            if ($config->getLabels() || ($security_update && $config->getLabelsSecurity())) {
                $this->log('Not adding labels to the PR, since the project does not have an agency or enterprise role');
            }
            return;
        }
        Helpers::handleLabels($this->getPrClient(), $this->getLogger(), $this->slug, $config, $pullRequest, $security_update);
    }

    protected function handlePossibleUpdatePrScenario(\Exception $e, $branch_name, $pr_params, NamedPrs $prs_named_obj, Config $config, $security_update = false)
    {
        $prs_named = $prs_named_obj->getAllPrsNamed();
        $this->log('Had a problem with creating the pull request: ' . $e->getMessage(), 'error');
        if (Helpers::shouldUpdatePr($branch_name, $pr_params, $prs_named_obj)) {
            $this->log('Will try to update the PR based on settings.');
            $this->getPrClient()->updatePullRequest($this->slug, $prs_named[$branch_name]['number'], $pr_params);
        }
        if (!empty($prs_named[$branch_name])) {
            Helpers::handleAutoMerge($this->client, $this->logger, $this->slug, $config, $prs_named[$branch_name], $security_update);
            $this->handleLabels($config, $prs_named[$branch_name], $security_update);
        }
    }

    /**
     * @return UpdateItemInterface[]
     */
    protected function convertDataToDto(array $data) : array
    {
        $new_items = [];
        foreach ($data as $item) {
            $new_items[] = new IndividualUpdateItem($item);
        }
        return $new_items;
    }

    /**
     * @param UpdateItemInterface[] $items
     * @return GroupUpdateItem[]
     */
    public static function createGroups(array $items, Config $config) : array
    {
        /** @var GroupUpdateItem[] $groups */
        $groups = [];
        $rules = $config->getRules();
        foreach ($items as $item) {
            if (!$item instanceof IndividualUpdateItem) {
                continue;
            }
            foreach ($rules as $rule) {
                $matches = $config->getMatcherFactory()->hasMatches($rule, $item->getPackageName());
                if (!$matches) {
                    continue;
                }
                // Well alright then. Let's create a group of it.
                $group = new GroupUpdateItem($rule, $item->getRawData(), $config);
                // We don't need multiple groups of the same rule. So create a
                // hash of it and use it as the key.
                $hash = md5(json_encode($rule));
                if (empty($groups[$hash])) {
                    $groups[$hash] = $group;
                    continue;
                }
                $groups[$hash]->addData($item->getRawData());
            }
        }
        return $groups;
    }

    protected function getPrParamsCreator() : PrParamsCreator
    {
        $pr_params_creator = new PrParamsCreator($this->messageFactory, $this->projectData);
        $pr_params_creator->setAssigneesAllowed($this->assigneesAllowed);
        $pr_params_creator->setLogger($this->getLogger());
        return $pr_params_creator;
    }

    protected function getUpdater(string $package_name) : Updater
    {
        return $this->configureUpdater(new Updater($this->getCwd(), $package_name));
    }

    protected function getGroupUpdater(string $package_name) : GroupUpdater
    {
        return $this->configureUpdater(new GroupUpdater($this->getCwd(), $package_name));
    }

    /**
     * @template T of Updater
     *
     * @param T $updater
     *
     * @return T
     */
    private function configureUpdater(Updater $updater) : Updater
    {
        $cosy_logger = new CosyLogger();
        $cosy_factory_wrapper = new ProcessFactoryWrapper();
        $cosy_factory_wrapper->setExecutor($this->executer);
        $cosy_logger->setLogger($this->getLogger());
        $updater->setLogger($cosy_logger);
        $updater->setProcessFactory($cosy_factory_wrapper);
        return $updater;
    }
}
