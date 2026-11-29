import React, { useState } from "react";
import { Link } from "@inertiajs/react";
import { http } from "@/Utils/http";
import ServiceLayout from "../../Layouts/ServiceLayout";
import { AuthAlert, AuthButton, AuthCard, AuthField } from "@/Service/Components/Auth/AuthUI";

type AgreeKey = "agree_terms" | "agree_privacy";

const AGREEMENTS: { key: AgreeKey; label: string; href: string }[] = [
    { key: "agree_terms", label: "이용약관 동의", href: "/terms" },
    { key: "agree_privacy", label: "개인정보 수집·이용 동의", href: "/privacy" },
];

export default function Register() {
    const [values, setValues] = useState({
        name: "",
        email: "",
        password: "",
        password_confirmation: "",
        agree_terms: false,
        agree_privacy: false,
    });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const set = <K extends keyof typeof values>(k: K, v: (typeof values)[K]) =>
        setValues((s) => ({ ...s, [k]: v }));

    const allAgreed = values.agree_terms && values.agree_privacy;
    const toggleAll = () => setValues((s) => ({ ...s, agree_terms: !allAgreed, agree_privacy: !allAgreed }));

    const pwTooShort = values.password.length > 0 && values.password.length < 8;
    const pwMismatch = values.password_confirmation.length > 0 && values.password !== values.password_confirmation;

    const canSubmit =
        values.name.trim().length >= 2 &&
        values.email.length > 0 &&
        values.password.length >= 8 &&
        values.password === values.password_confirmation &&
        allAgreed;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        setErrors({});
        setProcessing(true);
        http.post("/register", values, {
            onError: (err) => setErrors(err as Record<string, string>),
            onFinish: () => setProcessing(false),
        });
    };

    const agreeError = errors.agree_terms || errors.agree_privacy;

    return (
        <ServiceLayout sidebar={false}>
            <AuthCard
                title="회원가입"
                subtitle="가입하고 글쓰기·댓글·출석 포인트를 이용해 보세요"
                footer={
                    <>
                        이미 회원이신가요?{" "}
                        <Link href="/login" className="font-semibold text-blue-600 hover:text-blue-700">
                            로그인
                        </Link>
                    </>
                }
            >
                <form onSubmit={submit} className="space-y-4" noValidate>
                    <AuthField
                        label="닉네임"
                        name="name"
                        autoComplete="nickname"
                        autoFocus
                        maxLength={20}
                        placeholder="2~20자"
                        value={values.name}
                        onChange={(e) => set("name", e.target.value)}
                        error={errors.name}
                        hint="게시글과 댓글에 표시되는 이름입니다."
                    />
                    <AuthField
                        label="이메일"
                        name="email"
                        type="email"
                        autoComplete="email"
                        placeholder="example@email.com"
                        value={values.email}
                        onChange={(e) => set("email", e.target.value)}
                        error={errors.email}
                        hint="로그인 아이디로 사용됩니다."
                    />
                    <AuthField
                        label="비밀번호"
                        name="password"
                        type="password"
                        autoComplete="new-password"
                        placeholder="8자 이상"
                        value={values.password}
                        onChange={(e) => set("password", e.target.value)}
                        error={errors.password ?? (pwTooShort ? "비밀번호는 8자 이상이어야 합니다." : undefined)}
                        hint="8자 이상 입력해 주세요."
                    />
                    <AuthField
                        label="비밀번호 확인"
                        name="password_confirmation"
                        type="password"
                        autoComplete="new-password"
                        placeholder="비밀번호를 한 번 더 입력하세요"
                        value={values.password_confirmation}
                        onChange={(e) => set("password_confirmation", e.target.value)}
                        error={pwMismatch ? "비밀번호가 일치하지 않습니다." : undefined}
                    />

                    {/* 약관 동의 */}
                    <div className="rounded-xl border border-slate-200 bg-slate-50/60">
                        <label className="flex cursor-pointer items-center gap-2.5 border-b border-slate-200 px-4 py-3">
                            <input
                                type="checkbox"
                                checked={allAgreed}
                                onChange={toggleAll}
                                className="h-4 w-4 rounded border-slate-300 accent-blue-600"
                            />
                            <span className="text-sm font-semibold text-slate-800">전체 동의</span>
                        </label>
                        <div className="space-y-2.5 px-4 py-3">
                            {AGREEMENTS.map(({ key, label, href }) => (
                                <div key={key} className="flex items-center gap-2.5">
                                    <input
                                        id={key}
                                        type="checkbox"
                                        checked={values[key]}
                                        onChange={(e) => set(key, e.target.checked)}
                                        className="h-4 w-4 rounded border-slate-300 accent-blue-600"
                                    />
                                    <label htmlFor={key} className="flex-1 cursor-pointer text-[13px] text-slate-600">
                                        <span className="mr-1 font-medium text-blue-600">[필수]</span>
                                        {label}
                                    </label>
                                    <a
                                        href={href}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        className="text-xs text-slate-400 underline-offset-2 hover:text-slate-600 hover:underline"
                                    >
                                        보기
                                    </a>
                                </div>
                            ))}
                        </div>
                    </div>
                    <AuthAlert message={agreeError} />

                    <div className="pt-1">
                        <AuthButton loading={processing} disabled={!canSubmit}>
                            {processing ? "가입 중..." : "가입하기"}
                        </AuthButton>
                    </div>
                </form>
            </AuthCard>
        </ServiceLayout>
    );
}
