<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\Gitlab;
use eiriksm\CosyComposer\Providers\NamedPrs;
use Violinist\Slug\Slug;

class FakeGitlab extends Gitlab
{

    /**
     * @return FakeGitlabClient
     */
    public function getClient() : \Gitlab\Client
    {
        return $this->client;
    }

    public function getdefaultBranch($slug) : string
    {
        return 'main';
    }

    public function getDefaultBase(Slug $slug, $default_branch) : string
    {
        return 'abab';
    }

    public function getDefaultBaseTimestamp(Slug $slug, string $default_branch) : ?string
    {
        return null;
    }

    public function getPrsNamed(Slug $slug): NamedPrs
    {
        return NamedPrs::createFromArray([
            'drushdrush9721036' => [
                'base' => [
                    'sha' => 'fefe',
                ],
                'number' => 123,
                'title' => 'Not update drush, thats for sure. This will trigger an update of the PR',
                'head' => [
                    'ref' => 'drushdrush9721036',
                ],
            ],
        ]);
    }

    /**
     * @return string[]
     */
    public function getBranchesFlattened(Slug $slug) : array
    {
        return ['drushdrush9721036'];
    }
}
