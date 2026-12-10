<?php

namespace Tests\Feature;

use App\Models\Board\Board;
use App\Models\Board\Post;
use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 검색로봇은 JS 를 실행하지 않으므로 제목·설명·OG 태그가 서버 HTML 에 있어야 한다.
 */
class SeoMetaTest extends TestCase
{
    use RefreshDatabase;

    public function test_메인_서버HTML에_제목과_OG태그(): void
    {
        $html = $this->get('/')->assertStatus(200)->getContent();

        $this->assertMatchesRegularExpression('#<title inertia>[^<]*커뮤니티 포털</title>#u', $html);
        $this->assertStringContainsString('<meta name="description" content="다양한 주제', $html);
        $this->assertStringContainsString('<meta property="og:title"', $html);
        $this->assertStringContainsString('<meta property="og:description"', $html);
    }

    public function test_게시글_서버HTML에_글제목(): void
    {
        $board = Board::factory()->create();
        $post  = Post::factory()->create([
            'user_id'       => User::factory()->create()->id,
            'post_category' => $board->category,
            'title'         => '테스트 <제목> & 특수문자',
        ]);

        $html = $this->get('/post/' . $post->post_id)->assertStatus(200)->getContent();

        $this->assertStringContainsString('<title inertia>테스트 &lt;제목&gt; &amp; 특수문자 |', $html);
        $this->assertStringContainsString('<meta property="og:type" content="article"', $html);
    }
}
