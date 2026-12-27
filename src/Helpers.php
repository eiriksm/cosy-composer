<?php

namespace eiriksm\CosyComposer;

use eiriksm\CosyComposer\Providers\NamedPrs;
use Psr\Log\LoggerInterface;
use Violinist\Config\Config;
use Violinist\ProjectData\ProjectData;
use Violinist\Slug\Slug;

class Helpers
{
    const AGENCY_OR_ENTERPRISE_ROLES = [
        'agency',
        'enterprise',
    ];

    public static function createBranchNameForGroup(\stdClass $rule, Config $config) : string
    {
        // Resolve the config for this group rule, so that a branch_prefix set
        // in the group rule's own config takes precedence over the global one.
        // If the rule does not set a branch_prefix, this falls back to the
        // global branch_prefix.
        $rule_config = $config->getConfigForRuleObject($rule);
        if (!empty($rule->slug)) {
            return self::createBranchNameFromNameAndConfig($rule->slug, $rule_config);
        }
        // Create a slug based on the name. To do that, we lowercase it, and
        // remove all the characters that are not a-z.
        $name = preg_replace('/[^a-z]+/', '', strtolower($rule->name));
        return self::createBranchNameFromNameAndConfig($name, $rule_config);
    }

    /**
     * @return string[]
     */
    public static function createComposerOutdatedCommandFromConfig(Config $config, bool $direct_only = false) : array
    {
        $composer_outdated_command = [
            'composer',
            'outdated',
            '--format=json',
            '--no-interaction',
        ];
        if ($direct_only) {
            $composer_outdated_command[] = '--direct';
        }
        switch ($config->getComposerOutdatedFlag()) {
            case 'patch':
                $composer_outdated_command[] = '--patch-only';
                break;
            case 'major-only':
                $composer_outdated_command[] = '--major-only';
                break;
            case 'major':
                // No extra flag needed.
                break;
            case 'minor':
            default:
                $composer_outdated_command[] = '--minor-only';
                break;
        }
        return $composer_outdated_command;
    }

    /**
     * Helper to create branch name.
     *
     * @param \stdClass $item
     * @param bool $one_per_package
     * @param Config|null $config
     */
    public static function createBranchName($item, $one_per_package = false, $config = null) : string
    {
        if ($one_per_package) {
            $name = sprintf('violinist%s', self::createBranchNameFromVersions($item->name, '', ''));
            if ($config) {
                /** @var Config $config */
                return self::createBranchNameFromNameAndConfig($name, $config);
            }
            return $name;
        }
        return self::createBranchNameFromVersions($item->name, $item->version, $item->latest, $config);
    }

    public static function createBranchNameFromNameAndConfig(string $name, Config $config) : string
    {
        return sprintf('%s%s', $config->getBranchPrefix(), $name);
    }

    public static function stripGitSuffix(string $url) : string
    {
        return preg_replace('/\.git$/', '', $url);
    }

    const COMMIT_MESSAGE_SEPARATOR = '------';

    /**
     * @return non-empty-string
     */
    public static function getCommitMessageSeparator() : string
    {
        return self::COMMIT_MESSAGE_SEPARATOR;
    }

    /**
     * @param string $package
     * @param string $version_from
     * @param string $version_to
     * @param Config|null $config
     */
    public static function createBranchNameFromVersions($package, $version_from, $version_to, $config = null) : string
    {
        $item_string = sprintf('%s%s%s', $package, $version_from, $version_to);
        // @todo: Fix this properly.
        $result = preg_replace('/[^a-zA-Z0-9]+/', '', $item_string);
        $prefix = '';
        if ($config) {
            /** @var Config $config */
            $prefix = $config->getBranchPrefix();
        }
        return $prefix.$result;
    }

    /**
     * @param \stdClass $cdata
     * @param string $name
     * @param string|null $tmp_dir
     */
    public static function getComposerJsonName($cdata, $name, $tmp_dir) : string
    {
        if (!empty($cdata->{'require-dev'}->{$name})) {
            return $name;
        }
        if (!empty($cdata->require->{$name})) {
            return $name;
        }
        // If we can not find it, we have to search through the names, and try to normalize them. They could be in the
        // wrong casing, for example.
        $possible_types = [
            'require',
            'require-dev',
        ];
        foreach ($possible_types as $type) {
            if (empty($cdata->{$type})) {
                continue;
            }
            foreach ($cdata->{$type} as $package => $version) {
                if (strtolower($package) == strtolower($name)) {
                    return $package;
                }
            }
        }
        if (!empty($cdata->extra->{"merge-plugin"})) {
            $keys = [
                'include',
                'require',
            ];
            foreach ($keys as $key) {
                if (isset($cdata->extra->{"merge-plugin"}->{$key})) {
                    foreach ($cdata->extra->{"merge-plugin"}->{$key} as $extra_json) {
                        $files = glob(sprintf('%s/%s', $tmp_dir, $extra_json));
                        if (!$files) {
                            continue;
                        }
                        foreach ($files as $file) {
                            $contents = @file_get_contents($file);
                            if (!$contents) {
                                continue;
                            }
                            $json = @json_decode($contents);
                            if (!$json) {
                                continue;
                            }
                            try {
                                return self::getComposerJsonName($json, $name, $tmp_dir);
                            } catch (\Exception $e) {
                              // Fine.
                            }
                        }
                    }
                }
            }
        }
        throw new \Exception('Could not find ' . $name . ' in composer.json.');
    }

