<?php

namespace eiriksm\CosyComposerTest\unit\Providers;

use eiriksm\CosyComposer\Providers\PublicGithubWrapper;
use Github\Client;
use Github\Exception\ValidationFailedException;
use GuzzleHttp\Psr7\Utils;
use Http\Client\HttpClient;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Violinist\ProjectData\ProjectData;
use Violinist\Slug\Slug;

class PublicGithubWrapperTest extends TestCase
{
    /**
     * The provider we are testing.
     *
     * @var PublicGithubWrapper
     */
    protected $provider;

    /**
     * The nid we are using to test.
     *
     * @var int
     */
    protected $nid;

    /**
     * @var HttpClient|\PHPUnit\Framework\MockObject\MockObject
     */
    protected $mockHttpClient;

    /**
     * Slug to use.
     *
     * @var Slug
     */
    protected $slug;

    /**
     * A temp dir.
     *
     * @var string
     */
    protected $tempDir;

    public function setUp(): void
    {
        $mock_client = $this->createMock(Client::class);
        $this->provider = new PublicGithubWrapper($mock_client);
        $project = new ProjectData();
        $this->nid = random_int(100, 999);
        $project->setNid($this->nid);
        $this->provider->setProject($project);
        $this->mockHttpClient = $this->createMock(HttpClient::class);
        $this->provider->setHttpClient($this->mockHttpClient);
        $this->slug = Slug::createFromUrl('https://github.com/user/project');
        // Place a couple files in here, so we can test their contents are being used I guess.
        $this->tempDir = sprintf('%s/%s', sys_get_temp_dir(), uniqid('my_prefix', true));
        mkdir($this->tempDir);
        foreach (['json', 'lock'] as $suffix) {
            file_put_contents(sprintf('%s/composer.%s', $this->tempDir, $suffix), 'some data');
        }
        // Set these things in there as well.
        $this->provider->setUserToken('my_user_token');
        $this->provider->setUrlFromTokenUrl('https://example.com/token_api');
    }

    public function tearDown(): void
    {
        parent::tearDown();
        foreach (['', '/sub'] as $dir) {
            foreach (['json', 'lock'] as $suffix) {
                $filename = sprintf('%s%s/composer.%s', $this->tempDir, $dir, $suffix);
                if (!file_exists($filename)) {
                    continue;
                }
                unlink($filename);
            }
        }
        if (is_dir($this->tempDir . '/sub')) {
            rmdir($this->tempDir . '/sub');
        }
        rmdir($this->tempDir);
    }

