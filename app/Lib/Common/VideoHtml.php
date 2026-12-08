<?php

namespace App\Lib\Common;

/**
 * 크롤링 본문의 동영상 HTML 정리.
 */
class VideoHtml
{
    /**
     * 원본 사이트의 자체 동영상 플레이어 UI 를 걷어내고 <video> 만 남김.
     *
     * 이토랜드: <div class="content-video-wrapper"> 안에 <video> + 로딩 아이콘·큰 재생 버튼·컨트롤 바가
     * Tailwind 클래스로 들어 있어, 우리 사이트(같은 Tailwind)에서 영상 위에 그려지고 고정 높이로 검은 여백이 생김.
     * 보배드림: <div class="content-video-wrap" style="width:640px;height:400px"> 고정 크기 검은 상자 (모바일에서 넘침).
     * 동영상이 이미 빠진 빈 상자는 통째로 제거.
     * 나머지 HTML 은 그대로 두려고 DOM 재직렬화 대신 div 깊이를 세어 해당 상자만 교체한다.
     */
    public static function unwrapPlayers(string $html): string
    {
        $offset = 0;
        $open   = '#<div\b[^>]*class=["\'][^"\']*(?<![\w-])content-video-wrap(?:per)?(?![\w-])[^"\']*["\'][^>]*>#i';

        while (preg_match($open, $html, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $m[0][1];
            $pos   = $start + strlen($m[0][0]);
            $depth = 1;

            while ($depth > 0 && preg_match('#<(/?)div\b[^>]*>#i', $html, $t, PREG_OFFSET_CAPTURE, $pos)) {
                $depth += $t[1][0] === '/' ? -1 : 1;
                $pos    = $t[0][1] + strlen($t[0][0]);
            }
            if ($depth > 0) {
                break; // 닫는 태그가 맞지 않으면 손대지 않음
            }

            $box = substr($html, $start, $pos - $start);
            preg_match_all('#<video\b[^>]*>.*?</video>#is', $box, $v);
            $replacement = implode('', $v[0]);

            $html   = substr_replace($html, $replacement, $start, $pos - $start);
            $offset = $start + strlen($replacement);
        }

        return $html;
    }
}
