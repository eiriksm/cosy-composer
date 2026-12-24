<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test for commit message type conventional commits.
 */
class CommitMessageConventionalTest extends CommitMessageTest
{
    protected ?string $composerAssetFiles = 'composer-commit-conventional';

    protected function getCorrectCommit() : string
    {
        return 'git commit composer.json composer.lock -m build(deps): Update psr/log from 1.0.0 to 1.0.2';
    }
}
