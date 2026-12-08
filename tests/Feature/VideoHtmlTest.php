<?php

namespace Tests\Feature;

use App\Lib\Common\VideoHtml;
use Tests\TestCase;

class VideoHtmlTest extends TestCase
{
    public function test_이토랜드_플레이어_UI_를_걷어내고_video_만_남김(): void
    {
        $html = '<p>앞</p>'
            . '<div class="content-video-wrapper" id="content-video-3"><div><div class="relative isolate" style="height:720px">'
            . '<div class="relative"><video src="https://ex.com/1.mp4" controls></video>'
            . '<div class="absolute inset-0"><svg><path></path></svg></div>'
            . '<button aria-label="Play video"><span class="rounded-full"></span></button>'
            . '<div data-visible=""><div><div></div></div></div>'
            . '</div></div></div></div>'
            . '<p>중간</p>'
            . '<div class="content-video-wrapper"><div><video src="https://ex.com/2.mp4"></video><button>x</button></div></div>'
            . '<div class="other"><p>뒤</p></div>';

        $this->assertSame(
            '<p>앞</p><video src="https://ex.com/1.mp4" controls></video><p>중간</p><video src="https://ex.com/2.mp4"></video><div class="other"><p>뒤</p></div>',
            VideoHtml::unwrapPlayers($html)
        );
    }

    public function test_플레이어_상자가_없으면_그대로(): void
    {
        $html = '<div class="x"><video src="/file/a.mp4"></video></div>';
        $this->assertSame($html, VideoHtml::unwrapPlayers($html));
    }
}
