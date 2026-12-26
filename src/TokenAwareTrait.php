<?php

namespace eiriksm\CosyComposer;

trait TokenAwareTrait
{
    /**
     * @var string
     */
    protected $untouchedUserToken;

    /**
     * @var string
     */
    protected $userToken;

    /**
     * @var array<string, string>
     *   The tokens, keyed by host name.
     */
    protected $tokens = [];

    protected function setUntouchedUserToken(string $token) : void
    {
        if (empty($this->untouchedUserToken)) {
            $this->untouchedUserToken = $token;
        }
    }

    public function setAuthentication(string $user_token) : void
    {
        $this->setUntouchedUserToken($user_token);
        $this->userToken = $user_token;
    }

    public function getUntouchedUserToken() : ?string
    {
        return $this->untouchedUserToken;
    }
}
