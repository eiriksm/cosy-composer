<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\NamedPrs;
use Github\Exception\ValidationFailedException;
use Violinist\Slug\Slug;

/**
 * Test for branch prefix with one_per option set.
 *
 * Plus if the dependency was updated to something else than we expect it. Then let's use the same expected branch then
 * as well.
 */
class BranchPrefixOnePerUnexpectedUpdateButdoesNotNeedUpdateTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.3';
    protected ?string $composerAssetFiles = 'composerbranch.one_per';

    public function testBranchPrefixUsedAndOnePer() : void
    {
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Skipping psr/log because a pull request already exists', $this->cosy);
    }

    /**
     * @return array<string, mixed>
     */
    protected function createPullRequest(Slug $slug, array $params) : array
    {
        throw new ValidationFailedException();
    }

    protected function getPrsNamed() : NamedPrs
    {
        return NamedPrs::createFromArray([
            'my_prefixviolinistpsrlog' => [
                'number' => 12345,
                'head' => [
                    'ref' => 'my_prefixviolinistpsrlog',
                ],
                'base' => [
                    'sha' => '123',
                ],
                'title' => 'Update psr/log from 1.0.0 to 1.1.4',
                'body' => 'If you have a high test coverage index, and your tests for this pull request are passing, it should be both safe and recommended to merge this update.

### Updated packages

Some times an update also needs new or updated dependencies to be installed. Even if this branch is for updating one dependency, it might contain other installs or updates. All of the updates in this branch can be found here:

- psr/log: 1.1.4 (updated from 1.0.0)


### Changelog

Here is a list of changes between the version you use, and the version this pull request updates to:

Could not retrieve changelog. See the [project page](https://github.com/php-fig/log) for more information.

### Working with this branch

If you find you need to update the codebase to be able to merge this branch (for example update some tests or rebuild some assets), please note that violinist will force push to this branch to keep it up to date. This means you should not work on this branch directly, since you might lose your work. [Read more about branches created by violinist.io here](https://docs.violinist.io/introduction/branches/).

***
This is an automated pull request from [Violinist](https://violinist.io/): Continuously and automatically monitor and update your composer dependencies. Have ideas on how to improve this message? All violinist messages are open-source, and [can be improved here](https://github.com/violinist-dev/violinist-messages).
',
            ],
        ]);
    }
}
