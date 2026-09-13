<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="300" alt="Laravel Logo"></a></p>

# Tessera / Token 服務

`token` 是 [tessera](../README.md) monorepo 下的獨立 Laravel 13 微服務，職責是**簽發、換發、撤銷 JWT，並提供 JWKS 端點**供其他服務驗證簽章。本服務**不驗證 access token**——驗證是資源服務自己用公鑰做的事。

## 架構決策摘要

- **自帶簽章的 JWT（非 introspection）**：資源服務各自用公鑰驗簽，token 服務只負責簽發。token 服務掛掉時既有 token 仍可用，只是無法登入新的。
- **RS256 非對稱簽章**：token 服務持有私鑰（能簽），其他服務只拿公鑰（只能驗），簽發權與驗證權在密碼學層面分開。
- **短效 access token（15 分鐘，JWT）+ 長效 refresh token（隨機字串，有狀態、可撤銷）**：接受最多 15 分鐘的暴露窗口，換取資源服務不用每次請求都查 DB。
- **Refresh token rotation**：每次換發都作廢舊 token 並簽發新的；已撤銷的 token 若被重複使用，視為竊用並撤銷整條 rotation 鏈（family）。
- **Service JWT**：token 服務呼叫 account 服務時，自簽一個 `sub: token-service` 的短效 JWT 證明身分，複用既有的 RS256 金鑰對與 JWKS 基礎設施，不需要額外管理共享密鑰。

## API 端點

定義於 `routes/api.php`：

| 方法 | 路徑 | 說明 | 認證 |
| --- | --- | --- | --- |
| `POST` | `/api/token` | 登入：驗證帳密（呼叫 account 服務）並簽發新的 access/refresh token | 無（掛 `throttle:login`，每分鐘 30 次 / IP） |
| `POST` | `/api/token/refresh` | 換發 access/refresh token（rotation） | refresh token 本身 |
| `GET` | `/api/.well-known/jwks.json` | 回傳 JWKS（RSA 公鑰），供資源服務驗證 JWT 簽章 | 無（公鑰本來就公開） |

`POST /api/token` 成功回傳 `{"access_token": "...", "refresh_token": "..."}`；帳密錯誤回 401，超過嘗試次數回 429，account 服務逾時或連線失敗回 503（見 `App\Http\Controllers\TokenController::login`）。

`POST /api/token/refresh` 成功回傳新的 `access_token`/`refresh_token`；token 無效或偵測到竊用一律回 401，不透露細節（見 `App\Http\Controllers\TokenController::refresh`）。

## Refresh Token Rotation 行為

實作於 `App\Services\RefreshAccessToken`：

1. 依雜湊值（SHA-256，見 `RefreshTokenHasher`）查詢 token 記錄，查無或已過期視為無效 token。
2. 若 token 已被撤銷過，在寬限期（預設 10 秒，`REFRESH_TOKEN_REUSE_GRACE_PERIOD_SECONDS`）內回放同一 family 目前最新一組 token，容忍前端併發換發；超過寬限期則視為竊用，撤銷整條 family。
3. 若 family 存活超過 14 天（硬性上限，`RefreshToken::isFamilyCapExpired`），撤銷整條 family，一律視為無效 token。
4. 都沒觸發則正常 rotation：舊 token 標記撤銷，簽發同一 family 下的新 access/refresh token。

Refresh token 只存 SHA-256 雜湊、不存明碼，因此寬限期內回放時無法回傳原始字串，`refresh_token` 固定回傳 `null`（只保證 access token 正確換發）。

## 密碼變更事件消費

`php artisan consume:password-changed`（`App\Console\Commands\ConsumePasswordChangedCommand`）持續監聽 RabbitMQ 上 account 服務發布的 `account.password_changed` 事件，收到後呼叫 `RevokeService::revokeAllByUserId()` 撤銷該使用者名下所有未撤銷的 refresh token（全裝置登出）。

佇列設定：quorum queue、`x-delivery-limit: 3`，超過重試次數或訊息格式錯誤（缺 `user_id`）會被送進 dead-letter queue（`token.password_changed.dlq`），暫時性錯誤則 requeue。此 command 在 `docker-compose.yml` 中由獨立的 `token-consumer` service 常駐執行。

## 環境變數

| 變數 | 預設值 | 說明 |
| --- | --- | --- |
| `JWT_TOKEN_EXP_TIME` | `900` | access token 效期（秒） |
| `JWT_ALGO` | `RS256` | JWT 簽章演算法 |
| `JWT_SERVICE_TOKEN_SUB` | `token-service` | Service JWT 的 `sub` claim |
| `JWT_SERVICE_TOKEN_EXP_TIME` | `300` | Service JWT 效期（秒） |
| `REFRESH_TOKEN_EXPIRES_IN_DAYS` | `7` | 單支 refresh token 的絕對效期 |
| `REFRESH_TOKEN_REUSE_GRACE_PERIOD_SECONDS` | `10` | 已撤銷 token 重複使用的寬限期 |
| `ACCOUNT_SERVICE_URL` | `http://account:8000` | account 服務的呼叫位址 |
| `ACCOUNT_SERVICE_TIMEOUT` | `5` | 呼叫 account 服務的逾時秒數 |
| `RABBITMQ_HOST` / `RABBITMQ_PORT` / `RABBITMQ_USER` / `RABBITMQ_PASSWORD` / `RABBITMQ_VHOST` | — | RabbitMQ 連線設定 |
| `RABBITMQ_EXCHANGE` | `account_events` | 訂閱的 topic exchange 名稱 |

私鑰／公鑰放在 `storage/keys/private.pem`、`storage/keys/public.pem`，不進版控（見 `.gitignore`），由 `docker-compose.yml` 掛載進容器。

## 本機開發

所有 PHP／Composer／Pint／PHPUnit 指令都只在 Docker 容器內執行，本機沒有 PHP：

```bash
# 啟動整個 tessera monorepo（含 account、mysql、rabbitmq、redis）
docker compose up -d

# 測試 JWKS 端點
curl http://localhost:8002/api/.well-known/jwks.json

# 執行測試
docker compose exec token php artisan test

# 格式檢查／修正
docker compose exec token vendor/bin/pint --test
docker compose exec token vendor/bin/pint
```

## 相關文件

架構決策的完整討論記錄（含取捨理由、除錯過程、與現職系統的對照案例）維護在 Notion：[Laravel Token 認證微服務 — 架構設計討論](https://app.notion.com/p/Laravel-Token-3b9bf4cb94f78104badfc9bb007ac7d7)。
