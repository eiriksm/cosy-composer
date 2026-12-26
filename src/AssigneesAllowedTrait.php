<?php

namespace eiriksm\CosyComposer;

trait AssigneesAllowedTrait
{
    /**
     * @var bool
     */
    protected $assigneesAllowed = false;

    public function setAssigneesAllowed(bool $assigneesAllowed) : void
    {
        $this->assigneesAllowed = $assigneesAllowed;
    }
}
