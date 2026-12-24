<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test for commit message type conventional commits for dev dependencies.
 */
class CommitMessageConventionalDevTest extends CommitMessageTest
{
    protected ?string $composerAssetFiles = 'composer-conventional-dev';

    protected function getCorrectCommit() : string
    {
        return 'git commit composer.json composer.lock -m build(deps-dev): Update psr/log from 1.0.0 to 1.0.2';
    }
}