    /**
     * @dataProvider tokenUrlProvider
     */
    public function testSetUrlFromTokenUrl(string $token_url, string $expected_base_url) : void
    {
        $this->provider->setUrlFromTokenUrl($token_url);
        $request = $this->commitFilesAndGetRequest(null);
        $this->assertEquals($expected_base_url . '/api/github/create_commit', (string) $request->getUri());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function tokenUrlProvider() : array
    {
        return [
            'full url' => ['http://example.com/token_api', 'http://example.com'],
            'without scheme' => ['//example.com/token_api', 'https://example.com'],
            'without scheme and host' => ['/token_api', 'https://github.com'],
        ];
    }

    public function testCommitFilesFromComposerJsonDir() : void
    {
        $project = new ProjectData();
        $project->setNid($this->nid);
        $project->setComposerJsonDir('sub');
        $this->provider->setProject($project);
        mkdir($this->tempDir . '/sub');
        file_put_contents($this->tempDir . '/sub/composer.json', 'json in sub');
        file_put_contents($this->tempDir . '/sub/composer.lock', 'lock in sub');
        $request = $this->commitFilesAndGetRequest('lock file contents');
        $this->assertEquals([
            'composer.json' => 'json in sub',
            'composer.lock' => 'lock in sub',
        ], $this->getCommittedFiles($request));
    }

    public function testCommitFilesSkipsMissingFiles() : void
    {
        unlink($this->tempDir . '/composer.lock');
        $request = $this->commitFilesAndGetRequest('lock file contents');
        $this->assertEquals([
            'composer.json' => 'some data',
        ], $this->getCommittedFiles($request));
    }

    public function testDefaultHttpClient() : void
    {
        $provider = new PublicGithubWrapper($this->createMock(Client::class));
        $method = new \ReflectionMethod($provider, 'getHttpClient');
        $method->setAccessible(true);
        $client = $method->invoke($provider);
        $this->assertInstanceOf(ClientInterface::class, $client);
        // The same client should be used every time.
        $this->assertSame($client, $method->invoke($provider));
    }

    /**
     * Commit the files in the temp dir, and get the request that was sent.
     */
    private function commitFilesAndGetRequest(?string $lock_file_contents) : RequestInterface
    {
        $sent_request = null;
        $response = $this->getMockResponseWithString(json_encode(['json' => 1]));
        $this->mockHttpClient->expects($this->once())
            ->method('sendRequest')
            ->willReturnCallback(function (RequestInterface $request) use (&$sent_request, $response) {
                $sent_request = $request;
                return $response;
            });
        $this->provider->commitNewFiles($this->tempDir, 'abc', 'mybranch', 'msg', $lock_file_contents);
        $this->assertInstanceOf(RequestInterface::class, $sent_request);
        return $sent_request;
    }

    /**
     * @return array<string, string>
     */
    private function getCommittedFiles(RequestInterface $request) : array
    {
        $data = json_decode((string) $request->getBody(), true);
        return $data['files'];
    }

    /**
     * @dataProvider get403Response
     */
    public function testForceUpdateBranchWrongStatusCode($mock_response)
    {
        $this->expectException(\Exception::class);
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->expectExceptionMessage('Wrong status code on update branch request (403)');
        $this->provider->forceUpdateBranch('my_branch', '123');
    }

    /**
     * @dataProvider getBadJsonResponse
     */
    public function testForceUpdateBranchBadResponseData($mock_response)
    {
        $this->expectException(\Exception::class);
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->expectExceptionMessage('No json parsed in the update branch response');
        $this->provider->forceUpdateBranch('my_branch', '123');
    }

    /**
     * @dataProvider getOkJsonResponse
     */
    public function testForceUpdateBranchGoodStuff($mock_response)
    {
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->provider->forceUpdateBranch('my_branch', '123');
        // And make sure we assert something, otherwise the test looks risky.
        self::assertTrue(true);
    }

    /**
     * @dataProvider get403Response
     */
    public function testCreateForkWrongStatusCode($mock_response)
    {
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Wrong status code on create fork request (403)');
        $this->provider->createFork('user', 'project', 'fork_user');
    }

    /**
     * @dataProvider getBadJsonResponse
     */
    public function testCreateForkBadResponseData($mock_response)
    {
        $this->expectException(\Exception::class);
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->expectExceptionMessage('No json parsed in the create fork response');
        $this->provider->createFork('user', 'project', 'fork_user');
    }

    /**
     * @dataProvider getOkJsonResponse
     */
    public function testCreateForkGoodStuff($mock_response)
    {
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->provider->createFork('user', 'project', 'fork_user');
        // And make sure we assert something, otherwise the test looks risky.
        self::assertTrue(true);
    }

    /**
     * @dataProvider get403Response
     */
    public function testCreatePrWrongStatusCode($mock_response)
    {
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Wrong status code on create PR request (403)');
        $this->provider->createPullRequest($this->slug, []);
    }

    /**
     * Extra case for the HTTP 422 case.
     */
    public function testCreatePrStatusCode422()
    {
        $mock_response = $this->getMockResponseWithStatusCode(422);
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $error = 'Remote error coming directly from the API';
        $this->setResponseString($mock_response, json_encode([
            'error' => $error,
        ]));
        $this->expectException(ValidationFailedException::class);
        $this->expectExceptionMessage($error);
        $this->provider->createPullRequest($this->slug, []);
    }

    /**
     * @dataProvider getBadJsonResponse
     */
    public function testCreatePrBadResponseData($mock_response)
    {
        $this->expectException(\Exception::class);
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->expectExceptionMessage('No json parsed in the create PR response');
        $this->provider->createPullRequest($this->slug, []);
    }

    /**
     * @dataProvider getOkJsonResponse
     */
    public function testCreatePrGoodStuff($mock_response)
    {
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->provider->createPullRequest($this->slug, []);
        // And make sure we assert something, otherwise the test looks risky.
        self::assertTrue(true);
    }

    /**
     * @dataProvider get403Response
     */
    public function testUpdatePullRequestWrongStatusCode($mock_response)
    {
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Wrong status code on update PR request (403)');
        $this->provider->updatePullRequest($this->slug, 99, []);
    }

    /**
     * @dataProvider getBadJsonResponse
     */
    public function testUpdatePullRequestBadResponseData($mock_response)
    {
        $this->expectException(\Exception::class);
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->expectExceptionMessage('No json parsed in the update PR response');
        $this->provider->updatePullRequest($this->slug, 'abc', []);
    }

    /**
     * @dataProvider getOkJsonResponse
     */
    public function testUpdatePullRequestGoodStuff($mock_response)
    {
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->provider->updatePullRequest($this->slug, 123, []);
        // And make sure we assert something, otherwise the test looks risky.
        self::assertTrue(true);
    }

    /**
     * @dataProvider get403Response
     */
    public function testCommitFilesWrongStatusCode($mock_response)
    {
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Wrong status code on commit files request (403)');
        $this->provider->commitNewFiles($this->tempDir, 'abc', 'mybranch', 'msg', 'abc');
    }

    /**
     * @dataProvider getBadJsonResponse
     */
    public function testCommitFilesBadResponseData($mock_response)
    {
        $this->expectException(\Exception::class);
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->expectExceptionMessage('No json parsed in the commit files response');
        $this->provider->commitNewFiles($this->tempDir, 'ab', 'testbranch', 'msg', null);
    }

    /**
     * @dataProvider getOkJsonResponse
     */
    public function testCommitFilesGoodStuff($mock_response)
    {
        $this->mockHttpClient->method('sendRequest')
            ->willReturn($mock_response);
        $this->provider->commitNewFiles($this->tempDir, 'abab', 'mybranchyeah', 'msgz', 'content content content');
        // And make sure we assert something, otherwise the test looks risky.
        self::assertTrue(true);
    }

    /**
     * @dataProvider getRequestCases
     *
     * @param array<string, mixed> $expected_data
     */
    public function testRequestsArePostWithJsonBody(callable $call, string $expected_path, array $expected_data) : void
    {
        $sent_request = null;
        $this->mockHttpClient->expects($this->once())
            ->method('sendRequest')
            ->willReturnCallback(function (RequestInterface $request) use (&$sent_request) {
                $sent_request = $request;
                return $this->getMockResponseWithString(json_encode(['ok' => true]));
            });
        $call($this->provider, $this->slug, $this->tempDir);
        self::assertInstanceOf(RequestInterface::class, $sent_request);
        self::assertSame('POST', $sent_request->getMethod());
        self::assertSame('https://example.com/api/github/' . $expected_path, (string) $sent_request->getUri());
        self::assertSame('', $sent_request->getUri()->getQuery());
        self::assertSame('application/json', $sent_request->getHeaderLine('Content-type'));
        $expected_data += [
            'nid' => $this->nid,
            'token' => 'my_user_token',
        ];
        $sent_data = json_decode((string) $sent_request->getBody(), true);
        ksort($expected_data);
        ksort($sent_data);
        self::assertSame($expected_data, $sent_data);
    }

    /**
     * @return array<string, array{callable, string, array<string, mixed>}>
     */
    public static function getRequestCases() : array
    {
        return [
            'update branch' => [
                fn (PublicGithubWrapper $p) => $p->forceUpdateBranch('my_branch', 'abc123'),
                'update_branch',
                ['branch' => 'my_branch', 'new_sha' => 'abc123'],
            ],
            'create fork' => [
                fn (PublicGithubWrapper $p) => $p->createFork('user', 'project', 'fork_user'),
                'create_fork',
                [],
            ],
            'create PR' => [
                fn (PublicGithubWrapper $p, Slug $slug) => $p->createPullRequest($slug, ['title' => 'My PR']),
                'create_pr',
                ['title' => 'My PR', 'user_name' => 'user', 'user_repo' => 'project'],
            ],
            'update PR' => [
                fn (PublicGithubWrapper $p, Slug $slug) => $p->updatePullRequest($slug, 42, ['title' => 'My PR']),
                'update_pr',
                ['title' => 'My PR', 'id' => 42, 'user_name' => 'user', 'user_repo' => 'project'],
            ],
            'commit files' => [
                fn (PublicGithubWrapper $p, Slug $slug, string $dir)
                    => $p->commitNewFiles($dir, 'abab', 'my_branch', 'msg', 'lock'),
                'create_commit',
                [
                    'files' => ['composer.json' => 'some data', 'composer.lock' => 'some data'],
                    'sha' => 'abab',
                    'branch' => 'my_branch',
                    'message' => 'msg',
                ],
            ],
        ];
    }

    public function get403Response()
    {
        return [
            [$this->getMockResponseWithStatusCode(403)],
        ];
    }

    public function getBadJsonResponse()
    {
        return [
            [$this->getMockResponseWithString('total bad json totally yes total. Maybe even <xml></xml> you know. Oh no bad xml as well')],
        ];
    }

    public function getOkJsonResponse()
    {
        return [
            [$this->getMockResponseWithString(json_encode(['json' => 1, 'xml' => false]))],
        ];
    }

    protected function getMockResponseWithStatusCode($code)
    {
        $mock_response = $this->createMock(ResponseInterface::class);
        $mock_response->method('getStatusCode')
            ->willReturn($code);
        return $mock_response;
    }

    protected function getMockResponseWithString($response_string)
    {
        $mock_response = $this->getMockResponseWithStatusCode(200);
        $this->setResponseString($mock_response, $response_string);
        return $mock_response;
    }

    protected function setResponseString($mock_response, $response_string)
    {
        $stream = Utils::streamFor($response_string);
        $mock_response->method('getBody')
            ->willReturn($stream);
    }
}
