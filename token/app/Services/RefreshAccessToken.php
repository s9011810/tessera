<?php

namespace App\Services;

use App\Exceptions\InvalidRefreshTokenException;
use App\Exceptions\TokenReuseDetectedException;
use App\Models\RefreshToken;
use Illuminate\Support\Facades\DB;

class RefreshAccessToken
{
    public function __construct(
        private IssueRefreshToken $issueRefreshToken,
        private IssueAccessToken $issueAccessToken,
        private RefreshTokenHasher $refreshTokenHasher,
    ) {}

    /**
     * 換發 access token & refresh token（rotation）。
     *
     * 流程：
     * 1. 依雜湊值查詢 token 記錄，查無則視為無效 token
     * 2. 若該 token 已過期，視為無效 token
     * 3. 若該 token 已被撤銷：
     *    - 在寬限期（reuse_grace_period_seconds）內 → 視為合法的重複請求（例如前端併發呼叫），
     *      直接回放同一個 family 目前最新一組 token；若整條 family 已無任何未撤銷 token，
     *      視為竊用
     *    - 超過寬限期 → 視為竊用，撤銷整個 family（含所有其他裝置的 token）
     * 4. 若 token 尚未撤銷：標記為已撤銷，並簽發同一 family_id 下的新 refresh token + 新 access token
     *
     * 已知限制：寬限期內回放時，因資料庫僅存雜湊值（不存明碼），無法真正回傳原始 refresh token
     * 字串，目前 refresh_token 回傳 null，只保證 access_token 正確換發。
     *
     * @param  string  $incomingToken  使用者傳入的 refresh token 明碼
     * @return array{access_token: string, refresh_token: string|null} 新簽發的 access token 與 refresh token
     *
     * @throws InvalidRefreshTokenException 找不到對應的 refresh token，或 token 已過期
     * @throws TokenReuseDetectedException 偵測到已撤銷的 token 被重複使用，且超過寬限期或整條 family 已無有效 token，判定為竊用
     */
    public function refresh(string $incomingToken): array
    {
        $tokenHash = $this->refreshTokenHasher->hash($incomingToken);

        return DB::transaction(function () use ($tokenHash) {
            $record = RefreshToken::byTokenHash($tokenHash)->lockForUpdate()->first();

            if ($record === null) {
                throw new InvalidRefreshTokenException;
            }

            if ($record->expires_at->isPast()) {
                throw new InvalidRefreshTokenException;
            }

            if ($record->revoked) {
                return $this->handleRevokedTokenReuse($record);
            }

            $record->revoked = true;
            $record->revoked_at = now();
            $record->save();

            $issued = $this->issueRefreshToken->issueForRotation($record->user_id, $record->family_id, $record->family_created_at);
            $accessToken = $this->issueAccessToken->issue($record->user_id);

            return [
                'access_token' => $accessToken,
                'refresh_token' => $issued['raw_token'],
            ];
        });
    }

    /**
     * 判斷這筆已撤銷的 refresh token 記錄，是否仍在允許重複使用的寬限期內。
     *
     * 寬限期用於容忍前端併發請求（例如多個分頁同時偵測到 access token 過期並各自發起換發），
     * 避免將這種正常情境誤判為竊用。
     *
     * @param  RefreshToken  $record  已撤銷的 refresh token 記錄
     * @return bool true 表示仍在寬限期內，可視為合法的重複請求
     */
    private function isWithinGracePeriod(RefreshToken $record): bool
    {
        if ($record->revoked_at === null) {
            return false;
        }

        return $record->revoked_at->diffInSeconds(now()) <= config('refresh_token.reuse_grace_period_seconds');
    }

    /**
     * 撤銷整個 family 底下所有 refresh token（竊用偵測觸發後的全鏈撤銷）。
     *
     * 使用 Query Builder 的批次 update()，不經過單一 Model 實例的 Mass Assignment，
     * 因此不受 $fillable 限制，revoked/revoked_at 這兩個被排除在 $fillable 外的欄位
     * 在這裡可以正常寫入。
     *
     * @param  string  $familyId  要撤銷的 rotation 鏈識別碼
     */
    private function revokeEntireFamily(string $familyId): void
    {
        RefreshToken::byFamilyId($familyId)->update(['revoked' => true, 'revoked_at' => now()]);
    }

    /**
     * 寬限期內的重複請求，回放同一個 family 目前最新一組有效 token。
     *
     * 若整條 family 已無任何未撤銷的 token，代表這條鏈已被判定竊用（可能剛被
     * revokeEntireFamily() 撤銷過），此時即使在寬限期內也不能核發新 token，
     * 否則會讓 family 撤銷機制被繞過。
     *
     * 由於資料庫僅存 token 雜湊值，這裡無法回傳原始 refresh token 字串，
     * 只能重新簽發一組新的 access token，refresh_token 固定回傳 null（已知限制）。
     *
     * @param  string  $familyId  rotation 鏈識別碼
     * @param  int  $userId  對應的使用者 ID
     * @return array{access_token: string, refresh_token: null}
     *
     * @throws TokenReuseDetectedException family 已無任何未撤銷的 token，判定為竊用
     */
    private function replayLatestTokenInFamily(string $familyId, int $userId): array
    {
        $latest = RefreshToken::byFamilyId($familyId)
            ->where('revoked', false)
            ->latest()
            ->first();

        if ($latest === null) {
            throw new TokenReuseDetectedException;
        }

        return [
            'access_token' => $this->issueAccessToken->issue($userId),
            'refresh_token' => null,
        ];
    }

    /**
     * 處理已撤銷 refresh token 被重複使用的情境。
     *
     * 在寬限期內視為合法的重複請求（例如前端併發呼叫），回放同一 family
     * 目前最新一組有效 token；超過寬限期則視為竊用，撤銷整個 family
     * 並拋出例外。
     *
     * @param  RefreshToken  $record  已撤銷的 refresh token 記錄
     * @return array{access_token: string, refresh_token: null} 寬限期內回放時的新 access token
     *
     * @throws TokenReuseDetectedException 超過寬限期，或整條 family 已無有效 token，判定為竊用
     */
    private function handleRevokedTokenReuse(RefreshToken $record): array
    {
        if ($this->isWithinGracePeriod($record)) {
            return $this->replayLatestTokenInFamily($record->family_id, $record->user_id);
        }

        $this->revokeEntireFamily($record->family_id);
        throw new TokenReuseDetectedException;
    }
}
