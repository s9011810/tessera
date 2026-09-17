# tessera — Laravel Token 認證微服務練習專案

一個由 `account`（帳號/認證）與 `token`（JWT 簽發/驗證）兩個獨立 Laravel 服務組成的練習專案，目標是實作一套具備業界標準安全設計的認證機制：RS256 + JWKS、Service JWT（服務對服務身份驗證）、refresh token rotation 與竊用偵測、RabbitMQ 事件驅動的跨服務通知與 DLQ 容錯機制。

---

## 架構總覽

```
                    ┌─────────────┐
   使用者 ──────────▶│   token     │◀── access token / refresh token 簽發
                    │  (認證入口)  │
                    └──────┬──────┘
                           │ Service JWT
                           ▼
                    ┌─────────────┐
                    │   account   │◀── 帳密驗證、密碼管理
                    │             │
                    └──────┬──────┘
                           │ PasswordChanged 事件
                           ▼
                    ┌─────────────┐
                    │  RabbitMQ   │── DLQ（quorum queue + delivery-limit）
                    └──────┬──────┘
                           │
                           ▼
                    ┌─────────────┐
                    │token-consumer│── 撤銷該使用者全部 refresh token
                    └─────────────┘
```

**兩個獨立資料庫**（`mysql-account`、`mysql-token`），跨服務不設外鍵，只用 `user_id` 這個整數欄位鬆散關聯——這是刻意的微服務邊界設計，`token` 服務完全不知道 `account` 服務的資料庫結構。

**Redis** 用於 `account` 服務的登入速率限制計數（帳號維度 + IP 維度）。

---

## 服務職責

| 服務 | 職責 |
|---|---|
| `account` | 帳號註冊、登入驗證（含速率限制與鎖定）、密碼變更、發布 `PasswordChanged` 事件 |
| `token` | 簽發 access token / Service JWT / refresh token、驗證 Service JWT、JWKS 端點、消費 `PasswordChanged` 事件並撤銷 refresh token |

使用者**只跟 `token` 服務互動**，不直接呼叫 `account` 服務——`token` 服務代表使用者，用 Service JWT 向 `account` 服務證明「這次帳密驗證請求確實來自合法的服務」。

`account` 服務有兩層獨立的驗證 middleware，各自驗證不同身份、範圍也不同：

| Middleware | 驗證對象 | 檢查範圍 | 用於哪些端點 |
|---|---|---|---|
| `VerifyServiceTokenMiddleware` | Service JWT | 簽章、`sub`（是否為合法服務）、`aud`（是否為自己） | `/account/authenticate` |
| `VerifyAccessTokenMiddleware` | 使用者 access token | 簽章、效期（不檢查 `aud`，access token 不含此欄位） | `/account/password` |

兩者共用同一個 `JwtVerifier`（簽章驗證邏輯），差異只在驗證完之後要不要再檢查 `aud`——這正是 Service JWT 與 access token 用途不同所需要的差異化驗證範圍。專案未使用 Laravel 內建的認證系統（Sanctum/Passport），`VerifyAccessTokenMiddleware` 驗證通過後，將解碼出的使用者 ID 存進 `$request->attributes`，供 Controller 取用，取代 `$request->user()`。

---

## 快速開始

```bash
git clone <repo-url>
cd tessera
cp account/.env.example account/.env
cp token/.env.example token/.env
docker compose up -d
```

首次啟動後，需要各自跑 migration：

```bash
docker compose exec account php artisan migrate
docker compose exec token php artisan migrate
```

`token` 服務需要一組 RSA 金鑰對（見下方「金鑰產生」），`account`/`token` 都需要正確設定 RabbitMQ 帳密（對照 `docker-compose.yml` 裡 `rabbitmq` 服務的 `RABBITMQ_DEFAULT_USER`/`RABBITMQ_DEFAULT_PASS`，不要用預設的 `guest`/`guest`）。

啟動 consumer（獨立常駐程序，負責監聽 `PasswordChanged` 事件）：

```bash
docker compose up -d token-consumer
```

### 服務位址

| 服務 | 位址 |
|---|---|
| account API | http://localhost:8001 |
| token API | http://localhost:8002 |
| RabbitMQ Management UI | http://localhost:15672 |

### 金鑰產生

