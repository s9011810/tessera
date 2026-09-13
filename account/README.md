<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="300" alt="Laravel Logo"></a></p>

# Tessera / Account 服務

`account` 是 [tessera](../README.md) monorepo 下的獨立 Laravel 13 微服務，職責是**帳號本身**：建立、驗證帳密、變更密碼。**不簽發 token、不管 session、不知道 token 服務怎麼運作**，對外唯一觸手是發布 `PasswordChanged` 事件。

## 架構決策摘要

- **一個 Service 一個用例**：`RegisterAccount`、`AuthenticateAccount`、`ChangePassword` 各自獨立，結構上不容易長出 flag 參數。
- **認證不是唯讀操作**：`authenticate` 有副作用（失敗計數、鎖定、稽核紀錄），因此不歸類為 CRUD 的 read。
- **雙層登入失敗防禦**：Redis 存短期計數（`WindowedCounter`，可丟失）+ DB 存鎖定狀態（`users.locked_until`，不可丟失），Redis 重啟不會讓鎖定消失。
- **帳號維度與 IP 維度分開計數**：只鎖帳號會變成攻擊者用來鎖住別人帳號的工具（account lockout DoS），因此 IP 維度另外計數、門檻設得較高。
- **服務間驗證用 Service JWT**：以既有的 RS256 金鑰對／JWKS 基礎設施驗證呼叫方身分，不需額外管理共享密鑰。

## API 端點

定義於 `routes/api.php`：

| 方法 | 路徑 | 說明 | 認證 |
| --- | --- | --- | --- |
| `POST` | `/api/account/register` | 註冊新帳號 | 無 |
| `POST` | `/api/account/authenticate` | 驗證帳密，回傳 `user_id`；供 token 服務登入流程呼叫 | Service JWT（`verify.service.token`） |
| `PATCH` | `/api/account/password` | 已登入使用者變更密碼 | 使用者 access token（`verify.access.token`） |

- `POST /api/account/register` 成功回傳 `{"user_id": ...}`（201）；帳號已存在回 409（見 `AccountController::register`）。
- `POST /api/account/authenticate` 成功回傳 `{"user_id": ...}`（200）；帳密錯誤或帳號鎖定統一回 401（不透露具體原因，防止帳號枚舉），超過嘗試次數回 429（見 `AccountController::authenticate`）。
- `PATCH /api/account/password` 成功回傳 200、空 body；舊密碼錯誤或使用者不存在統一回 401（見 `AccountController::changePassword`）。密碼變更成功後觸發 `PasswordChanged` 事件，非同步通知 token 服務撤銷該使用者所有 refresh token（全裝置登出）。

## 密碼規則

- 密碼欄位是 `User` model 上的虛擬屬性（`password()` mutator），賦值時自動以 bcrypt 雜湊寫入 `password_hash`，`password_hash` 本身在 `$hidden` 中不會被序列化（見 `app/Models/User.php`）。
- bcrypt cost 由 `BCRYPT_COST` 控制，預設 `12`。
- 註冊、改密碼皆要求新密碼不得包含 3 位以上連續重複數字（`RegisterAccountRequest`、`ChangePasswordRequest`）；改密碼另要求最短 8 碼。
- 帳號格式要求：8–64 碼、至少各含一個大寫、小寫字母與數字（`RegisterAccountRequest::rules`）。

## 登入失敗控制與帳號鎖定

實作於 `AuthenticateAccount`、`AccountStatusChecker`、`App\Support\WindowedCounter`：

1. 先檢查帳號與 IP 兩個維度是否已達 rate limit（Redis 計數），任一達標即記錄失敗原因並回 429。
2. 查無帳號時仍執行一次假的 bcrypt 運算，避免「帳號不存在」與「帳號存在但密碼錯誤」在回應時間上出現可辨識差異（timing attack 防護）。
3. 檢查帳號狀態（`AccountStatus::Locked`/`Disabled`）與暫時性鎖定期限（`locked_until`）是否生效中。
4. 密碼比對失敗會同時遞增帳號與 IP 計數，並記錄一筆 `LoginFailure`；帳號失敗次數達門檻時寫入 `locked_until`（DB 持久化，不受 Redis 重啟影響）。
5. 登入成功會重置雙維度計數，並記錄一筆 `LoginSuccess`。

