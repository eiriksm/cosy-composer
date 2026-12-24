<?php

namespace eiriksm\CosyComposer;

use Violinist\SymfonyCloudSecurityChecker\SecurityChecker;

class SecurityCheckerFactory
{
    /**
     * @var SecurityChecker
     */
    private $checker;

    public function setChecker(SecurityChecker $checker) : void
    {
        $this->checker = $checker;
    }

    public function getChecker() : SecurityChecker
    {
        if (!$this->checker instanceof SecurityChecker) {
            $this->checker = new NativeComposerChecker();
        }
        return $this->checker;
    }
}
