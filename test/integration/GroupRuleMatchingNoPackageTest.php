<?php

namespace eiriksm\CosyComposerTest\integration;

/**
 * Test a group rule that only matches a package that is not in composer.json.
 *
 * This can happen for an indirect dependency, when not only the direct
 * dependencies are checked.
 */
class GroupRuleMatchingNoPackageTest extends GroupRuleErrorsBase
{
    public function testOtherUpdatesStillRun() : void
    {
        $this->writeComposerJson([
            [
                'name' => 'Indirect',
                'matchRules' => [$this->getNamesMatchRule('vendor/indirect')],
            ],
            [
                'name' => 'PSR group',
                'matchRules' => [$this->getNamesMatchRule('psr/*')],
            ],
        ]);
        $this->setOutdated(['vendor/indirect', 'psr/log', 'psr/cache']);
        $this->runtestExpectedOutput();
        $this->assertOutputContainsMessage('Caught an exception: No packages found in composer.json that matches the group rule', $this->cosy);
    }
}
