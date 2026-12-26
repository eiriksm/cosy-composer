<?php

namespace eiriksm\CosyComposerTest\unit;

use eiriksm\CosyComposer\ProviderFactory;
use eiriksm\CosyComposer\Providers\Bitbucket;
use eiriksm\CosyComposer\Providers\Github;
use eiriksm\CosyComposer\Providers\Gitlab;
use eiriksm\CosyComposer\Providers\SelfHostedGitlab;
use PHPUnit\Framework\TestCase;
use Violinist\Slug\Slug;

class ProviderFactoryTest extends TestCase
{
    /**
     * @param class-string $class
     *
     * @dataProvider getHostAndClass
     */
    public function testCreateFromHost(string $url, string $class) : void
    {
        $pf = new ProviderFactory();
        $slug = Slug::createFromUrl($url);
        $url_array = parse_url($url);
        $url_array['port'] = 443;
        $provider = $pf->createFromHost($slug, $url_array);
        $this->assertEquals(get_class($provider), $class);
    }

    /**
     * @return array<int, array{string, class-string}>
     */
    public function getHostAndClass() : array
    {
        return [
            [
                'https://github.com/eiriksm/cosy-composer',
                Github::class,
            ],
            [
                'https://gitlab.com/eiriksm/cosy-composer',
                Gitlab::class,
            ],
            [
                'https://bitbucket.org/eiriksm/cosy-composer',
                Bitbucket::class,
            ],
            [
                'https://example.com/eiriksm/cosy-composer',
                SelfHostedGitlab::class,
            ],
        ];
    }
}