    /**
     * @param \stdClass $cdata
     * @param string|null $tmp_dir
     */
    public static function getComposerJsonNameOrFallback($cdata, string $name, $tmp_dir) : string
    {
        try {
            return self::getComposerJsonName($cdata, $name, $tmp_dir);
        } catch (\Exception $e) {
            return $name;
        }
    }

    /**
     * Whether a security update may be created past a reached concurrent limit.
     *
     * For a group, pass the config of its rule, since the rule can set
     * allow_security_updates_on_concurrent_limit.
     */
    public static function securityUpdateBypassesConcurrentLimit(Config $config, bool $security_update) : bool
    {
        return $security_update && $config->shouldAllowSecurityUpdatesOnConcurrentLimit();
    }

    /**
     * Security updates allowed through a reached limit, and packages configured
     * to bypass the limit, should never eat into the shared concurrent limit
     * budget themselves. Otherwise they could still end up blocking a package
     * that is not exempt from the limit, which would defeat the purpose of the
     * exemption.
     *
     * @param string[] $package_names
     * @param bool $security_bypasses_limit
     *   The result of securityUpdateBypassesConcurrentLimit(). Pass false to
     *   ask whether the update counts as a regular update.
     */
    public static function countsTowardsConcurrentLimit(Config $config, array $package_names, bool $security_bypasses_limit) : bool
    {
        if (!$config->getNumberOfAllowedPrs()) {
            return true;
        }
        if ($security_bypasses_limit) {
            return false;
        }
        return self::getConcurrentLimitBypassPackage($config, $package_names) === null;
    }

    /**
     * @param string[] $package_names
     */
    public static function getConcurrentLimitBypassPackage(Config $config, array $package_names) : ?string
    {
        foreach ($package_names as $package_name) {
            if ($config->shouldBypassConcurrentLimitForPackage($package_name)) {
                return $package_name;
            }
        }
        return null;
    }

    /**
     * @param string $branch_name
     * @param array<string, mixed> $pr_params
     */
    public static function shouldUpdatePr($branch_name, $pr_params, NamedPrs $prs_named_obj) : bool
    {
        $prs_named = $prs_named_obj->getAllPrsNamed();
        if (empty($branch_name)) {
            return false;
        }
        if (empty($pr_params)) {
            return false;
        }
        if (!empty($prs_named[$branch_name]['title']) && $prs_named[$branch_name]['title'] != $pr_params['title']) {
            return true;
        }
        if (array_key_exists('body', $prs_named[$branch_name] ?? []) && !empty($pr_params['body'])) {
            if (trim((string) $prs_named[$branch_name]['body']) != trim($pr_params['body'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if the body of a PR lists all of the packages at these versions.
     *
     * If the PR data has no body at all, there is nothing to compare with, so
     * the PR is then assumed to be complete. A body that is empty, on the other
     * hand, does not list anything.
     *
     * @param array<string, mixed> $pr
     * @param array<string, string> $versions
     *   Versions, keyed by package name.
     */
    public static function prListsPackageVersions(array $pr, array $versions) : bool
    {
        if (!array_key_exists('body', $pr)) {
            return true;
        }
        foreach ($versions as $name => $version) {
            $quoted_name = preg_quote($name, '/');
            $quoted_version = preg_quote($version, '/');
            // Either the list used for a single package, or the summary table
            // used for groups.
            $pattern = sprintf('/^(- %1$s: %2$s(\s|$)|\| %1$s \| `[^`]*` \| `%2$s` \|)/m', $quoted_name, $quoted_version);
            if (!preg_match($pattern, (string) $pr['body'])) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param array<string, mixed> $pullRequest
     * @param bool $security_update
     */
    public static function handleAutoMerge(ProviderInterface $client, LoggerInterface $logger, Slug $slug, Config $config, $pullRequest, $security_update = false) : void
    {
        if ($config->shouldAutoMerge($security_update)) {
            $logger->log('info', 'Config indicated automerge should be enabled, Trying to enable automerge');
            try {
                $result = $client->enableAutomerge($pullRequest, $slug, $config->getAutomergeMethod($security_update));
            } catch (\Throwable $e) {
                $logger->log('info', sprintf('Enabling automerge failed with an exception: %s', $e->getMessage()));
                return;
            }
            if (!$result) {
                $logger->log('info', 'Enabling automerge failed.');
            }
        }
    }

    public static function hasAgencyOrEnterpriseRole(?ProjectData $project) : bool
    {
        if ($project && $project->getRoles()) {
            foreach ($project->getRoles() as $role) {
                if (in_array($role, self::AGENCY_OR_ENTERPRISE_ROLES)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $pullRequest
     * @param bool $security_update
     */
    public static function handleLabels(ProviderInterface $client, LoggerInterface $logger, Slug $slug, Config $config, $pullRequest, $security_update = false) : void
    {
        $labels = $config->getLabels();
        if ($security_update) {
            $labels = array_merge($labels, $config->getLabelsSecurity());
        }
        if (empty($labels)) {
            $logger->log('info', sprintf('No labels to add to the PR (labels: %s, labels_security: %s, security update: %s)', json_encode($config->getLabels()), json_encode($config->getLabelsSecurity()), $security_update ? 'yes' : 'no'));
            return;
        }
        $logger->log('info', sprintf('Trying to add labels to PR: %s (security update: %s)', implode(', ', $labels), $security_update ? 'yes' : 'no'));
        $result = $client->addLabels($pullRequest, $slug, $labels);
        if (!$result) {
            $logger->log('info', 'Error adding labels');
        } else {
            $logger->log('info', 'Labels added successfully');
        }
    }
}
