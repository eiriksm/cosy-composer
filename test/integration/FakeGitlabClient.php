<?php

namespace eiriksm\CosyComposerTest\integration;

use Gitlab\Api\MergeRequests;
use Gitlab\Client;

class FakeGitlabClient extends Client
{

    protected $calls = [];

    public function appendCall($call) : void
    {
        $this->calls[] = $call;
    }

    public function getCalls()
    {
        return $this->calls;
    }

    public function mergeRequests() : MergeRequests
    {
        return (new class($this) extends MergeRequests {

            private $client;

            public function __construct(Client $client)
            {
                parent::__construct($client);
                $this->client = $client;
            }

            /**
             * @param array<string, mixed> $params
             */
            public function update($project_id, $mr_id, $params)
            {
                $this->client->appendCall([
                    'MergeRequests',
                    'update',
                    $project_id,
                    $mr_id,
                    $params,
                ]);
            }
        });
    }
}
