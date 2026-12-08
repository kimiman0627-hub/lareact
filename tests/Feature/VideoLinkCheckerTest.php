<?php

namespace Tests\Feature;

use App\Lib\Common\VideoLinkChecker;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Tests\TestCase;

/**
 * 크롤링 동영상 LINK 모드: 원본 주소가 우리 사이트에서 재생되는지 검사 후 남기거나 제거.
 */
class VideoLinkCheckerTest extends TestCase
{
    private array $history = [];

    private const MP4 = "\x00\x00\x00\x20ftypisom\x00\x00\x02\x00isomiso2avc1mp41";

    private function checker(array $responses): VideoLinkChecker
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        return new VideoLinkChecker(new Client(['handler' => $stack]));
    }

    public function test_재생되는_동영상은_유지하고_속성_추가(): void
    {
        $checker = $this->checker([new Response(206, ['Content-Type' => 'video/mp4'], self::MP4)]);

        $result = $checker->filter('<p>글</p><video src="https://ex.com/a.mp4" controls></video>');

        $this->assertSame(1, $result['kept']);
        $this->assertSame([], $result['removed']);
        $this->assertStringContainsString('src="https://ex.com/a.mp4"', $result['html']);
        $this->assertStringContainsString('preload="metadata"', $result['html']);
        $this->assertStringContainsString('playsinline', $result['html']);

        // 게시글 iframe 과 같은 조건(Referer 없음, 앞부분 Range)으로 요청했는지
        $req = $this->history[0]['request'];
        $this->assertFalse($req->hasHeader('Referer'));
        $this->assertSame('bytes=0-31', $req->getHeaderLine('Range'));
    }

    public function test_핫링크_차단_403_은_제거(): void
    {
        $checker = $this->checker([new Response(403, ['Content-Type' => 'text/html'], 'Forbidden')]);

        $result = $checker->filter('<p>글</p><video src="https://ex.com/a.mp4" controls></video><p>끝</p>');

        $this->assertSame(0, $result['kept']);
        $this->assertSame(['https://ex.com/a.mp4'], $result['removed']);
        $this->assertSame('<p>글</p><p>끝</p>', $result['html']);
    }

    public function test_200_이지만_HTML_이나_영상이_아닌_응답은_제거(): void
    {
        $checker = $this->checker([
            new Response(200, ['Content-Type' => 'text/html'], '<html>차단</html>'),
            new Response(200, ['Content-Type' => 'application/octet-stream'], str_repeat('x', 64)),
        ]);

        $result = $checker->filter('<video src="https://ex.com/a.mp4"></video><video src="https://ex.com/b.mp4"></video>');

        $this->assertSame(0, $result['kept']);
        $this->assertSame('', $result['html']);
    }

    public function test_source_중_안되는_것만_빼고_http_는_https_로_교체(): void
    {
        $checker = $this->checker([
            new Response(404),
            new Response(206, ['Content-Type' => 'video/webm'], "\x1A\x45\xDF\xA3" . str_repeat("\x00", 28)),
        ]);

        $result = $checker->filter('<video controls><source src="https://ex.com/x.mp4" type="video/mp4"><source src="http://ex.com/y.webm" type="video/webm"></video>');

        $this->assertSame(1, $result['kept']);
        $this->assertStringNotContainsString('x.mp4', $result['html']);
        $this->assertStringContainsString('src="https://ex.com/y.webm"', $result['html']);
        $this->assertSame('https://ex.com/y.webm', (string) $this->history[1]['request']->getUri());
    }

    public function test_data_src_는_src_로_취급하지_않고_preload_none_은_metadata_로(): void
    {
        $checker = $this->checker([new Response(206, ['Content-Type' => 'video/mp4'], self::MP4)]);

        $result = $checker->filter(
            '<video data-src="https://ex.com/lazy.mp4"></video>'
            . '<video data-src="https://ex.com/lazy.mp4" src="https://ex.com/a.mp4" preload="none"></video>'
        );

        $this->assertSame(1, $result['kept']);
        $this->assertCount(1, $this->history); // data-src 만 있는 첫 번째는 요청 없이 제외
        $this->assertSame('https://ex.com/a.mp4', (string) $this->history[0]['request']->getUri());
        $this->assertStringContainsString('data-src="https://ex.com/lazy.mp4"', $result['html']);
        $this->assertStringContainsString('preload="metadata"', $result['html']);
        $this->assertStringNotContainsString('preload="none"', $result['html']);
    }

    public function test_같은_주소는_한번만_검사(): void
    {
        $checker = $this->checker([new Response(206, ['Content-Type' => 'video/mp4'], self::MP4)]);

        $result = $checker->filter('<video src="https://ex.com/a.mp4"></video><video src="https://ex.com/a.mp4"></video>');

        $this->assertSame(2, $result['kept']);
        $this->assertCount(1, $this->history);
    }
}
