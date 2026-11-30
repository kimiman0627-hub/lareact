<?php

namespace App\Http\Controllers\Service\Auth;

use App\Http\Controllers\Controller;
use App\Models\User\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use App\Lib\Stats\StatRecorder;
use App\Lib\User\PointService;
use Illuminate\Support\Facades\Cache;

class AuthController extends Controller
{
    /**
     * 로그인/가입 후 돌아갈 경로. 레이어 팝업에서 보낸 redirect(현재 페이지)를 사용하되
     * 사이트 내부 상대경로만 허용 (//evil.com, https://... 같은 외부 이동 차단).
     */
    private function safeRedirect(?string $to): string
    {
        if (!$to || !str_starts_with($to, '/') || str_starts_with($to, '//') || str_contains($to, '\\')) {
            return '/';
        }
        // 로그인/가입 페이지 자체로 돌아가지 않도록
        if (preg_match('#^/(login|register)(\?|$)#', $to)) {
            return '/';
        }
        return $to;
    }

    // 회원가입 페이지 호출
    public function showRegister()
    {
        return Inertia::render('Auth/Register');
    }

    // 회원가입 처리
    public function register(Request $request)
    {
        $request->validate([
            'name'          => 'required|string|min:2|max:20|unique:users,name',
            'email'         => 'required|string|email|max:255|unique:users',
            'password'      => 'required|string|min:8|confirmed',
            'agree_terms'   => 'accepted',
            'agree_privacy' => 'accepted',
        ], [
            'name.required'          => '닉네임을 입력해 주세요.',
            'name.min'               => '닉네임은 2자 이상이어야 합니다.',
            'name.max'               => '닉네임은 20자 이하로 입력해 주세요.',
            'name.unique'            => '이미 사용 중인 닉네임입니다.',
            'email.required'         => '이메일을 입력해 주세요.',
            'email.email'            => '올바른 이메일 형식이 아닙니다.',
            'email.unique'           => '이미 가입된 이메일입니다.',
            'password.required'      => '비밀번호를 입력해 주세요.',
            'password.min'           => '비밀번호는 8자 이상이어야 합니다.',
            'password.confirmed'     => '비밀번호 확인이 일치하지 않습니다.',
            'agree_terms.accepted'   => '이용약관에 동의해 주세요.',
            'agree_privacy.accepted' => '개인정보 수집·이용에 동의해 주세요.',
        ]);

        $user = User::create([
            'name'              => trim($request->name),
            'email'             => $request->email,
            'password'          => Hash::make($request->password),
            'terms_agreed_at'   => now(),
            'privacy_agreed_at' => now(),
        ]);

        $user->update(['last_login_at' => now()]);
        Auth::login($user);
        Cache::forget('stats.today_visitors');
        StatRecorder::recordRegister();
        return redirect($this->safeRedirect($request->input('redirect')));
    }

    // 로그인 페이지 호출
    public function showLogin()
    {
        return Inertia::render('Auth/Login');
    }

    // 로그인 처리
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ], [
            'email.required'    => '이메일을 입력해 주세요.',
            'email.email'       => '올바른 이메일 형식이 아닙니다.',
            'password.required' => '비밀번호를 입력해 주세요.',
        ]);

        if (Auth::attempt($credentials)) {
            $request->session()->regenerate();
            Auth::user()->update(['last_login_at' => now()]);
            Cache::forget('stats.today_visitors');
            StatRecorder::recordLogin();
            PointService::earnForLogin(Auth::id());
            return redirect()->intended($this->safeRedirect($request->input('redirect')));
        }

        return back()->withErrors(['email' => '이메일 또는 비밀번호가 일치하지 않습니다.']);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return redirect('/');
    }
}
