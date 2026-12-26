<?php

namespace eiriksm\CosyComposer\Providers;

use eiriksm\CosyComposer\Helpers;
use Symfony\Component\Yaml\Yaml;

class NamedPrs
{
    private $prs = [];
    private $knownPackagePrs = [];

    /**
     * Group PRs, as a list of ['packages' => string[], 'pr' => array].
     *
     * @var array<int, array{packages: string[], pr: array<string, mixed>}>
     */
    private $knownGroupPrs = [];

    /**
     * @param array<string, mixed>[] $prs
     */
    public static function createFromArray(array $prs) : NamedPrs
    {
        $value = new self();
        foreach ($prs as $pr) {
            $value->addFromPrData($pr);
        }
        return $value;
    }

    /**
     * @param array<string, mixed> $pr
     */
    public function addFromPrData(array $pr) : void
    {
        $this->prs[$pr['head']['ref']] = $pr;
    }

    /**
     * @param array<string, mixed> $pr_data
     */
    public function addFromCommit(string $commit_message, array $pr_data) : void
    {
        // Try to parse the commit message to find a package name. It's
        // formatted like this:
        // Commit subject
        // ------ (separator from Helpers::getCommitMessageSeparator)
        // Yaml of update data.
        if (strpos($commit_message, Helpers::getCommitMessageSeparator()) === false) {
            return;
        }
        try {
            [$_discard, $data] = explode(Helpers::getCommitMessageSeparator(), $commit_message);
            $yaml = Yaml::parse($data);
            if (($yaml["violinist_metadata"]["type"] ?? null) === 'group' && is_array($yaml["update_data"] ?? null)) {
                $this->addGroupPr($yaml["update_data"], $pr_data);
                return;
            }
            if (!empty($yaml["update_data"]["package"]) && is_string($yaml["update_data"]["package"])) {
                // An update request that replaced one that was still open
                // records when the first of them was opened.
                if (isset($yaml["violinist_metadata"]["open_since"])) {
                    $pr_data['open_since'] = $yaml["violinist_metadata"]["open_since"];
                }
                if (empty($this->knownPackagePrs[$yaml["update_data"]["package"]])) {
                    $this->knownPackagePrs[$yaml["update_data"]["package"]] = [];
                }
                $this->knownPackagePrs[$yaml["update_data"]["package"]][] = $pr_data;
            }
        } catch (\Throwable $e) {
            // Not possible then, I guess.
        }
    }

    /**
     * @param array<mixed> $update_data
     * @param array<string, mixed> $pr_data
     */
    protected function addGroupPr(array $update_data, array $pr_data) : void
    {
        $packages = [];
        foreach ($update_data as $item) {
            if (is_array($item) && !empty($item['package']) && is_string($item['package'])) {
                $packages[] = $item['package'];
            }
        }
        $packages = array_values(array_unique($packages));
        if (empty($packages)) {
            return;
        }
        $this->knownGroupPrs[] = [
            'packages' => $packages,
            'pr' => $pr_data,
        ];
    }

    /**
     * @return array<int, array{packages: string[], pr: array<string, mixed>}>
     */
    public function getKnownGroupPrs() : array
    {
        return $this->knownGroupPrs;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function getAllPrsNamed() : array
    {
        $named = [];
        foreach ($this->prs as $name => $pr) {
            $named[$name] = $pr;
        }
        // Also add the known package PRs.
        foreach ($this->knownPackagePrs as $package => $prs) {
            foreach ($prs as $pr) {
                $named[$pr['head']['ref']] = $pr;
            }
        }
        foreach ($this->knownGroupPrs as $group_pr) {
            if (isset($group_pr['pr']['head']['ref'])) {
                $named[$group_pr['pr']['head']['ref']] = $group_pr['pr'];
            }
        }
        return $named;
    }

    /**
     * @return string[]
     */
    public function getKnownPackageNames() : array
    {
        return array_keys($this->knownPackagePrs);
    }

    /**
     * @return array<string, mixed>[]
     */
    public function getPrsFromPackage(string $package) : array
    {
        $relevant_prs = [];
        // First see if its in the known package Prs.
        if (!empty($this->knownPackagePrs[$package])) {
            $relevant_prs = $this->knownPackagePrs[$package];
        }
        return $relevant_prs;
    }

    /**
     * When the package got the first of the update requests that are open now.
     *
     * Uses the creation time of each open update request for the package, or
     * the open_since time from its commit metadata when it replaced one that
     * was still open. Null when the package has no open update request with
     * a usable time.
     */
    public function getOpenSinceForPackage(string $package) : ?\DateTimeImmutable
    {
        $open_since = null;
        foreach ($this->getPrsFromPackage($package) as $pr) {
            foreach ([$pr['open_since'] ?? null, $pr['created_at'] ?? null] as $value) {
                $date = self::createDate($value);
                if ($date && (!$open_since || $date < $open_since)) {
                    $open_since = $date;
                }
            }
        }
        return $open_since;
    }

    /**
     * @param mixed $value
     *   A date string, or a Unix timestamp (YAML reads an unquoted date as
     *   one).
     */
    private static function createDate($value) : ?\DateTimeImmutable
    {
        if (is_int($value)) {
            return new \DateTimeImmutable('@' . $value);
        }
        if (!is_string($value) || $value === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value);
        } catch (\Exception $e) {
            return null;
        }
    }
}
