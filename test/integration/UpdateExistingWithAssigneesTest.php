<?php

namespace eiriksm\CosyComposerTest\integration;

use eiriksm\CosyComposer\Providers\NamedPrs;
use Github\Exception\ValidationFailedException;
use Gitlab\Exception\RuntimeException;
use Violinist\ProjectData\ProjectData;
use Violinist\Slug\Slug;

class UpdateExistingWithAssigneesTest extends ComposerUpdateIntegrationBase
{

    protected ?string $packageForUpdateOutput = 'drush/drush';
    protected ?string $packageVersionForFromUpdateOutput = '9.7.2';
    protected ?string $packageVersionForToUpdateOutput = '10.3.6';
    protected ?string $composerAssetFiles = 'composer.update_assignees';

    /**
     * @param class-string<\Throwable> $exception_class
     *
     * @dataProvider exceptionDataProvider
     */
    public function testPrUpdatedWhenConflict(string $exception_class) : void
    {
        $project = new ProjectData();
        $project->setRoles(['agency']);
        $this->cosy->setProject($project);
        $update_called = false;
        $this->getMockProvider()->method('createPullRequest')
            ->willReturnCallback(function ($slug, $pr_params) use ($exception_class) {
                $this->prParams = $pr_params;
                throw new $exception_class('We are faking a PR exists');
            });
        $this->getMockProvider()->method('updatePullRequest')
            ->willReturnCallback(function (Slug $slug, $id, $params) use (&$update_called) {
                $this->prParams = $params;
                $update_called = true;
            });
        $this->runtestExpectedOutput();
        self::assertTrue($update_called);
        self::assertNotEmpty($this->prParams["assignees"]);
    }

    /**
     * @return array<int, array{class-string<\Throwable>}>
     */
    public function exceptionDataProvider() : array
    {
        return [
            [
                ValidationFailedException::class,
            ],
            [
                RuntimeException::class,
            ],
        ];
    }

    protected function getPrsNamed() : NamedPrs
    {
        return NamedPrs::createFromArray([
            'drushdrush9721036' => [
                'base' => [
                    'sha' => '123',
                ],
                'number' => 123,
                'title' => 'Not update drush, thats for sure. This will trigger an update of the PR',
                'head' => [
                    'ref' => 'drushdrush9721036',
                ],
            ],
        ]);
    }
}