`token` 服務需要一組 RSA 金鑰對用於 RS256 簽章：

```bash
mkdir -p token/storage/keys
openssl genrsa -out token/storage/keys/private.pem 2048
openssl rsa -in token/storage/keys/private.pem -pubout -out token/storage/keys/public.pem
```

私鑰**不會**被提交進版本控制（見 `.gitignore`），以唯讀模式（`:ro`）掛載進容器。

---

## API 端點與 curl 範例

### 註冊帳號

```bash
curl -i -X POST http://localhost:8001/api/account/register \
  -H "Content-Type: application/json" \
  -d '{"account":"TestAccount123","password":"MyPassword123"}'
```

成功回 `201`，帳號重複回 `409`（空 body，不透露細節）。

### 登入（透過 token 服務）

```bash
curl -i -X POST http://localhost:8002/api/token \
  -H "Content-Type: application/json" \
  -d '{"account":"TestAccount123","password":"MyPassword123"}'
```

成功回 `200`，回傳 `access_token` 與 `refresh_token`；帳密錯誤或速率限制觸發統一回 `401`/`429`（不透露具體原因，防止帳號枚舉）。

### 換發 token（rotation）

```bash
curl -i -X POST http://localhost:8002/api/token/refresh \
  -H "Content-Type: application/json" \
  -d '{"refresh_token":"<上一步拿到的 refresh_token>"}'
```

成功回 `200`，拿到新的 access token 與 refresh token；**舊的 refresh token 立即失效**，重複使用會被判定為竊用，觸發整條裝置鏈（family）撤銷。

### 變更密碼

```bash
curl -i -X PATCH http://localhost:8001/api/account/password \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer <access_token>" \
  -d '{"old_password":"MyPassword123","new_password":"NewPassword456"}'
```

這裡帶的是**使用者的 access token**（由 `token` 服務簽發），不是 Service JWT——`VerifyAccessTokenMiddleware` 只驗證簽章與效期，成功回 `200`，並非同步觸發該使用者**所有裝置**的 refresh token 撤銷（透過 RabbitMQ 事件通知 `token` 服務）；舊密碼錯誤或使用者不存在統一回 `401`（不透露具體原因）。

---

## 設計決策與取捨

### 為什麼 access token 只放 `sub`（使用者 ID），不放其他使用者資訊

JWT payload 是公開可讀的（base64url 編碼，不是加密），任何額外放進去的欄位都是明文外洩風險。access token 只放使用者 ID，其餘使用者資訊由需要的服務自行查詢，維持 token 的最小資訊揭露原則。

### Service JWT 與 access token 的差異

| | access token | Service JWT |
|---|---|---|
| 代表 | 使用者 | 服務本身 |
| `sub` | 使用者 ID | 固定字串（服務身份） |
| `aud` | 無 | 目標服務名稱 |
| 效期 | 15 分鐘 | 5 分鐘 |
| 用途 | 使用者後續請求的身份憑證 | 服務對服務呼叫的單次身份證明 |

兩者結構相似（同一把私鑰簽發），但代表的身份與用途完全不同，`account` 服務的 `/authenticate` 端點會拒絕使用者的 access token（`sub` 不是合法服務身份），只接受 Service JWT。

### `kid` 由公鑰內容的 hash 動態計算，不寫死在 config

早期實作曾發生 JWKS 端點、access token 簽發、Service JWT 簽發三處各自計算或讀取 `kid`，彼此不一致導致驗證失敗的問題（見「已知踩過的坑」）。修正為集中一個 `JwtKeyIdGenerator`，三處統一呼叫，永遠保證一致，同時為未來金鑰輪替預留了「同一把金鑰的 kid 永遠固定，不同金鑰的 kid 自然不同」的機制基礎。

### Refresh token 儲存雜湊值，不存明碼

`refresh_tokens.token_hash` 存的是 SHA-256 雜湊，不是原始 token；即使資料庫外洩，攻擊者拿到的雜湊值無法逆推回可用的原始 token（驗證時需要使用者手上的明碼去比對雜湊，雜湊本身無法被直接使用）。

### Refresh token rotation 與竊用偵測

每次換發，舊 token 立即標記撤銷、簽發新 token，同一條 `family_id`（rotation 鏈）沿用；`family_created_at` 在 family 建立時固定下來，rotation 換發時原封不動繼承，不會因為換發而重置。

