import React, { useState } from "react";
import { http } from "@/Utils/http";
import { AuthAlert, AuthButton, AuthField } from "@/Service/Components/Auth/AuthUI";
import { currentPath } from "@/Service/Components/Auth/openAuthModal";

interface LoginFormProps {
    /** true 면 로그인 후 현재 페이지에 머무름 (레이어 팝업용) */
    stayOnPage?: boolean;
}

export default function LoginForm({ stayOnPage = false }: LoginFormProps) {
    const [values, setValues] = useState({ email: "", password: "" });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const set = (k: keyof typeof values, v: string) => setValues((s) => ({ ...s, [k]: v }));

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        setErrors({});
        setProcessing(true);
        http.post("/login", { ...values, ...(stayOnPage ? { redirect: currentPath() } : {}) }, {
            onError: (err) => {
                setErrors(err as Record<string, string>);
                setValues((s) => ({ ...s, password: "" }));
            },
            onFinish: () => setProcessing(false),
        });
    };

    // "이메일 또는 비밀번호가 일치하지 않습니다" 는 폼 상단에, 형식 오류는 칸 아래에
    const credentialError = errors.email?.includes("일치") ? errors.email : undefined;

    return (
        <form onSubmit={submit} className="space-y-4" noValidate>
            <AuthAlert message={credentialError} />
            <AuthField
                label="이메일"
                name="email"
                type="email"
                autoComplete="email"
                autoFocus
                placeholder="example@email.com"
                value={values.email}
                onChange={(e) => set("email", e.target.value)}
                error={credentialError ? undefined : errors.email}
            />
            <AuthField
                label="비밀번호"
                name="password"
                type="password"
                autoComplete="current-password"
                placeholder="비밀번호를 입력하세요"
                value={values.password}
                onChange={(e) => set("password", e.target.value)}
                error={errors.password}
            />
            <div className="pt-1">
                <AuthButton loading={processing} disabled={!values.email || !values.password}>
                    {processing ? "로그인 중..." : "로그인"}
                </AuthButton>
            </div>
        </form>
    );
}
