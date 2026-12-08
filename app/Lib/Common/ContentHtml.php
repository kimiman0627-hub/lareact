<?php

namespace App\Lib\Common;

/**
 * 크롤링 본문 HTML 정리 (게시글 본문에 있으면 안 되는 요소 제거).
 */
class ContentHtml
{
    /**
     * 버튼·폼 요소 제거.
     * 작성자가 뉴스 기사 등을 복사해 붙이면서 딸려온 "수정/삭제" 버튼, 원본 사이트 플레이어 버튼,
     * 입력칸 등이 우리 사이트에서 실제 버튼처럼 보이는 문제 방지. <form> 은 태그만 지우고 안의 내용은 남김.
     */
    public static function stripFormControls(string $html): string
    {
        return preg_replace(
            [
                '#<button\b[^>]*>.*?</button>#is',
                '#<(select|textarea)\b[^>]*>.*?</\1>#is',
                '#<(button|input|select|textarea)\b[^>]*/?>#i',
                '#</?form\b[^>]*>#i',
            ],
            '',
            $html
        );
    }
}
