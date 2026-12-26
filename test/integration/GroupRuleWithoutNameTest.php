<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test a group rule without a name.
 */
class GroupRuleWithoutNameTest extends GroupRuleErrorsBase
{
    public function testOtherUpdatesStillRun() : void
    {
        $this->writeComposerJson([
            [
                'matchRules' => [$this->getNamesMatchRule('psr/cache')],
            ],
            [
                'name' => 'PSR log',
                'matchRules' => [$this->getNamesMatchRule('psr/log')],
            ],
        ]);
        $this->setOutdated(['psr/cache', 'psr/log']);
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Caught an exception: The group rule does not have a name', $this->cosy);
    }
}
