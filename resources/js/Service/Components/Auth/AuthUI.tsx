import React from "react";

/** 로그인/회원가입 페이지 공통 카드 (사이드바 없는 가운데 정렬 레이아웃용) */
export function AuthCard({ title, subtitle, children, footer }: {
    title: string;
    subtitle?: string;
    children: React.ReactNode;
    footer?: React.ReactNode;
}) {
    return (
        <div className="mx-auto w-full max-w-[420px] py-6 sm:py-10">
            <div className="mb-6 text-center">
                <h1 className="text-2xl font-bold tracking-tight text-slate-900">{title}</h1>
                {subtitle && <p className="mt-1.5 text-sm text-slate-500">{subtitle}</p>}
            </div>
            <div className="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm sm:p-7">{children}</div>
            {footer && <div className="mt-5 text-center text-sm text-slate-500">{footer}</div>}
        </div>
    );
}

interface AuthFieldProps extends React.InputHTMLAttributes<HTMLInputElement> {
    label: string;
    error?: string;
    hint?: string;
}

/** 라벨 + 입력칸 + 안내/에러 문구 */
export function AuthField({ label, error, hint, id, className = "", ...props }: AuthFieldProps) {
    const inputId = id ?? props.name;
    return (
        <div>
            <label htmlFor={inputId} className="mb-1.5 block text-[13px] font-medium text-slate-700">
                {label}
            </label>
            <input
                id={inputId}
                {...props}
                aria-invalid={!!error}
                className={`h-11 w-full rounded-lg border bg-white px-3.5 text-sm text-slate-900 outline-none transition placeholder:text-slate-400 focus:ring-4 ${
                    error
                        ? "border-red-300 focus:border-red-400 focus:ring-red-500/10"
                        : "border-slate-200 focus:border-blue-500 focus:ring-blue-500/10"
                } ${className}`}
            />
            {error ? (
                <p className="mt-1.5 text-xs text-red-500">{error}</p>
            ) : hint ? (
                <p className="mt-1.5 text-xs text-slate-400">{hint}</p>
            ) : null}
        </div>
    );
}

/** 주 버튼 (로딩 스피너 포함) */
export function AuthButton({ loading, children, ...props }: React.ButtonHTMLAttributes<HTMLButtonElement> & { loading?: boolean }) {
    return (
        <button
            type="submit"
            {...props}
            disabled={loading || props.disabled}
            className="flex h-11 w-full items-center justify-center gap-2 rounded-lg bg-blue-600 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
        >
            {loading && (
                <svg className="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="10" stroke="currentColor" strokeWidth="3" className="opacity-25" />
                    <path d="M22 12a10 10 0 0 0-10-10" stroke="currentColor" strokeWidth="3" strokeLinecap="round" />
                </svg>
            )}
            {children}
        </button>
    );
}

/** 폼 상단 에러 박스 (필드에 붙지 않는 에러용) */
export function AuthAlert({ message }: { message?: string }) {
    if (!message) return null;
    return (
        <div className="rounded-lg border border-red-100 bg-red-50 px-3.5 py-2.5 text-[13px] text-red-600">{message}</div>
    );
}
