<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\TokenChooser;
use PHPUnit\Framework\TestCase;

class TokenChooserTest extends TestCase
{
    /**
     * Test the chooser.
     *
     * @dataProvider tokenChooserProvider
     */
    public function testTokenChooser($main_url, $main_token, $check_url, $extra_tokens, $expected) : void
    {
        $chooser = new TokenChooser($main_url);
        // Let's test using both setters, and the constructor.
        if ($main_token) {
            $chooser->setUserToken($main_token);
        }
        $chooser->addTokens($extra_tokens);
        $result = $chooser->getChosenToken($check_url);
        self::assertEquals($expected, $result);
        // Now directly with constructor.
        $chooser = new TokenChooser($main_url, $main_token, $extra_tokens);
        self::assertEquals($expected, $chooser->getChosenToken($check_url));
    }

    /**
     * @return array<int, array{string, ?string, string, array<string, string>, ?string}>
     */
    public static function tokenChooserProvider() : array
    {
        return [
            [
                'https://example.com/user/repo',
                'main_token',
                'https://example.com/user2/repo2',
                [],
                'main_token',
            ],
            [
                'https://example.com/user/repo',
                'main_token',
                'https://example2.com/user/repo',
                [
                    'example2.com' => 'extra_token',
                ],
                'extra_token',
            ],
            [
                'https://example.com/user/repo',
                null,
                'https://example2.com/user/repo',
                [],
                null,
            ],
            [
                'https://www.bitbucket.org/user/repo',
                'main_token',
                'https://bitbucket.org/user/repo',
                [
                    'bitbucket.org' => 'extra_token',
                ],
                'main_token',
            ],
            [
                // Invalid project URL, so the main token is never used. The
                // extra token is configured for the host, so that one is.
                'www.github.com/user/repo',
                'main_token',
                'https://bitbucket.org/user/repo',
                [
                    'bitbucket.org' => 'extra_token',
                ],
                'extra_token',
            ],
            [
                'www.bitbucket.org/user/repo',
                null,
                'https://bitbucket.org/user/repo',
                [
                    'bitbucket.org' => 'extra_token',
                ],
                'extra_token',
            ],
            [
                // No matches, so no token at all.
                'https://www.bitbucket.org/user/repo',
                'main_token',
                'https://bitbucketnotatall.org/user/repo',
                [
                    'bitbucket.org' => 'extra_token',
                ],
                null,
            ],
            [
                'https://www.bitbucket.org/user/repo',
                null,
                'https://bitbucketnotatall.org/user/repo',
                [
                    'bitbucket.org' => 'extra_token',
                ],
                null,
            ],
            [
                // A dependency on some other host must never get the project
                // token, also when there are no other tokens configured.
                'https://github.com/user/repo',
                'main_token',
                'http://127.0.0.1:8099/repo.git',
                [],
                null,
            ],
            [
                'https://gitlab.com/user/repo',
                'main_token',
                'https://git.example.com/vendor/package.git',
                [],
                null,
            ],
            [
                // Host names that merely contain the project host.
                'https://github.com/user/repo',
                'main_token',
                'https://github.com.evil.example/vendor/package.git',
                [],
                null,
            ],
            [
                'https://github.com/user/repo',
                'main_token',
                'https://github.com@evil.example/vendor/package.git',
                [],
                null,
            ],
            [
                'https://github.com/user/repo',
                'main_token',
                'https://evil.example/github.com/package.git',
                [],
                null,
            ],
            [
                'https://example.com/user/repo',
                'main_token',
                'https://example2.com.evil.example/user/repo',
                [
                    'example2.com' => 'extra_token',
                ],
                null,
            ],
            [
                // scp-like URLs on the project host get the token.
                'https://github.com/user/repo',
                'main_token',
                'git@github.com:vendor/package.git',
                [],
                'main_token',
            ],
            [
                // ...but not on any other host.
                'https://github.com/user/repo',
                'main_token',
                'git@evil.example:vendor/package.git',
                [],
                null,
            ],
            [
                'https://github.com/user/repo',
                'main_token',
                'evil.example:vendor/package.git',
                [],
                null,
            ],
            [
                // Case and www. on the big hosts do not matter.
                'https://github.com/user/repo',
                'main_token',
                'https://WWW.GitHub.com/vendor/package',
                [],
                'main_token',
            ],
            [
                // Self hosted, same host as the project.
                'https://gitlab.company.com/group/project',
                'main_token',
                'https://gitlab.company.com/group/dependency.git',
                [
                    'github.com' => 'github_token',
                ],
                'main_token',
            ],
            [
                'https://gitlab.company.com/group/project',
                'main_token',
                'https://github.com/vendor/package',
                [
                    'github.com' => 'github_token',
                ],
                'github_token',
            ],
            [
                // Empty extra tokens are skipped.
                'https://gitlab.company.com/group/project',
                'main_token',
                'https://github.com/vendor/package',
                [
                    'github.com' => '',
                ],
                null,
            ],
            [
                // parse_uri() returns false when its regex does not match,
                // for example with a newline inside the fragment.
                'https://github.com/user/repo',
                'main_token',
                "https://github.com/vendor/package#x\ny",
                [],
                null,
            ],
        ];
    }
}
