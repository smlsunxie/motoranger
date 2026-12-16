---
name: legacy-migrate
description: 將舊站(Grails)最新資料重新匯入新站(Laravel 線上 motoranger.net)。觸發詞:「匯入舊站資料」「重新轉移」「legacy migrate」「再次倒入舊資料」「同步舊站」。
---

# 舊站 → 新站 資料重新匯入

**危險操作**:`legacy:migrate --fresh` 會清空新站整個資料庫(含新站自行新增的資料與所有帳號)。執行前必須:① 備份新站 DB ② 取得使用者明確同意。

## 連線資訊(不含密碼,密碼一律現場讀取,不寫進檔案、不印在輸出)

### 舊站(Grails + Tomcat7 + MySQL 5.5)

- **主機**:`172.104.109.170`(舊 Grails 站主機;motoranger.net 已改指新站,請直接用 IP)
- **SSH**:用 `~/.ssh/config` 的別名 `motoranger-server-old`(root、`~/.ssh/id_rsa`、需 `ssh-rsa` 演算法)
  - 不要直接 `ssh spooky@motoranger.net`:known_hosts 的主機金鑰已不符,會被拒絕;也不要用 `StrictHostKeyChecking no` 硬繞。
- **DB 設定檔**:`/usr/share/tomcat7/.grails/motoranger-config.groovy`
  - production 使用 DB 帳號 `motoranger`、資料庫 `motoranger`(localhost)
  - `root` 無法無密碼登入 MySQL;用 `motoranger` 帳號即可 dump
  - S3 設定也在此檔(`aws.accessKey` / `aws.secretKey` / `aws.bucketName = upload.motoranger.net`、root `attachment`)

### 新站(Laravel 13 + Filament 5,Linode 大阪)

- **網址**:https://motoranger.net
- **主機**:`ssh root@172.235.215.143`(金鑰 `~/.ssh/id_ed25519`)
- **專案路徑**:`/opt/motoranger`;docker compose 三容器 `caddy` / `app` / `mysql`
- **DB 密碼**:`/opt/motoranger/.env` 的 `DB_PASSWORD`(root 密碼同此值,見 deploy skill 的備份指令)
- **資料庫**:`motoranger`(新站正式資料)、`motoranger_legacy`(舊站 dump 還原處,`legacy:migrate` 的來源)
- 轉移指令:`app/Console/Commands/MigrateLegacyData.php`(`php artisan legacy:migrate`)

## 步驟

以下變數:`SP` 為 scratchpad 暫存目錄。

1. **備份新站 DB**(必做)

   ```bash
   ssh root@172.235.215.143 'cd /opt/motoranger && DBPASS=$(grep ^DB_PASSWORD .env | cut -d= -f2) && docker compose exec -T mysql mysqldump -uroot -p"$DBPASS" --single-transaction motoranger 2>/dev/null | gzip' > $SP/motoranger-online-backup-$(date +%Y%m%d).sql.gz
   ```

2. **從舊站取最新 dump**(密碼在伺服器端讀取,不經過本機輸出)

   ```bash
   ssh motoranger-server-old 'P=$(awk "/username = \"motoranger\"/{f=1} f&&/password/{gsub(/.*= *\"|\".*/,\"\"); print; exit}" /usr/share/tomcat7/.grails/motoranger-config.groovy); mysqldump -umotoranger -p"$P" --single-transaction --default-character-set=utf8 motoranger 2>/tmp/dump.err | gzip; cat /tmp/dump.err >&2; rm -f /tmp/dump.err' > $SP/motoranger-old-$(date +%Y%m%d-%H%M).sql.gz
   ```

   驗證:檔案數 MB 級、`gunzip -c … | tail -2` 看到 `-- Dump completed`。

3. **載入新站的 `motoranger_legacy`**(會先 DROP 該庫,不影響 `motoranger`)

   ```bash
   scp $SP/motoranger-old-*.sql.gz root@172.235.215.143:/tmp/motoranger-old.sql.gz
   ssh root@172.235.215.143 'cd /opt/motoranger && DBPASS=$(grep ^DB_PASSWORD .env | cut -d= -f2) && M="docker compose exec -T mysql mysql -uroot -p$DBPASS" && $M -e "DROP DATABASE IF EXISTS motoranger_legacy; CREATE DATABASE motoranger_legacy DEFAULT CHARACTER SET utf8mb4" && gunzip -c /tmp/motoranger-old.sql.gz | $M motoranger_legacy && $M -N -e "select count(*) from motoranger_legacy.event"; rm -f /tmp/motoranger-old.sql.gz'
   ```

4. **(取得同意後)執行轉移**

   ```bash
   ssh root@172.235.215.143 'cd /opt/motoranger && DBPASS=$(grep ^DB_PASSWORD .env | cut -d= -f2) && docker compose exec -T app php artisan legacy:migrate --fresh --host=mysql --port=3306 --database=motoranger_legacy --username=root --password="$DBPASS"'
   ```

   結尾會印各表筆數,與舊站(event→維修單、user→員工+客戶)對照。

5. **重建帳號**(`--fresh` 後員工密碼為隨機值,無法登入)
   - 用 tinker 為每個 `users` 設新密碼(`password` 有 `hashed` cast,直接賦值即可),隨機產生並**只回報給使用者**,不寫入檔案。
   - 超級管理員:系統只有 `admin` / `user` 兩種角色,`admin` 即最高權限;需要時建 `admin` 角色帳號(目前慣例為 `admin@motoranger.net`)。
   - 以 `Auth::validate([...])` 驗證可登入。

6. **驗證**

   ```bash
   curl -s -o /dev/null -w "front: %{http_code}\n" https://motoranger.net/
   curl -s -o /dev/null -w "admin: %{http_code}\n" https://motoranger.net/admin/login
   ssh root@172.235.215.143 'docker ps --format "{{.Names}} {{.Status}}"'
   ```

## 圖片(已知限制)

- 圖片原存 S3(`upload.motoranger.net/attachment/{車牌或名稱}/{檔名}`),已於 2026-06 同步到新站 volume 的 `storage/app/public/legacy/attachment/`(2,771 檔);`legacy:migrate` 依該目錄的檔案建立 photos / parts.image_path,**找不到檔案的圖就不會轉入**。
- 2026-12 驗證:舊站設定檔內的 AWS 金鑰已失效(`InvalidAccessKeyId`),bucket 不開放公開讀取/列舉,舊站本機也無圖檔副本 → 6 月之後新增的圖片無法補入。
- 若取得有效 S3 金鑰:先 `aws s3 sync s3://upload.motoranger.net/attachment <暫存目錄>`,再以 `rsync --ignore-existing` 補進新站 `storage-data` volume,**然後才**執行步驟 4(轉移程式在執行時才建圖檔索引)。

## 注意事項

- 金鑰、密碼不要寫入 repo、skill 或對話以外的檔案;若在輸出中不慎顯示,提醒使用者輪替。
- 備份檔放 scratchpad 屬暫存,提醒使用者需長期保留時自行搬移。
- 本機開發環境的轉移(sqlite)見 `MigrateLegacyData` 指令說明(本機 docker MySQL 載入 `database/legacy/motoranger-dump.sql.gz` 後預設參數即可執行)。