Refresh token 本身採**滑動過期**（`expires_at`，每次換發重新計算），但整條 family 另有**硬性上限 14 天**（`isFamilyCapExpired()`，以 `family_created_at` 起算）——避免使用者只要持續操作就能無限期不必重新登入。`refresh()` 的 guard clause 順序刻意設計為 `expires_at` 過期 → `revoked`（竊用偵測）→ family cap，確保重放攻擊優先被判定為竊用，而不是被 cap 檢查提前攔截、掩蓋掉真正的攻擊訊號。

若已撤銷的 token 被重複使用：

- **在寬限期內**（預設 10 秒，容忍前端併發請求）：檢查同一 family 是否還有未撤銷 token，有則視為合法重複請求；沒有則視為竊用
- **超過寬限期**：直接判定竊用，撤銷整條 family（所有裝置一併登出）

Family cap 觸發時同樣會撤銷整條 family，但視為單純過期（`InvalidRefreshTokenException`），刻意不與竊用偵測共用 `TokenReuseDetectedException`。

### `$fillable` 排除 `revoked`/`revoked_at`

這兩個欄位只能透過明確的業務邏輯（rotation、竊用偵測、密碼變更事件）修改，不允許被批次賦值（Mass Assignment）意外或惡意寫入——呼應最小權限原則。Query Builder 的批次 `update()`（如 `revokeEntireFamily()`）不受此限制，因為它不經過 Eloquent 的 Mass Assignment 保護機制。

### 帳號枚舉與 timing attack 防護

`AuthenticateAccount` 對「帳號不存在」與「密碼錯誤」統一回應內容（401，空 body）；帳號不存在時額外執行一次成本相近的假 bcrypt 運算，消除回應時間差異，避免攻擊者透過量測回應速度反推帳號是否存在。IP 維度的速率限制計數在兩種失敗情況下都會正確遞增。

### PasswordChanged 事件採同步發布、非同步消費

密碼變更本身不因 RabbitMQ 連線問題而失敗——publisher confirm 逾時或連線失敗只記錄結構化 log（含 user_id、失敗原因、可直接執行的補發指令），不擋主流程。consumer 端則是完全獨立的常駐程序，透過 quorum queue + `x-delivery-limit=3` 機制，暫時性錯誤重試最多 3 次，永久性錯誤立即轉入 DLQ。

### 為什麼不做「撤銷其他裝置但保留當前」

原規劃（Notion 週計畫 Day 6-7）想讓密碼變更時，當下操作的裝置維持登入、只登出其他裝置，但推導後確認架構上做不到，取消此項，維持 `RevokeService::revokeAllByUserId()` 現有的全裝置登出行為：

