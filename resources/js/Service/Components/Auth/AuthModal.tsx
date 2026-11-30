import React, { useEffect, useState } from "react";
import { usePage } from "@inertiajs/react";
import type { SharedProps } from "@/types";
import { AUTH_MODAL_EVENT, type AuthMode } from "@/Service/Components/Auth/openAuthModal";
import LoginForm from "@/Service/Components/Auth/LoginForm";
import RegisterForm from "@/Service/Components/Auth/RegisterForm";

const COPY: Record<AuthMode, { title: string; subtitle: string }> = {
    login: { title: "로그인", subtitle: "KRLived에 오신 것을 환영합니다" },
    register: { title: "회원가입", subtitle: "가입하고 글쓰기·댓글·출석 포인트를 이용해 보세요" },
};

/** 로그인/회원가입 레이어 팝업. ServiceLayout 에 한 번 마운트, openAuthModal() 로 연다. */
export default function AuthModal() {
    const { auth } = usePage<SharedProps>().props;
    const [mode, setMode] = useState<AuthMode | null>(null);

    // openAuthModal() 이벤트 수신
    useEffect(() => {
        const onOpen = (e: Event) => setMode((e as CustomEvent<AuthMode>).detail ?? "login");
        window.addEventListener(AUTH_MODAL_EVENT, onOpen);
        return () => window.removeEventListener(AUTH_MODAL_EVENT, onOpen);
    }, []);

    // 로그인/가입 성공 → 페이지 props 갱신으로 auth.user 생김 → 닫기
    useEffect(() => {
        if (auth?.user) setMode(null);
    }, [auth?.user]);

    // ESC 닫기 + 뒤 페이지 스크롤 잠금
    useEffect(() => {
        if (!mode) return;
        const onKey = (e: KeyboardEvent) => e.key === "Escape" && setMode(null);
        const prevOverflow = document.body.style.overflow;
        document.body.style.overflow = "hidden";
        window.addEventListener("keydown", onKey);
        return () => {
            document.body.style.overflow = prevOverflow;
            window.removeEventListener("keydown", onKey);
        };
    }, [mode]);

    if (!mode || auth?.user) return null;

    const other: AuthMode = mode === "login" ? "register" : "login";

    return (
        <div className="fixed inset-0 z-[100] overflow-y-auto" role="dialog" aria-modal="true" aria-labelledby="auth-modal-title">
            <div className="fixed inset-0 bg-slate-900/50 backdrop-blur-[2px]" onClick={() => setMode(null)} />

            <div className="relative flex min-h-full items-start justify-center px-4 py-10 sm:items-center">
                <div className="relative w-full max-w-[420px] rounded-2xl bg-white p-6 shadow-2xl sm:p-7">
                    <button
                        onClick={() => setMode(null)}
                        className="absolute right-3 top-3 rounded-lg p-2 text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                        aria-label="닫기"
                    >
                        <svg className="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={2} strokeLinecap="round">
                            <path d="M18 6 6 18" />
                            <path d="m6 6 12 12" />
                        </svg>
                    </button>

                    <div className="mb-6 pr-8">
                        <h2 id="auth-modal-title" className="text-xl font-bold tracking-tight text-slate-900">
                            {COPY[mode].title}
                        </h2>
                        <p className="mt-1 text-sm text-slate-500">{COPY[mode].subtitle}</p>
                    </div>

                    {/* key 로 모드 전환 시 입력값/에러 초기화 */}
                    {mode === "login" ? <LoginForm key="login" stayOnPage /> : <RegisterForm key="register" stayOnPage />}

                    <p className="mt-5 text-center text-sm text-slate-500">
                        {mode === "login" ? "아직 회원이 아니신가요? " : "이미 회원이신가요? "}
                        <button onClick={() => setMode(other)} className="font-semibold text-blue-600 hover:text-blue-700">
                            {COPY[other].title}
                        </button>
                    </p>
                </div>
            </div>
        </div>
    );
}
