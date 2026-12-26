<?php

namespace eiriksm\CosyComposerTest\integration;

use Violinist\ProjectData\ProjectData;

/**
 * Test that we do not log the values of the environment variables we export.
 */
class EnvVarsLogTest extends ComposerUpdateIntegrationBase
{
    protected ?string $packageForUpdateOutput = 'psr/log';
    protected ?string $packageVersionForFromUpdateOutput = '1.0.0';
    protected ?string $packageVersionForToUpdateOutput = '1.1.4';
    protected ?string $composerAssetFiles = 'empty';

    public function tearDown() : void
    {
        parent::tearDown();
        putenv('COSY_TEST_SECRET');
        unset($_ENV['COSY_TEST_SECRET']);
    }

    public function testValueIsExportedButNotLogged() : void
    {
        $project = new ProjectData();
        // Only the first one is used if a variable is there twice.
        $project->setEnvString("COSY_TEST_SECRET=first-secret=value\nCOSY_TEST_SECRET=second-secret");
        $this->cosy->setProject($project);
        $this->runtestExpectedOutput();

        self::assertSame('first-secret=value', getenv('COSY_TEST_SECRET'));
        self::assertSame('first-secret=value', $_ENV['COSY_TEST_SECRET']);
        $this->assertOutputContainsMessage('Exporting ENV variable COSY_TEST_SECRET', $this->cosy);
        self::assertFalse($this->findMessage('first-secret', $this->cosy));
        self::assertFalse($this->findMessage('second-secret', $this->cosy));
    }

    /**
     * Test that a value is exported exactly as it was written.
     *
     * The first one looks like what people have in COMPOSER_AUTH.
     *
     * @dataProvider rawValueProvider
     */
    public function testValueIsExportedAsWritten(string $value) : void
    {
        $project = new ProjectData();
        $project->setEnvString("# A comment\r\nCOSY_TEST_SECRET=$value\r\n");
        $this->cosy->setProject($project);
        $this->runtestExpectedOutput();

        self::assertSame($value, getenv('COSY_TEST_SECRET'));
        self::assertSame($value, $_ENV['COSY_TEST_SECRET']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function rawValueProvider() : array
    {
        return [
            'json' => ['{"github-oauth": {"github.com":"token=1"}}'],
            'special characters' => ['a$b #c "d" $(echo e)'],
        ];
    }

    public function testExistingVariableIsNotOverwritten() : void
    {
        putenv('COSY_TEST_SECRET=existing');
        $project = new ProjectData();
        $project->setEnvString('COSY_TEST_SECRET=new-secret');
        $this->cosy->setProject($project);
        $this->runtestExpectedOutput();

        self::assertSame('existing', getenv('COSY_TEST_SECRET'));
        $this->assertOutputContainsMessage('The ENV variable COSY_TEST_SECRET was skipped because it exists and can not be overwritten', $this->cosy);
        self::assertFalse($this->findMessage('new-secret', $this->cosy));
    }
}
