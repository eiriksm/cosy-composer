<?php

namespace eiriksm\CosyComposer;

use Symfony\Component\Process\Process;
use Violinist\ProcessFactory\ProcessFactoryInterface;

class ProcessFactory implements ProcessFactoryInterface
{

    /**
     * @var array<string, mixed>|null
     */
    protected $env;

    /**
     * @param string[] $command
     * @param array<string, mixed>|null $env
     * @param mixed $input
     */
    public function getProcess(array $command, ?string $cwd = null, ?array $env = null, $input = null, ?float $timeout = 60)
    {
        if (!$cwd) {
            $cwd = $this->getCwd();
        }
        $this->env = $env;
        return new Process($command, $cwd, $env);
    }

    /**
     * @return array<string, mixed>
     */
    public function getEnv()
    {
        return $this->env ?: [];
    }

    protected function getCwd()
    {
        return getcwd();
    }
}
