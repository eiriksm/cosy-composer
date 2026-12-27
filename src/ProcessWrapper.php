<?php

namespace eiriksm\CosyComposer;

use Symfony\Component\Process\Process;

class ProcessWrapper extends Process
{
    /**
     * @var int|null
     */
    protected $ourExitCode;

    /**
     * @var CommandExecuter
     */
    protected $executor;

    /**
     * @var string[]
     */
    protected $line;

    /**
     * @param string[] $command
     * @param array<string, mixed>|null $env
     */
    public function __construct(array $command, ?string $cwd = null, ?array $env = null, $input = null, ?float $timeout = 60)
    {
        parent::__construct($command, $cwd, $env, $input, $timeout);
        $this->line = $command;
    }

    /**
     * @param CommandExecuter $executor
     */
    public function setExecutor(CommandExecuter $executor) : void
    {
        $this->executor = $executor;
    }

    /**
     * @param array<string, mixed> $env
     */
    public function run(?callable $callback = null, array $env = []) : int
    {
        $env = 1 < \func_num_args() ? func_get_arg(1) : null;
        if (empty($env)) {
            $env = [];
        }
        $env = array_merge($this->getEnv() ? $this->getEnv() : [], [
            'PATH' => __DIR__ . '/../../../../vendor/bin' . ':' . getenv('PATH'),
        ]);
        $this->ourExitCode = $this->executor->executeCommand($this->line, false, $this->getTimeout(), $env);
        return $this->ourExitCode;
    }

    public function getExitCode() : ?int
    {
        return $this->ourExitCode;
    }

    public function getErrorOutput() : string
    {
        $output = $this->executor->getLastOutput();
        return !empty($output['stderr']) ? $output['stderr'] : '';
    }

    public function getOutput() : string
    {
        $output = $this->executor->getLastOutput();
        return !empty($output['stdout']) ? $output['stdout'] : '';
    }
}
