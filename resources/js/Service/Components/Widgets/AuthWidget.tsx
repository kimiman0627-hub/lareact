import React, { useState } from "react";
import { Link, usePage } from "@inertiajs/react";
import { http } from "@/Utils/http";
import type { User, SharedProps } from "@/types";
import { currentPath, openAuthModal } from "@/Service/Components/Auth/openAuthModal";

function LoginForm() {
    const [form, setForm] = useState({ email: "", password: "" });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [loading, setLoading] = useState(false);

    const set = (k: string, v: string) => setForm((f) => ({ ...f, [k]: v }));

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setErrors({});
        http.post("/login", { ...form, redirect: currentPath() }, {
            onLoading: setLoading,
            onError: (errs) => setErrors(errs as Record<string, string>),
        });
    };

    const inputCls =
        "h-10 w-full rounded-lg border border-slate-200 bg-white px-3 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10";

    return (
        <form onSubmit={handleSubmit} className="space-y-2 p-4" noValidate>
            <input type="email" value={form.email} onChange={(e) => set("email", e.target.value)}
                placeholder="이메일" aria-label="이메일" autoComplete="email" className={inputCls} />
            <input type="password" value={form.password} onChange={(e) => set("password", e.target.value)}
                placeholder="비밀번호" aria-label="비밀번호" autoComplete="current-password" className={inputCls} />
            {(errors.email || errors.password) && (
                <p className="px-0.5 text-xs text-red-500">{errors.email || errors.password}</p>
            )}
            <button type="submit" disabled={loading || !form.email || !form.password}
                className="h-10 w-full rounded-lg bg-blue-600 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50">
                {loading ? "로그인 중..." : "로그인"}
            </button>
            <button type="button" onClick={() => openAuthModal("register")}
                className="flex h-10 w-full items-center justify-center rounded-lg border border-slate-200 text-sm font-medium text-slate-600 transition hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900">
                회원가입
            </button>
        </form>
    );
}

interface UserPanelProps {
    user: User;
}

function UserPanel({ user }: UserPanelProps) {
    return (
        <div className="px-4 py-4 space-y-3">
            <div className="flex items-center gap-3">
                <div className="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center shrink-0">
                    <span className="text-sm font-bold text-blue-600">{user.name?.[0] ?? "?"}</span>
                </div>
                <div className="min-w-0">
                    <p className="text-sm font-semibold text-slate-800 truncate">{user.name}</p>
                    <p className="text-xs text-slate-400 truncate">{user.email}</p>
                </div>
            </div>
            <Link href="/mypage?tab=points"
                className="flex items-center justify-between px-3 py-2 bg-amber-50 rounded-lg hover:bg-amber-100 transition">
                <span className="text-xs text-slate-500">보유 포인트</span>
                <span className="text-sm font-bold text-amber-500">{(user.point ?? 0).toLocaleString()}<span className="text-[10px] font-normal text-slate-400 ml-0.5">P</span></span>
            </Link>
            <div className="grid grid-cols-2 gap-1.5 text-xs">
                <Link href="/mypage?tab=posts" className="text-center py-2 bg-slate-100 hover:bg-slate-200 rounded text-slate-600 transition">내 게시글</Link>
                <Link href="/mypage?tab=comments" className="text-center py-2 bg-slate-100 hover:bg-slate-200 rounded text-slate-600 transition">내 댓글</Link>
                <Link href="/mypage?tab=scraps" className="text-center py-2 bg-slate-100 hover:bg-slate-200 rounded text-slate-600 transition">내 스크랩</Link>
                <Link href="/mypage?tab=inquiries" className="text-center py-2 bg-slate-100 hover:bg-slate-200 rounded text-slate-600 transition">내 문의</Link>
                <Link href="/mypage?tab=password" className="col-span-2 text-center py-2 bg-slate-100 hover:bg-slate-200 rounded text-slate-600 transition">비밀번호 변경</Link>
            </div>
            <Link href="/logout" method="post" as="button"
                className="w-full text-sm text-slate-500 hover:text-red-500 border border-gray-200 rounded py-1.5 transition">
                로그아웃
            </Link>
        </div>
    );
}

export default function AuthWidget() {
    const { auth } = usePage<SharedProps>().props;

    if (auth?.user) {
        return (
            <div className="bg-white rounded-lg shadow-sm border border-gray-100 overflow-hidden">
                <div className="px-4 py-2.5 border-b border-gray-100 bg-slate-50">
                    <span className="text-xs font-bold text-slate-600 uppercase tracking-wide">내 정보</span>
                </div>
                <UserPanel user={auth.user} />
            </div>
        );
    }

    return (
        <div className="bg-white rounded-lg shadow-sm border border-gray-100 overflow-hidden">
            <div className="px-4 pt-4">
                <p className="text-sm font-bold text-slate-800">로그인</p>
                <p className="mt-0.5 text-xs text-slate-400">로그인하고 출석 포인트를 받아보세요</p>
            </div>
            <LoginForm />
        </div>
    );
}