## 服務間認證

`VerifyServiceTokenMiddleware` → `VerifyServiceToken` → `JwtVerifier`：向 token 服務的 JWKS 端點取得公鑰，驗證 Service JWT 簽章後，**再檢查 `sub` 是否為合法服務身分、`aud` 是否等於本服務**，兩項缺一都視為無效（見 `app/Services/VerifyServiceToken.php`），避免任何持有合法使用者 token 的人繞過驗證直接呼叫 `/authenticate` 做密碼爆破。

`VerifyAccessTokenMiddleware` 則驗證一般使用者 access token（只驗簽章與效期，不檢查 `aud`），驗證通過後把 `authenticated_user_id` 附加到 request 上供 controller 使用。

## 對外事件：PasswordChanged

密碼變更成功後，`ChangePassword::change()` 觸發 `App\Events\PasswordChanged`（payload 只有 `userId`），由 `PublishPasswordChangedListener` 轉交 `PasswordChangedPublisher` 發布到 RabbitMQ 的 `account.password_changed` routing key（topic exchange，persistent message + publisher confirm）。

**已知限制**：若 publisher confirm 逾時或連線失敗，密碼變更本身不會失敗（已經寫入 DB），只會記錄結構化 log 供事後人工重放（見 `PasswordChangedPublisher::publish` 的註解），目前沒有自動重試佇列。

## 環境變數

| 變數 | 預設值 | 說明 |
| --- | --- | --- |
| `LOGIN_ACCOUNT_ATTEMPT_LIMIT` | `5` | 單一帳號的登入失敗次數上限 |
| `LOGIN_ACCOUNT_ATTEMPT_WINDOW` | `900`（15 分鐘） | 帳號失敗計數的時間窗口（秒） |
| `LOGIN_IP_ATTEMPT_LIMIT` | `50` | 單一 IP 的登入失敗次數上限 |
| `LOGIN_IP_ATTEMPT_WINDOW` | `3600`（1 小時） | IP 失敗計數的時間窗口（秒） |
| `LOGIN_ACCOUNT_LOCK_DURATION` | `900`（15 分鐘） | 帳號達門檻後的鎖定時長（秒） |
| `REGISER_IP_USAGE_LIMIT` | `50` | 單一 IP 的註冊次數上限（超過只記警告 log，不阻擋） |
| `REGISER_RATE_WINDOW` | `3600` | 註冊次數計數的時間窗口（秒） |
| `BCRYPT_COST` | `12` | 密碼雜湊的 bcrypt cost |
| `JWT_JWKS_URL` | `http://token:8000/api/.well-known/jwks.json` | token 服務的 JWKS 端點位址 |
| `JWT_EXPECTED_SERVICE_TOKEN_SUB` | `token-service` | 驗證 Service JWT 時預期的 `sub` |
| `JWT_EXPECTED_SERVICE_TOKEN_AUD` | `account-service` | 驗證 Service JWT 時預期的 `aud` |
| `RABBITMQ_HOST` / `RABBITMQ_PORT` / `RABBITMQ_USER` / `RABBITMQ_PASSWORD` / `RABBITMQ_VHOST` | — | RabbitMQ 連線設定 |
| `RABBITMQ_EXCHANGE` | — | 發布 `PasswordChanged` 事件的 topic exchange 名稱 |

> `REGISER_*` 的拼字（少一個 T）是現有程式碼與 `.env` 的實際變數名稱，設定時請照抄，不要自行改成 `REGISTER_*`。

## 本機開發

所有 PHP／Composer／Pint／PHPUnit 指令都只在 Docker 容器內執行，本機沒有 PHP：

```bash
# 啟動整個 tessera monorepo（含 token、mysql、rabbitmq、redis）
docker compose up -d

# 執行測試
docker compose exec account php artisan test

# 格式檢查／修正
docker compose exec account vendor/bin/pint --test
docker compose exec account vendor/bin/pint
```

## 相關文件

架構決策的完整討論記錄（含取捨理由、除錯過程、與現職系統的對照案例）維護在 Notion：[Laravel Token 認證微服務 — 架構設計討論](https://app.notion.com/p/Laravel-Token-3b9bf4cb94f78104badfc9bb007ac7d7)。
