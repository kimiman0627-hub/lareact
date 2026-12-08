<?php

namespace Tests\Feature;

use App\Lib\Common\ContentHtml;
use Tests\TestCase;

class ContentHtmlTest extends TestCase
{
    public function test_버튼과_폼_요소는_제거하고_나머지_내용은_유지(): void
    {
        $html = '<div class="atl-view-ctrl"><p><button type="button" class="btn">수정</button><button>삭제</button></p></div>'
            . '<form action="/x"><p>본문 <b>내용</b></p><input type="text" name="q"><select><option>1</option></select><textarea>t</textarea></form>'
            . '<p>버튼이라는 글자는 유지</p><img src="/file/a.webp">';

        $this->assertSame(
            '<div class="atl-view-ctrl"><p></p></div><p>본문 <b>내용</b></p><p>버튼이라는 글자는 유지</p><img src="/file/a.webp">',
            ContentHtml::stripFormControls($html)
        );
    }
}
