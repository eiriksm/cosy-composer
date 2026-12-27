<?php

namespace eiriksm\CosyComposer;

use function peterpostmann\uri\parse_uri;

class TokenChooser
{
    private string $url;
    private ?string $token = null;
    /**
     * @var array<string, string>
     */
    private array $otherTokens = [];

    /**
     * @param array<string, string> $other_tokens
     *   The tokens, keyed by host name.
     */
    public function __construct(string $url, $token = null, array $other_tokens = [])
    {
        $this->url = $url;
        $this->token = $token;
        $this->otherTokens = $other_tokens;
    }

    public function setUserToken(string $untouchedUserToken) : void
    {
        $this->token = $untouchedUserToken;
    }

    /**
     * @param array<string, string> $tokens
     *   The tokens, keyed by host name.
     */
    public function addTokens(array $tokens) : void
    {
        $this->otherTokens = array_merge($this->otherTokens, $tokens);
    }

    /**
     * Choose the token to use when cloning a repository URL.
     *
     * A token is only returned when the host it would be sent to is exactly
     * the host of the project (for the user token) or the host it was
     * configured for (for the other tokens). The repository URL usually comes
     * from a lock file, so for any other host this returns null, and the
     * caller must then not use a token at all.
     */
    public function getChosenToken(string $repository_url) : ?string
    {
        $repository_host = self::getHostFromUrl($repository_url);
        if ($repository_host === null) {
            return null;
        }
        if (!empty($this->token) && self::getHostFromUrl($this->url) === $repository_host) {
            return $this->token;
        }
        foreach ($this->otherTokens as $other_hostname => $other_token) {
            if (empty($other_token)) {
                continue;
            }
            if (self::normalizeHost((string) $other_hostname) === $repository_host) {
                return $other_token;
            }
        }
        return null;
    }

    /**
     * Find the host a token would be sent to when cloning this URL.
     *
     * This uses the same parser as the package that adds the token to the
     * clone URL (violinist-dev/repo-and-token-to-clone-url), so that the host
     * checked here is the host the token ends up being sent to.
     */
    private static function getHostFromUrl(string $url) : ?string
    {
        $parsed = parse_uri($url);
        $host = $parsed['host'] ?? null;
        if (empty($host)) {
            // An scp-like URL, for example git@github.com:user/repo.git, is
            // parsed with "git@github.com" as the scheme and no host.
            $scheme = $parsed['scheme'] ?? '';
            if (!is_string($scheme) || strpos($scheme, '@') === false) {
                return null;
            }
            $host = substr($scheme, strrpos($scheme, '@') + 1);
        } elseif (strpos($parsed['path'] ?? '', '/') !== 0) {
            // The parser accepts things after the host that are not a path,
            // for example https://github.com:.evil.example/user/repo, which has
            // the host "github.com" and the path ".evil.example/user/repo". The
            // clone URL is built by joining the two, so the token would end up
            // being sent to github.com.evil.example. An empty path is no better:
            // for https://bitbucket.org the builder appends ".git" directly to
            // the host, so the token would be sent to bitbucket.org.git.
            return null;
        }
        $host = self::normalizeHost($host);
        return $host === '' ? null : $host;
    }

    private static function normalizeHost(string $host) : string
    {
        $host = strtolower($host);
        // The clone URL builder treats www. in front of the three big VCS
        // hosts as the host itself, so we do too.
        if (in_array($host, ['www.github.com', 'www.gitlab.com', 'www.bitbucket.org'], true)) {
            $host = substr($host, 4);
        }
        return $host;
    }
}
