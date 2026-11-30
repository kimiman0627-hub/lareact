<?php

namespace Tests\Feature;

use App\Models\User\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    // ────────────────────────────────────────────────
    // 회원가입
    // ────────────────────────────────────────────────

    public function test_회원가입_성공(): void
    {
        $response = $this->post('/register', [
            'name'                  => '테스터',
            'email'                 => 'test@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
            'agree_terms'           => true,
            'agree_privacy'         => true,
        ]);

        $response->assertRedirect('/');
        $this->assertDatabaseHas('users', ['email' => 'test@example.com']);
        $this->assertNotNull(User::where('email', 'test@example.com')->value('terms_agreed_at'));
        $this->assertNotNull(User::where('email', 'test@example.com')->value('privacy_agreed_at'));
        $this->assertAuthenticated();
    }

    public function test_회원가입_약관_미동의(): void
    {
        $response = $this->post('/register', [
            'name'                  => '테스터',
            'email'                 => 'test@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
            'agree_terms'           => true,
        ]);

        $response->assertSessionHasErrors('agree_privacy');
        $response->assertSessionDoesntHaveErrors('agree_terms');
        $this->assertGuest();
    }

    public function test_회원가입_닉네임_중복(): void
    {
        User::factory()->create(['name' => '테스터']);

        $response = $this->post('/register', [
            'name'                  => '테스터',
            'email'                 => 'new@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
            'agree_terms'           => true,
            'agree_privacy'         => true,
        ]);

        $response->assertSessionHasErrors('name');
        $this->assertGuest();
    }

    public function test_회원가입_이메일_중복(): void
    {
        User::factory()->create(['email' => 'test@example.com']);

        $response = $this->post('/register', [
            'name'                  => '테스터',
            'email'                 => 'test@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_회원가입_비밀번호_불일치(): void
    {
        $response = $this->post('/register', [
            'name'                  => '테스터',
            'email'                 => 'test@example.com',
            'password'              => 'password123',
            'password_confirmation' => 'different123',
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_회원가입_비밀번호_8자_미만(): void
    {
        $response = $this->post('/register', [
            'name'                  => '테스터',
            'email'                 => 'test@example.com',
            'password'              => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    // ────────────────────────────────────────────────
    // 로그인
    // ────────────────────────────────────────────────

    public function test_로그인_성공(): void
    {
        User::factory()->create([
            'email'    => 'test@example.com',
            'password' => Hash::make('password123'),
        ]);

        $response = $this->post('/login', [
            'email'    => 'test@example.com',
            'password' => 'password123',
        ]);

        $response->assertRedirect('/');
        $this->assertAuthenticated();
    }

    public function test_로그인_팝업_현재페이지로_복귀(): void
    {
        User::factory()->create([
            'email'    => 'test@example.com',
            'password' => Hash::make('password123'),
        ]);

        $response = $this->post('/login', [
            'email'    => 'test@example.com',
            'password' => 'password123',
            'redirect' => '/post/123?page=2',
        ]);

        $response->assertRedirect('/post/123?page=2');
        $this->assertAuthenticated();
    }

    public function test_로그인_외부주소_리다이렉트_차단(): void
    {
        User::factory()->create([
            'email'    => 'test@example.com',
            'password' => Hash::make('password123'),
        ]);

        foreach (['//evil.com', 'https://evil.com', '/\\evil.com', '/login'] as $to) {
            $response = $this->post('/login', [
                'email'    => 'test@example.com',
                'password' => 'password123',
                'redirect' => $to,
            ]);
            $response->assertRedirect('/');
            $this->post('/logout');
        }
    }

    public function test_로그인_비밀번호_틀림(): void
    {
        User::factory()->create([
            'email'    => 'test@example.com',
            'password' => Hash::make('password123'),
        ]);

        $response = $this->post('/login', [
            'email'    => 'test@example.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_로그인_존재하지_않는_이메일(): void
    {
        $response = $this->post('/login', [
            'email'    => 'nobody@example.com',
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    // ────────────────────────────────────────────────
    // 로그아웃
    // ────────────────────────────────────────────────

    public function test_로그아웃(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->post('/logout');

        $response->assertRedirect('/');
        $this->assertGuest();
    }
}
