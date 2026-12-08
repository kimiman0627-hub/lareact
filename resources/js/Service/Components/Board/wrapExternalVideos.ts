/**
 * 게시글 본문의 외부(크롤링 원본) 동영상을 Referer 없는 iframe 으로 감싸기.
 *
 * 이토랜드 등 원본 사이트 CDN 은 다른 사이트 Referer 로 오는 동영상 요청을 차단(403)하고
 * Referer 가 없으면 허용한다. <video> 에는 referrerpolicy 속성이 없고, 페이지 전체를 no-referrer 로
 * 바꾸면 우리 /file/ 프록시(Referer 검사)가 막히므로, 동영상만 srcdoc iframe 안에서
 * <meta name="referrer" content="no-referrer"> 로 재생한다.
 *
 * - sandbox="allow-scripts" (allow-same-origin 없음): 크롤링 HTML 이 우리 페이지에 접근 못 함
 * - iframe 안 스크립트가 영상 크기를 postMessage → 부모가 비율 조정 (useExternalVideoSizing)
 * - 우리 저장소 동영상(/file/..., /storage/... 상대 경로)은 그대로 둔다
 * - 문자열 변환이라 SSR 에서도 동일하게 동작
 */

export const EXTERNAL_VIDEO_MESSAGE = "krlived:external-video";

const VIDEO_BLOCK = /<video\b[^>]*>[\s\S]*?<\/video>/gi;
// data-src 등은 제외한 진짜 src 속성
const SRC_ATTR = /(?<![\w-])src\s*=\s*["']([^"']+)["']/gi;
const HAS_SRC = /(?<![\w-])src\s*=/i;

/** 지연 로딩(data-src)만 있는 <video>/<source> 는 src 로 바꿈 (이미 저장된 이토랜드 글 대응) */
function promoteDataSrc(block: string): string {
    return block.replace(/<(video|source)\b([^>]*)>/gi, (tag, name: string, attrs: string) =>
        HAS_SRC.test(attrs) ? tag : `<${name}${attrs.replace(/(?<![\w-])data-src(\s*=)/i, "src$1")}>`,
    );
}

function isExternal(src: string): boolean {
    return /^(https?:)?\/\//i.test(src.trim());
}

function escapeAttr(html: string): string {
    return html.replace(/&/g, "&amp;").replace(/"/g, "&quot;");
}

/** 크롤링 HTML 의 인라인 이벤트 핸들러·스크립트 제거 */
function stripActive(html: string): string {
    return html
        .replace(/<script\b[\s\S]*?<\/script>/gi, "")
        .replace(/\s+on[a-z]+\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, "");
}

/**
 * <video ...> 여는 태그에 재생 속성 보장.
 * - GIF 를 mp4 로 바꾼 영상(data-gif="true"): GIF 처럼 자동·반복·음소거 재생, 컨트롤 없음
 * - 일반 영상: 컨트롤 표시, preload="none" 은 크기·첫 화면을 못 받아 검은 상자가 되므로 metadata 로
 */
function ensureVideoAttrs(block: string): string {
    return block.replace(/^<video\b([^>]*)>/i, (_m, attrs: string) => {
        let a = attrs.replace(/\s+preload\s*=\s*("[^"]*"|'[^']*'|[^\s>]+)/gi, "");
        if (!/\bplaysinline\b/i.test(a)) a += " playsinline";
        if (/\bdata-gif\s*=\s*["']?true/i.test(a)) {
            a = a.replace(/\s+controls(\s*=\s*("[^"]*"|'[^']*'))?/gi, "");
            for (const flag of ["autoplay", "muted", "loop"]) {
                if (!new RegExp(`\\b${flag}\\b`, "i").test(a)) a += ` ${flag}`;
            }
            a += ' preload="auto"';
        } else {
            // 일반 영상: 원본 사이트가 붙인 음소거·반복 제거 (재생 누르면 소리 나게)
            a = a.replace(/\s+(muted|loop)(\s*=\s*("[^"]*"|'[^']*'))?(?=[\s>]|$)/gi, "");
            if (!/\bcontrols\b/i.test(a)) a += " controls";
            a += ' preload="metadata"';
        }
        return `<video${a}>`;
    });
}

function frameDoc(videoHtml: string, id: number): string {
    return (
        '<!doctype html><html><head><meta charset="utf-8"><meta name="referrer" content="no-referrer">' +
        "<style>html,body{margin:0;height:100%;background:#000;overflow:hidden}" +
        "video{display:block;width:100%;height:100%;object-fit:contain}</style></head><body>" +
        videoHtml +
        "<script>(function(){var v=document.querySelector('video');if(!v)return;" +
        `function post(d){d.type='${EXTERNAL_VIDEO_MESSAGE}';d.id=${id};parent.postMessage(d,'*')}` +
        "function size(){if(v.videoWidth)post({w:v.videoWidth,h:v.videoHeight})}" +
        "v.addEventListener('loadedmetadata',size);if(v.readyState>=1)size();" +
        "v.addEventListener('error',function(){if(v.error||v.networkState===3)post({error:true})},true);" +
        "})()</script></body></html>"
    );
}

// 디시 동영상 플레이어 iframe: 디시 밖에서는 빈 화면(디시 Referer 만 허용) → 이미 저장된 글에서 숨김
const DC_MOVIE_IFRAME = /<iframe\b[^>]*dcinside\.com\/board\/movie\/[^>]*>(\s*<\/iframe>)?/gi;

export function wrapExternalVideos(html: string): string {
    if (!html) return html;
    html = html.replace(DC_MOVIE_IFRAME, "");
    if (!/<video\b/i.test(html)) return html;

    let id = 0;
    return html.replace(VIDEO_BLOCK, (original) => {
        const block = promoteDataSrc(original);
        const srcs = Array.from(block.matchAll(SRC_ATTR), (m) => m[1]);
        if (!srcs.some(isExternal)) return block;

        id += 1;
        const video = ensureVideoAttrs(stripActive(block));
        return (
            `<iframe data-external-video="${id}" title="동영상" class="external-video"` +
            ' sandbox="allow-scripts allow-presentation" referrerpolicy="no-referrer"' +
            ' allow="autoplay; fullscreen; picture-in-picture" allowfullscreen loading="lazy"' +
            ' style="display:block;border:0;width:100%;max-width:100%;aspect-ratio:16/9;margin:0.75rem auto;background:#000;border-radius:0.5rem"' +
            ` srcdoc="${escapeAttr(frameDoc(video, id))}"></iframe>`
        );
    });
}

/**
 * iframe 이 보내는 영상 크기로 비율 조정 (세로 영상은 화면 높이 75% 이내), 재생 실패 시 숨김.
 * container: 본문 DOM 을 담은 ref
 */
export function handleExternalVideoMessage(container: HTMLElement | null, e: MessageEvent): void {
    const d = e.data;
    if (!container || !d || d.type !== EXTERNAL_VIDEO_MESSAGE) return;

    const frame = Array.from(container.querySelectorAll<HTMLIFrameElement>("iframe[data-external-video]"))
        .find((f) => f.contentWindow === e.source);
    if (!frame) return;

    if (d.error) {
        frame.style.display = "none";
        return;
    }

    const w = Number(d.w), h = Number(d.h);
    if (w > 0 && h > 0) {
        frame.style.aspectRatio = `${w} / ${h}`;
        frame.style.width = `min(100%, calc(75vh * ${w} / ${h}))`;
    }
}
