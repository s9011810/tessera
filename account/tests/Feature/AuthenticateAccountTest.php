<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\LoginFailureReason;
use App\Http\Middleware\VerifyServiceTokenMiddleware;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthenticateAccountTest extends TestCase
{
    use RefreshDatabase;

    private array $redisKeysToClean = [];

    /**
     * 路由本身掛了 verify.service.token middleware（僅供 token 服務以 Service JWT 呼叫）。
     * 這裡只驗證 authenticate() 的業務邏輯本身，Service JWT 的驗證是另一層獨立關注點，
     * 因此測試時略過此 middleware；middleware 確實掛在路由上這件事由
     * test_authenticate_route_requires_service_token_middleware() 另外驗證。
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(VerifyServiceTokenMiddleware::class);
    }

    protected function tearDown(): void
    {
        if ($this->redisKeysToClean !== []) {
            Redis::del($this->redisKeysToClean);
        }

        parent::tearDown();
    }

    private function createUser(string $account, string $password, array $extra = []): User
    {
        $user = User::create([
            'account' => $account,
            'password' => $password,
        ]);

        if ($extra !== []) {
            $user->forceFill($extra)->save();
        }

        return $user;
    }

    private function authenticate(string $account, string $password, string $ip): TestResponse
    {
        $this->redisKeysToClean[] = "login_attempts:account:{$account}";
        $this->redisKeysToClean[] = "login_attempts:ip:{$ip}";

        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/account/authenticate', [
                'account' => $account,
                'password' => $password,
            ]);
    }

    public function test_authenticate_route_requires_service_token_middleware(): void
    {
        $route = collect(Route::getRoutes())->first(
            fn ($r) => $r->uri() === 'api/account/authenticate' && in_array('POST', $r->methods())
        );

        $this->assertNotNull($route);
        $this->assertContains('verify.service.token', $route->gatherMiddleware());
    }

    public function test_authenticate_without_credentials_returns_422(): void
    {
        $response = $this->postJson('/api/account/authenticate', []);

        $response->assertStatus(422)->assertJsonValidationErrors(['account', 'password']);
    }

    public function test_authenticate_with_correct_credentials_returns_200_with_user_id(): void
    {
        $account = 'user-'.Str::random(8);
        $user = $this->createUser($account, 'CorrectPass123');

        $response = $this->authenticate($account, 'CorrectPass123', '10.0.0.1');

        $response->assertStatus(200)->assertExactJson(['user_id' => $user->id]);
        $this->assertDatabaseHas('login_successes', ['user_id' => $user->id]);
    }

    public function test_authenticate_with_wrong_password_returns_401_and_records_failure(): void
    {
        $account = 'user-'.Str::random(8);
        $this->createUser($account, 'CorrectPass123');

        $response = $this->authenticate($account, 'WrongPass999', '10.0.0.2');

        $response->assertStatus(401)->assertExactJson([]);
        $this->assertDatabaseHas('login_failures', [
            'account' => $account,
            'failure_reason' => LoginFailureReason::WrongPassword->value,
        ]);
    }

    public function test_authenticate_with_nonexistent_account_returns_401_and_records_failure(): void
    {
        $account = 'ghost-'.Str::random(8);

        $response = $this->authenticate($account, 'WhateverPass1', '10.0.0.3');

        $response->assertStatus(401)->assertExactJson([]);
        $this->assertDatabaseHas('login_failures', [
            'account' => $account,
            'failure_reason' => LoginFailureReason::AccountNotFound->value,
        ]);
    }

    public function test_authenticate_returns_401_when_account_status_is_locked(): void
    {
        $account = 'user-'.Str::random(8);
        $this->createUser($account, 'CorrectPass123', ['status' => AccountStatus::Locked]);

        $response = $this->authenticate($account, 'CorrectPass123', '10.0.0.4');

        $response->assertStatus(401)->assertExactJson([]);
        $this->assertDatabaseHas('login_failures', [
            'account' => $account,
            'failure_reason' => LoginFailureReason::AccountLocked->value,
        ]);
    }

    public function test_authenticate_returns_401_when_locked_until_is_in_future(): void
    {
        $account = 'user-'.Str::random(8);
        $this->createUser($account, 'CorrectPass123', ['locked_until' => now()->addMinutes(10)]);

        $response = $this->authenticate($account, 'CorrectPass123', '10.0.0.5');

        $response->assertStatus(401)->assertExactJson([]);
    }

    public function test_authenticate_locks_account_and_then_rate_limits_after_reaching_failure_limit(): void
    {
        $account = 'user-'.Str::random(8);
        $user = $this->createUser($account, 'CorrectPass123');
        $limit = config('security.login_rate_limit.account_attempt_limit');

        for ($i = 0; $i < $limit; $i++) {
            $this->authenticate($account, 'WrongPass999', '10.0.0.6')->assertStatus(401);
        }

        // 第 $limit 次失敗已讓帳號被鎖定（DB 持久化，不受 Redis 存續影響）
        $this->assertNotNull($user->fresh()->locked_until);

        // 帳號層級的失敗計數已達上限，下一次請求在碰到鎖定檢查前就先被 rate limit 擋下
        $response = $this->authenticate($account, 'CorrectPass123', '10.0.0.6');

        $response->assertStatus(429)->assertExactJson([]);
    }

    public function test_authenticate_resets_counters_on_success(): void
    {
        $account = 'user-'.Str::random(8);
        $this->createUser($account, 'CorrectPass123');

        $this->authenticate($account, 'WrongPass999', '10.0.0.7')->assertStatus(401);
        $this->authenticate($account, 'CorrectPass123', '10.0.0.7')->assertStatus(200);

        $this->assertSame(0, (int) Redis::get("login_attempts:account:{$account}"));
        $this->assertSame(0, (int) Redis::get('login_attempts:ip:10.0.0.7'));
    }
}