- **account 服務沒有管道知道「當前是哪個 family_id」**：access token payload 只放 `sub`（見上方「[為什麼 access token 只放 `sub`](#為什麼-access-token-只放-sub使用者-id不放其他使用者資訊)」），且兩服務資料庫不共享（見「[架構總覽](#架構總覽)」），account 服務原生無從得知任何 refresh token/family 資訊。
- **token 服務不在 `/account/password` 這次請求的呼叫鏈上**：`account/routes/api.php` 的 `/account/password` 是直接掛 `verify.access.token` middleware，由持有 access token 的 client 直接呼叫 account 服務（見 README 上方 curl 範例），token 服務完全沒有介入，所以也沒有任何時間點能讓 token 服務「記下」這次操作對應哪個 family。
- **唯一繞過方式是讓 client 端自己夾帶識別碼，但不可行**：client 不該持有 refresh token 明碼，而且未經驗證的自報值有被偽造、藉此逃避登出的資安疑慮。
- **就算解決以上兩點，效果仍有限**：當前裝置的 access token 在剩餘效期內本來就依然可用（RS256 純公鑰驗簽、無法提前作廢），這個限制不是「排除撤銷」這個功能能解決的。

---

## 開發進度

依循內部規劃的「[三週 Speed Run 計劃表](https://app.notion.com/p/Speed-Run-3d6bf4cb94f781feaae7f59a4858c838)」（Notion，私人筆記）推進，原則是先把已定案的設計釘死成可測試的程式碼，再擴張範圍到新服務，避免同時攤開太多面向變成到處半成品。

**Week 1 — 待決事項收尾（`account` + `token` 現有兩個服務內部）**

- ✅ Day 1-2：refresh token「滑動 7 天 + family cap 14 天」——見上方「[Refresh token rotation 與竊用偵測](#refresh-token-rotation-與竊用偵測)」
- ✅ Day 3-4：`token` 服務新增登入端點（`POST /token`，以 Service JWT 呼叫 `account` 服務 `/api/account/authenticate`，成功後透過 `issueForNewFamily()` 產生新的 `family_id`）——見上方「[登入（透過 token 服務）](#登入透過-token-服務)」
- ✅ Day 5：`travelTo()` 測試涵蓋滑動過期、cap 過期、換發成功延展三種情境——過程中意外發現並修正一個同時影響竊用偵測與 family cap 兩條路徑的 production bug：`refresh()` 原本在 `DB::transaction()` closure 內直接 `throw`，Laravel 捕捉到 closure 拋出的例外會自動 rollback，連 `revokeEntireFamily()` 剛做的撤銷也一併撤銷掉；修正為 closure 內一律不 `throw`、只回傳 outcome 陣列，真正的 `throw` 移到 transaction 提交之後（見 `token/app/Services/RefreshAccessToken.php`）。測試與修復併入同一個 commit（`62ddc78`），避免中間出現紅燈 commit
- ❌ Day 6-7（已取消）：「撤銷其他裝置但保留當前」——架構上做不到，理由見下方「[為什麼不做「撤銷其他裝置但保留當前」](#為什麼不做撤銷其他裝置但保留當前)」，維持 `RevokeService::revokeAllByUserId()` 現有的全裝置登出行為
- 🔶 Day 8（程式碼完成，測試待補）：過期資料清理排程——`RefreshToken` model 新增 `scopeRevokedBefore()` / `scopeOrphanedBefore()` / `scopeEligibleForPruning()` 三個 scope，`PruneExpiredRefreshTokens` command 以 `limit(1000)` + `usleep` 分批刪除已撤銷超過保留天數、或已過期但從未被撤銷的孤兒紀錄，`routes/console.php` 以 `Schedule::command('tokens:prune-expired')->daily()->withoutOverlapping()` 註冊；已用真實資料庫手動驗證兩種清理情境，自動化測試尚未補上
- ⬜ Day 9：緩衝日

**Week 2 — 參數調校 + 邊界情境測試**：bcrypt cost 實測、IP 維度速率限制門檻（50 次/小時）、rotation 邊界情境測試、補 PHPDoc。

**Week 3 — 視前兩週進度二選一**：啟動 `resource` 服務最小版（公鑰驗簽 middleware），或收斂 Week 1-2 未完成項目並走一次完整登入流程的手動端到端測試。

---

## 已知限制

1. **PasswordChanged 事件可能遺失**：若 RabbitMQ publisher confirm 逾時或連線失敗，事件可能未真正送達，目前僅記錄 log 供人工排查與手動補發，未實作自動重試佇列。
2. **私鑰/公鑰檔案讀取失敗未防護**：`JwtSigner`/`JwtKeyIdGenerator` 的 `file_get_contents()` 若失敗會回傳 `false`，目前未檢查，可能導致難以追蹤的錯誤。
3. **金鑰輪替未實作**：目前只有一把固定金鑰對，JWKS 端點的公鑰快取策略（若之後加入快取）需搭配輪替機制才能避免驗證到已作廢金鑰簽發的偽造 token。
4. **RabbitMQ 連線缺少 heartbeat 設定**：長時間閒置的連線可能因缺少 heartbeat 而被中介設備斷開。
5. **核心業務邏輯測試覆蓋不完整**：`RefreshAccessToken` 的滑動過期、family cap（14 天）邊界情境已補上 `travelTo()` 測試，但 `ConsumePasswordChangedCommand`/`RevokeService` 的 consumer 迴圈與 DLQ 轉發邏輯，以及新增的 `PruneExpiredRefreshTokens` 清理排程，目前僅手動驗證，尚無自動化整合測試（前者依賴真實 RabbitMQ 連線，測試策略待決定）。
6. **舊版本 queue 升級無遷移腳本**：`ConsumePasswordChangedCommand` 若變更 queue 的 `arguments`（如本次新增 quorum queue 設定），RabbitMQ 要求同名 queue 的宣告參數必須完全一致，否則會拋出 `406 PRECONDITION_FAILED` 導致 consumer 崩潰。目前透過更換 queue 名稱處理，尚無自動化遷移流程。
7. **`tokens:prune-expired` 排程尚未接上執行器**：`routes/console.php` 已用 `Schedule::command('tokens:prune-expired')->daily()->withoutOverlapping()` 註冊，但 Laravel 排程需要每分鐘執行一次 `php artisan schedule:run` 才會真正觸發；`docker-compose.yml` 目前沒有比照 `token-consumer` 常駐服務另外設置排程容器，這個每日清理指令實際上不會自動執行。

---

## 已踩過的坑（給未來的自己）

- **`kid` 三處不一致**：JWKS 端點動態算 hash、簽發端讀寫死 config，兩者對不上導致所有驗證失敗——抽出 `JwtKeyIdGenerator` 統一來源解決。
- **Mass Assignment vs Query Builder 的界線**：`$model->update([...])` 受 `$fillable` 限制，`Model::where(...)->update([...])` 不受限制——這個區分容易在寫測試或撤銷邏輯時搞混。
- **`ascii_bin` collation 只在 MySQL 生效**：SQLite 測試環境需要 `DB::connection()->getDriverName() === 'mysql'` 條件式跳過，否則 migration 直接失敗。
- **php-amqplib 版本陷阱**：`composer require` 未指定版本可能裝到極舊版本（曾裝到 2013 年發布、完全沒有 publisher confirms 功能的 v2.0.2），務必明確指定 `^3.0`。
- **php-amqplib 依賴 PHP 擴充**：需要 `bcmath`、`ext-sockets`，Docker 映像預設不含，需在 Dockerfile 補上並 `--no-cache` 重建、`--force-recreate` 讓容器真正使用新映像。
- **WSL2 IPv6 連線問題**：Docker build 拉取映像檔時，WSL2 可能優先嘗試 IPv6（`Network is unreachable`）才 fallback IPv4，導致間歇性逾時，通常重試即可解決。
- **RabbitMQ 帳密設定要跟 `docker-compose.yml` 一致**：預設的 `guest`/`guest` 不會生效，需對照 `RABBITMQ_DEFAULT_USER`/`RABBITMQ_DEFAULT_PASS`。
- **`DB::transaction()` closure 內 `throw` 會連累已完成的撤銷一起 rollback**：`RefreshAccessToken::refresh()` 原本在同一個 transaction closure 裡先呼叫 `revokeEntireFamily()` 再直接 `throw` 例外，Laravel 捕捉到 closure 拋出例外會自動整包 rollback，連剛做的撤銷都一併被撤銷；改成 closure 只回傳 outcome 陣列、真正的 `throw` 移到 transaction 外才解決。另外一支既有測試用 `expectException()` 搭配寫在拋出呼叫之後的 `assertDatabaseMissing()`，例外一拋出就中斷方法、那行斷言從未真正執行過，是一支「假綠燈」，掩蓋了同一顆 bug 在竊用偵測路徑上的存在——`expectException()` 之後若還有斷言，要嘛挪到呼叫之前，要嘛改用 `try/catch` 手動斷言。
- **`changePassword` 端點一度完全沒有路由**：`ChangePassword` Service、Controller 方法都已寫好，PHPDoc 也齊全，但 `routes/api.php` 從未註冊對應路由，功能實際上完全打不通——直到撰寫 README 的 curl 範例時才發現。額外缺少的是一個驗證使用者 access token 的 middleware（專案未使用 Sanctum/Passport，`$request->user()` 不會自動生效），補上 `VerifyAccessTokenMiddleware` 後才完整串通。這是 README 撰寫過程本身帶來的價值：逼著重新走一遍完整的使用者流程，才揪出這個「看起來完整、實際打不通」的缺口。

---

## 技術棧

- PHP 8.4 / Laravel（`account`、`token` 為兩個獨立專案）
- MySQL 8.0（各服務獨立資料庫）
- Redis（登入速率限制計數）
- RabbitMQ 3（management 版本，topic exchange + quorum queue + DLQ）
- `firebase/php-jwt`（RS256 簽章/驗證）
- `php-amqplib`（RabbitMQ 客戶端）
