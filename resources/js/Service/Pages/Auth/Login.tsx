import React from "react";
import { Link } from "@inertiajs/react";
import ServiceLayout from "../../Layouts/ServiceLayout";
import { AuthCard } from "@/Service/Components/Auth/AuthUI";
import LoginForm from "@/Service/Components/Auth/LoginForm";

/** /login 직접 접근·로그인 필요 페이지 리다이렉트용 (평소엔 레이어 팝업 사용) */
export default function Login() {
    return (
        <ServiceLayout sidebar={false}>
            <AuthCard
                title="로그인"
                subtitle="KRLived에 오신 것을 환영합니다"
                footer={
                    <>
                        아직 회원이 아니신가요?{" "}
                        <Link href="/register" className="font-semibold text-blue-600 hover:text-blue-700">
                            회원가입
                        </Link>
                    </>
                }
            >
                <LoginForm />
            </AuthCard>
        </ServiceLayout>
    );
}
