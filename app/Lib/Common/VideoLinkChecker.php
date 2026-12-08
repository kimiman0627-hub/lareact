<?php

namespace App\Lib\Common;

use GuzzleHttp\Client;

/**
 * 크롤링 본문의 <video> 를 원본 주소(외부 링크) 그대로 두되, 우리 사이트에서 실제로 재생되는지 검사.
 *
 * 게시글 화면에서 외부 동영상은 Referer 없는 iframe 으로 재생됨 (resources/js/.../wrapExternalVideos.ts).
 * 원본 CDN 이 다른 사이트 Referer 를 막는 경우(이토랜드 등)가 있어서다. 검사도 같은 조건으로 요청:
 *  - Referer 없음
 *  - Range: bytes=0-31  (앞부분만 받아 확인, 서버가 Range 를 무시해도 스트림으로 32바이트만 읽음)
 * 통과 조건: 200/206 + 텍스트(HTML 등)가 아닌 응답 + 실제 영상 파일 시그니처(mp4/mov ftyp, webm/mkv, ogg).
 * http:// 주소는 https 페이지에서 혼합 콘텐츠로 막히므로 https 로 바꿔서 검사하고, 통과하면 https 주소로 교체.
 */
class VideoLinkChecker
{
    /** @var array<string, string|null> url => 재생 가능한 url | null */
    private array $cache = [];

    public function __construct(private ?Client $client = null)
    {
    }

    /**
     * 본문 HTML 의 <video> 블록 중 재생 안 되는 것은 제거, 재생되는 것은 남김.
     * 반환: ['html' => string, 'kept' => int, 'removed' => string[] (제거된 주소)]
     */
    public function filter(string $html): array
    {
        $kept    = 0;
        $removed = [];

        // <video>...</video> 블록 (닫는 태그가 없는 <video src=...> 도 포함)
        $html = preg_replace_callback('#<video\b[^>]*>(?:.*?</video>)?#is', function (array $m) use (&$kept, &$removed) {
            $block = str_ends_with(strtolower($m[0]), '</video>') ? $m[0] : $m[0] . '</video>';
            $block = $this->checkBlock($block, $removed);
            if ($block !== '') $kept++;
            return $block;
        }, $html);

        return ['html' => $html, 'kept' => $kept, 'removed' => $removed];
    }

    /** <video>...</video> 블록 하나 검사. 재생 가능한 주소가 없으면 '' 반환. */
    private function checkBlock(string $block, array &$removed): string
    {
        $playable = false;

        // <source src> 각각 검사 — 안 되는 것만 빼고, 되는 것은 (https 로 바뀌었으면) 교체
        $block = preg_replace_callback('#<source\b[^>]*>#i', function (array $m) use (&$playable, &$removed) {
            $src = $this->srcOf($m[0]);
            $ok  = $src ? $this->playableUrl($src) : null;
            if (!$ok) {
                if ($src) $removed[] = $src;
                return '';
            }
            $playable = true;
            return $this->replaceSrc($m[0], $ok);
        }, $block);

        // <video src>
        if (preg_match('#^<video\b[^>]*>#i', $block, $vm)) {
            $videoTag = $vm[0];
            $src      = $this->srcOf($videoTag);
            if ($src) {
                $ok = $this->playableUrl($src);
                if ($ok) {
                    $playable = true;
                    $videoTag = $this->replaceSrc($videoTag, $ok);
                } else {
                    $removed[] = $src;
                    $videoTag  = preg_replace('#\s+(?<![\w-])src=(["\'])[^"\']*\1#i', '', $videoTag);
                }
            }
            if ($playable) {
                // 목록만 보고 지나가도 전체를 받지 않도록 메타데이터만 미리 로드, iOS 인라인 재생
                // preload="none" 이면 크기·첫 화면을 못 받아 검은 상자가 되므로 metadata 로 통일
                $videoTag = preg_replace('#\s+preload=(["\'])[^"\']*\1#i', '', $videoTag);
                $videoTag = substr($videoTag, 0, -1) . ' preload="metadata">';
                if (!preg_match('#\bplaysinline\b#i', $videoTag)) $videoTag = substr($videoTag, 0, -1) . ' playsinline>';
                $block = $videoTag . substr($block, strlen($vm[0]));
            }
        }

        return $playable ? $block : '';
    }

    /** 재생 가능하면 사용할 주소(https 로 바뀔 수 있음), 아니면 null. */
    public function playableUrl(string $url): ?string
    {
        $url = html_entity_decode($url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (array_key_exists($url, $this->cache)) return $this->cache[$url];

        $result = null;
        if (str_starts_with($url, 'https://')) {
            $result = $this->probe($url) ? $url : null;
        } elseif (str_starts_with($url, 'http://')) {
            $https  = 'https://' . substr($url, 7);
            $result = $this->probe($https) ? $https : null;
        }

        return $this->cache[$url] = $result;
    }

    private function probe(string $url): bool
    {
        try {
            $res = $this->client()->get($url, [
                'headers' => [
                    'Range'  => 'bytes=0-31',
                    'Accept' => '*/*',
                ],
                'stream'          => true,
                'http_errors'     => false,
                'timeout'         => 10,
                'connect_timeout' => 5,
            ]);

            if (!in_array($res->getStatusCode(), [200, 206], true)) return false;

            $type = strtolower($res->getHeaderLine('Content-Type'));
            if (str_starts_with($type, 'text/') || str_contains($type, 'json') || str_contains($type, 'xml') || str_contains($type, 'mpegurl')) {
                return false;
            }

            $body = $res->getBody();
            $head = '';
            while (strlen($head) < 32 && !$body->eof()) {
                $chunk = $body->read(32 - strlen($head));
                if ($chunk === '') break;
                $head .= $chunk;
            }
            $body->close();

            return self::looksLikeVideo($head);
        } catch (\Throwable) {
            return false;
        }
    }

    /** 영상 파일 시그니처: mp4/mov/m4v(ftyp), webm/mkv(EBML), ogg */
    public static function looksLikeVideo(string $head): bool
    {
        return substr($head, 4, 4) === 'ftyp'
            || str_starts_with($head, "\x1A\x45\xDF\xA3")
            || str_starts_with($head, 'OggS');
    }

    private function srcOf(string $tag): ?string
    {
        return preg_match('#(?<![\w-])src=(["\'])([^"\']+)\1#i', $tag, $m) ? $m[2] : null;
    }

    private function replaceSrc(string $tag, string $url): string
    {
        return preg_replace('#(?<![\w-])src=(["\'])[^"\']*\1#i', 'src="' . htmlspecialchars($url, ENT_QUOTES) . '"', $tag, 1);
    }

    private function client(): Client
    {
        return $this->client ??= new Client([
            'headers' => [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36',
            ],
        ]);
    }
}
