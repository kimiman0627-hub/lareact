import React from "react";
import { Link } from "@inertiajs/react";
import ServiceLayout from "../../Layouts/ServiceLayout";
import { AuthCard } from "@/Service/Components/Auth/AuthUI";
import RegisterForm from "@/Service/Components/Auth/RegisterForm";

/** /register 직접 접근용 (평소엔 레이어 팝업 사용) */
export default function Register() {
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
                <RegisterForm />
            </AuthCard>
        </ServiceLayout>
    );
}
