<?php

namespace eiriksm\CosyComposer;

use Violinist\Config\Config;

trait ConfigOverrideLoggerTrait
{
    protected function logConfigOverride(Config $config, string $optionKey): void
    {
        $extends = $config->getExtendNameForKey($optionKey);
        if (!$extends) {
            return;
        }
        $this->log(sprintf('The config option %s was set by the extends config %s', $optionKey, $extends));
        try {
            $chain = $config->getReadableChainForExtendName($extends);
        } catch (\RuntimeException $e) {
            $this->log(sprintf('Could not resolve the chain of extends for %s: %s', $extends, $e->getMessage()));
            return;
        }
        if ($chain) {
            $this->log(sprintf('The chain of extends is %s', $chain));
        }
    }
}
