<?php

return [

    'user_roles' => [
        'GENERAL' => '일반회원',
        'TEST'    => '테스트회원',
        'ADMIN'   => '관리자',
    ],

    'post_sources' => [
        'DOGDRIP'  => '개드립',
        'DCINSIDE' => 'DC인사이드',
        'ETOLAND'  => '이토랜드',
        'THEQOO'   => '더쿠',
        'FOMOS'    => '포모스',
        'BOBAEDREAM'   => '보배드림',
    ],

    'post_types' => [
        'NORMAL' => '일반',
    ],

    'post_statuses' => [
        'ACTIVE' => '활성',
        'INACTIVE' => '비활성',
    ],

    'post_categories' => [
        'NOTICE' => '공지',
        'EVENT' => '이벤트',
        'FAQ' => '자주 묻는 질문',
        'FREE' => '자유게시판',
    ],

    'file_kinds' => [
        'BANNER' => '배너',
        'POST'   => '게시물',
    ],

    'banner_types' => [
        'IMAGE'  => '이미지',
        'HTML'   => 'HTML',
        'IFRAME' => 'iframe 임베드',
        'SCRIPT' => '스크립트',
        'VIDEO'  => '동영상 URL',
    ],

    'banner_statuses' => [
        'ACTIVE'   => '활성',
        'INACTIVE' => '비활성',
    ],

    'banner_positions' => [
        'MAIN_TOP'    => '메인 상단',
        'MAIN_BOTTOM' => '메인 하단',
        'SIDE1'       => '사이드1',
        'SIDE2'       => '사이드2',
        'MAIN_BOARD_CATEGORY1'   => '메인 카테고리1',
        'MAIN_BOARD_CATEGORY2'   => '메인 카테고리2',
    ],

    // 게시판 구분 (board_type)
    'board_types' => [
        'NORMAL'    => '일반',
        'SECRET'    => '비밀',
        'ANONYMOUS' => '익명',
    ],

    // 게시판 레이아웃 (board_layout)
    'board_layouts' => [
        'GENERAL' => '일반형',
        'GALLERY' => '갤러리형',
        'PHOTO'   => '포토형',
        'SIMPLE'  => '한줄게시판',
    ],

    // 게시판 상태
    'board_statuses' => [
        'ACTIVE'   => '활성',
        'INACTIVE' => '비활성',
    ],

    // options 기본값 (프론트에 전달용)
    'board_options' => [
        'permissions' => [
            'ALL'    => '전체',
            'MEMBER' => '회원',
            'ADMIN'  => '관리자',
        ],
        'point_cycles' => [
            'ONCE'     => '최초 1회',
            'DAILY'    => '일 1회',
            'PER_POST' => '작성마다',
        ],
    ],

    'board_option_defaults' => [
        'show_anonymous' => false,
        'secret_comment' => false,
        'comment_depth'  => 2,
    ],

    // 포인트 지급/차감 타입 (양수=적립, 음수=차감)
    'point_types' => [
        // 적립 (+)
        'POST_WRITE'       => '게시글 작성',
        'COMMENT_WRITE'    => '댓글 작성',
        'LOGIN'            => '로그인 지급',
        'ATTENDANCE'       => '출석 체크',
        'ATTENDANCE_BONUS' => '연속출석 보너스',
        'AD_CLICK'         => '광고 클릭',
        'RECOMMEND'        => '추천 받음',
        // 차감 (-)
        'POST_DELETE'      => '게시글 삭제',
        'COMMENT_DELETE'   => '댓글 삭제',
        'USE'              => '포인트 사용',
        'EXPIRE'           => '포인트 만료',
        // 공통
        'ADMIN_ADJUST'     => '관리자 조정',
    ],

    // 카카오 공유 JS SDK 키 (https://developers.kakao.com 에서 발급)
    'kakao_js_key' => env('KAKAO_JS_KEY', ''),

    // 크롤링 시 동영상 처리 방식
    //  LINK     : 원본 주소만 본문에 남김 (크롤링 때 우리 사이트에서 재생되는지 검사, 안 되면 제거) — 기본
    //  DOWNLOAD : 동영상 파일을 저장소(R2 등)에 저장
    //  NONE     : 본문에서 동영상 제거
    'crawl_video_mode' => strtoupper((string) env('CRAWL_VIDEO_MODE', env('CRAWL_SAVE_VIDEOS') ? 'DOWNLOAD' : 'LINK')),
    'crawl_video_modes' => [
        'LINK'     => '원본 주소 연결 (재생 검사)',
        'DOWNLOAD' => '파일 저장',
        'NONE'     => '제거',
    ],
];