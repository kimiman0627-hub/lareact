/**
 * 로그인/회원가입 레이어 팝업 열기.
 * ServiceLayout 에 마운트된 <AuthModal /> 이 이벤트를 받아 표시한다.
 *
 *   import { openAuthModal } from "@/Service/Components/Auth/openAuthModal";
 *   <button onClick={() => openAuthModal("login")}>로그인</button>
 */
export type AuthMode = "login" | "register";

export const AUTH_MODAL_EVENT = "krlived:auth-modal";

export function openAuthModal(mode: AuthMode = "login") {
    window.dispatchEvent(new CustomEvent<AuthMode>(AUTH_MODAL_EVENT, { detail: mode }));
}

/** 로그인/가입 후 돌아올 현재 페이지 경로 */
export function currentPath(): string {
    return window.location.pathname + window.location.search;
}
