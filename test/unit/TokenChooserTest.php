<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\TokenChooser;
use PHPUnit\Framework\TestCase;
use Violinist\RepoAndTokenToCloneUrl\ToCloneUrl;

class TokenChooserTest extends TestCase
{
    /**
     * Test the chooser.
     *
     * @param array<string, string> $extra_tokens
     *
     * @dataProvider tokenChooserProvider
     */
    public function testTokenChooser(string $main_url, ?string $main_token, string $check_url, array $extra_tokens, ?string $expected) : void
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
     * URLs where the host is not followed by a path get no token.
     *
     * The clone URL builder joins the host and the path, so for these URLs the
     * token would be sent to another host than the one that was checked.
     *
     * @dataProvider malformedAuthorityProvider
     */
    public function testNoTokenForMalformedAuthority(string $project_url, string $check_url) : void
    {
        $chooser = new TokenChooser($project_url, 'main_token');
        self::assertNull($chooser->getChosenToken($check_url));
        // The same goes for tokens configured for the host.
        $host = parse_url($project_url, PHP_URL_HOST);
        $chooser = new TokenChooser('https://example.com/user/repo', null, [$host => 'extra_token']);
        self::assertNull($chooser->getChosenToken($check_url));
    }

    /**
     * @return array<array<string>>
     */
    public static function malformedAuthorityProvider() : array
    {
        $cases = [];
        foreach (['github.com', 'gitlab.com', 'bitbucket.org', 'gitlab.company.com'] as $host) {
            foreach ([':.evil.example', ':443.evil.example', ':@evil.example:x', '^.evil.example', '^@evil.example', '\\.evil.example', '\\@evil.example', '::.evil.example'] as $suffix) {
                $url = "https://$host$suffix/a/b.git";
                $cases[$url] = ["https://$host/user/repo", $url];
            }
        }
        // Without a path there is no repository to clone, and for bitbucket.org
        // the clone URL would get ".git" appended directly to the host.
        foreach (['github.com', 'gitlab.com', 'bitbucket.org', 'gitlab.company.com'] as $host) {
            foreach (['', ':443', '#x', '?x'] as $suffix) {
                $url = "https://$host$suffix";
                $cases[$url] = ["https://$host/user/repo", $url];
            }
        }
        $cases['www'] = ['https://github.com/user/repo', 'https://www.github.com:.evil.example/a/b.git'];
        $cases['ssh'] = ['https://github.com/user/repo', 'ssh://git@github.com:.evil.example/a/b.git'];
        return $cases;
    }

    /**
     * Valid URLs still get the token, and it is sent to the checked host.
     *
     * @dataProvider validAuthorityProvider
     */
    public function testTokenIsSentToCheckedHost(string $check_url, string $expected_host) : void
    {
        $chooser = new TokenChooser("https://$expected_host/user/repo", 'main_token');
        $token = $chooser->getChosenToken($check_url);
        self::assertSame('main_token', $token);
        $clone_url = ToCloneUrl::fromRepoAndToken($check_url, $token);
        self::assertSame($expected_host, parse_url($clone_url, PHP_URL_HOST));
    }

    /**
     * @return array<array<string>>
     */
    public static function validAuthorityProvider() : array
    {
        return [
            ['https://github.com/a/b.git', 'github.com'],
            ['https://github.com:443/a/b.git', 'github.com'],
            ['https://github.com:/a/b.git', 'github.com'],
            ['https://user@github.com/a/b.git', 'github.com'],
            ['ssh://git@github.com/a/b.git', 'github.com'],
            ['ssh://git@github.com:22/a/b.git', 'github.com'],
            ['git@github.com:a/b.git', 'github.com'],
            ['git@bitbucket.org:a/b.git', 'bitbucket.org'],
            ['https://gitlab.company.com:8443/a/b.git', 'gitlab.company.com'],
        ];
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
