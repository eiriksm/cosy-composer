<?php

namespace eiriksm\CosyComposer\Updater;

use eiriksm\CosyComposer\Providers\NamedPrs;
use Violinist\Config\Config;

interface UpdaterInterface
{
    /**
     * @param \stdClass[] $data
     * @param \stdClass $lockdata
     * @param \stdClass $cdata
     * @param bool $one_pr_per_dependency
     * @param string|null $default_base
     * @param string $hostname
     * @param string $default_branch
     * @param array<string, mixed> $alerts
     * @param string[] $is_allowed_out_of_date_pr
     *
     * @return void
     */
    public function handleUpdate($data, $lockdata, $cdata, $one_pr_per_dependency, $initial_lock_file_data, NamedPrs $prs_named, $default_base, $hostname, $default_branch, $alerts, $is_allowed_out_of_date_pr, Config $config);
}
