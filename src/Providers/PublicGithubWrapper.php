<?php

namespace eiriksm\CosyComposer\Providers;

use Github\Exception\ValidationFailedException;
use GuzzleHttp\Psr7\Request;
use Http\Client\HttpClient;
use Psr\Http\Message\ResponseInterface;
use Violinist\Slug\Slug;
use Http\Discovery\HttpClientDiscovery;

class PublicGithubWrapper extends Github
{
    /**
     * @var string
     */
    private $userToken;

    /**
     * @var string
     */
    private $baseUrl;

    /**
     * @var \Violinist\ProjectData\ProjectData
     */
    private $project;

    private ?HttpClient $httpClient = null;

    /**
     * @param string $userToken
     */
    public function setUserToken($userToken) : void
    {
        $this->userToken = $userToken;
    }

    public function setUrlFromTokenUrl($url) : void
    {
        $parsed_url = parse_url($url);
        if (empty($parsed_url['scheme'])) {
            $parsed_url['scheme'] = 'https';
        }
        if (empty($parsed_url['host'])) {
            $parsed_url['host'] = 'github.com';
        }
        $this->baseUrl = sprintf('%s://%s', $parsed_url['scheme'], $parsed_url['host']);
    }

    /**
     * @param \Violinist\ProjectData\ProjectData $project
     */
    public function setProject($project) : void
    {
        $this->project = $project;
    }

    public function forceUpdateBranch($branch, $sha) : void
    {
        $this->postToEndpoint('update_branch', [
            'branch' => $branch,
            'new_sha' => $sha,
        ], 'update branch');
    }

    public function createFork($user, $repo, $fork_user)
    {
        $this->postToEndpoint('create_fork', [], 'create fork');
    }

    public function createPullRequest(Slug $slug, $params)
    {
        $response = $this->sendPostRequest('create_pr', $this->withSlugData($slug, $params));
        if ($response->getStatusCode() == 422) {
            $msg = 'Remote create PR request failed';
            $json = @json_decode((string) $response->getBody());
            if (!empty($json->error) && is_string($json->error)) {
                $msg = $json->error;
            }
            throw new ValidationFailedException($msg);
        }
        return (array) $this->handleStatusCodeAndJsonResponse($response, 'create PR');
    }

    public function updatePullRequest(Slug $slug, $id, $params)
    {
        $params['id'] = $id;
        $this->postToEndpoint('update_pr', $this->withSlugData($slug, $params), 'update PR');
    }

    public function commitNewFiles($tmp_dir, $sha, $branch, $message, $lock_file_contents) : void
    {
        // Get the contents of all composer related files.
        $files = [
            'composer.json',
        ];
        if ($lock_file_contents) {
            $files[] = 'composer.lock';
        }
        $files_with_contents = [];
        foreach ($files as $file) {
            $subdir = '';
            if ($this->project->getComposerJsonDir()) {
                $subdir = $this->project->getComposerJsonDir() . '/';
            }
            $filename = "$tmp_dir/$subdir$file";
            if (!file_exists($filename)) {
                continue;
            }
            $files_with_contents[$file] = file_get_contents($filename);
        }
        $this->postToEndpoint('create_commit', [
            'files' => $files_with_contents,
            'sha' => $sha,
            'branch' => $branch,
            'message' => $message,
        ], 'commit files');
    }

    /**
     * Adds the user name and repo of the slug to the data.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function withSlugData(Slug $slug, array $data) : array
    {
        return array_merge($data, [
            'user_name' => $slug->getUserName(),
            'user_repo' => $slug->getUserRepo(),
        ]);
    }

    /**
     * POSTs the data to an endpoint, then checks and decodes the response.
     *
     * @param array<string, mixed> $data
     *
     * @return mixed
     *   The decoded JSON response.
     */
    protected function postToEndpoint(string $path, array $data, string $response_name)
    {
        $response = $this->sendPostRequest($path, $data);
        return $this->handleStatusCodeAndJsonResponse($response, $response_name);
    }

    /**
     * Sends the data as a JSON POST request to an endpoint of the website.
     *
     * The project and token are always added to the data, and always sent in
     * the body, never in the URL.
     *
     * @param array<string, mixed> $data
     */
    protected function sendPostRequest(string $path, array $data) : ResponseInterface
    {
        $data = array_merge($data, [
            'nid' => $this->project->getNid(),
            'token' => $this->userToken,
        ]);
        $request = new Request('POST', $this->baseUrl . '/api/github/' . $path, [
            'Content-type' => 'application/json',
            'Accept' => 'application/json',
        ], json_encode($data));
        return $this->getHttpClient()->sendRequest($request);
    }

    /**
     * @return mixed
     */
    protected function handleStatusCodeAndJsonResponse(ResponseInterface $response, string $response_name)
    {
        if ($response->getStatusCode() != 200) {
            throw new \Exception(sprintf('Wrong status code on %s request (%d)', $response_name, $response->getStatusCode()));
        }
        if (!$json = @json_decode((string) $response->getBody())) {
            throw new \Exception(sprintf('No json parsed in the %s response', $response_name));
        }
        return $json;
    }

    public function setHttpClient(HttpClient $client) : void
    {
        $this->httpClient = $client;
    }

    protected function getHttpClient() : HttpClient
    {
        if (!$this->httpClient) {
            $this->httpClient = HttpClientDiscovery::find();
        }
        return $this->httpClient;
    }
}
