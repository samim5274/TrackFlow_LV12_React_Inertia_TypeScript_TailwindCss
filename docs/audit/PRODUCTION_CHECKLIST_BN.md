# Production-এ চালুর আগে মালিকের কাজ

ক্রম মেনে করুন। প্রতিটি ধাপের শেষে লেখা ফল না পেলে পরের ধাপে যাবেন না। `track.example.com`-এর জায়গায় নিজের address বসান।

## ক. Server ও database

1. **Server:** Ubuntu, PHP 8.4 (`ctype curl dom fileinfo mbstring openssl pdo_mysql sodium tokenizer xml`), MySQL 8, nginx, Supervisor, Node 24, Composer। একটি আলাদা user বানান: `sudo adduser --system --group --home /var/www/trackflow --shell /bin/bash trackflow`
2. **সীমিত database user (F18):** এখনকার account দিয়ে একই server-এর অন্য সব database-ও পড়া ও মোছা যায়। MySQL-এ admin হিসেবে:

   ```sql
   CREATE DATABASE trackflow CHARACTER SET utf8mb4;
   CREATE USER 'trackflow'@'localhost' IDENTIFIED BY 'একটি-লম্বা-random-password';
   GRANT ALL PRIVILEGES ON trackflow.* TO 'trackflow'@'localhost';
   ```

   `SHOW GRANTS FOR 'trackflow'@'localhost';`-এ `ON *.*`-এর পাশে শুধু `USAGE` থাকবে।
3. **`.env`:** `deploy/.env.production.example` থেকে `/var/www/trackflow/shared/.env` বানান, খালি ঘর পূরণ করুন, `chmod 600`। নতুন server হলে `php artisan key:generate --show` দিয়ে `APP_KEY`; পুরোনো database আনলে **পুরোনো** `APP_KEY`।
4. **Key-এর কপি:** `APP_KEY` ও `TRACKFLOW_BACKUP_KEY` (`php artisan trackflow:backup --new-key`) password manager-এ রাখুন। হারালে token ও backup ফেরত আসে না।

## খ. চালু করা

5. `deploy/`-এর `php-fpm.conf`, `nginx.conf`, `supervisor.conf`, `crontab` ও `logrotate.conf` প্রতিটির ওপরে লেখা জায়গায় কপি করুন; `<-` চিহ্নিত মান বদলান।
6. DNS ও certbot দিয়ে HTTPS নিন। `sudo nginx -t` → `test is successful`।
7. Deploy: `TRACKFLOW_REPO=... ./deploy.sh <tag>`। এই script পড়ে নিন এবং আগে একটি পরীক্ষামূলক server-এ চালান; এটি এখনো কোথাও চালানো হয়নি। প্রথমবার worker চালু না থাকায় শেষের doctor ধাপ FAIL দেখাতে পারে: `sudo supervisorctl reread && sudo supervisorctl update` দিয়ে doctor আবার চালান।
8. Dashboard খোলার অনুমতি: `php artisan trackflow:access allowlist --ip=আপনার-IP`
9. **Owner account:** `php artisan trackflow:user owner you@example.com`; তারপর **My account** থেকে দুই ধাপের login চালু করুন।
10. পুরোনো event থাকলে একবার: `php artisan trackflow:index-identities`
11. `php artisan trackflow:backup`, তারপর একটি আলাদা database-এ restore করে দেখুন। Backup অন্য কম্পিউটারে কপি হওয়ার ব্যবস্থা করুন।
12. **Settings** → **Alerts** চালু করে **Send a test**। Uptime monitor দিয়ে `/api/v1/health` দেখুন।
13. `php artisan trackflow:doctor --production` → **0 failed**।
14. বাইরের network থেকে: `/tracker.js` 200, dashboard 403।

## গ. প্ল্যাটফর্ম (live delivery এখনো যাচাই হয়নি)

15. **Meta:** Events Manager → আপনার dataset → **Settings** থেকে নতুন access token নিন; আগেরটি বাতিল করুন। TrackFlow-এ **Integrations**-এ দিন।
16. Pixel **Test** mode-এ রেখে test event code দিন, **Test events** থেকে পাঠান এবং Events Manager-এর **Test events**-এ **নিজের চোখে দেখুন**।
17. Google Ads, TikTok ও Snapchat ব্যবহার করলে একইভাবে প্রতিটি যাচাই করুন। Webhook হলে নিজের endpoint-এ।
18. দেখা গেলে pixel **Production** mode-এ দিন। 24–48 ঘণ্টা পর **Event quality** ও Events Manager মিলিয়ে দেখুন।

## ঘ. হাসপাতালের website

19. **Privacy** tab → **Healthcare privacy mode** চালু। **Allowed events** যত কম রাখা যায়।
20. Portal, report, appointment ও payment পেজ **Pages that are never tracked**-এ দিন।
21. IP address ও browser-এর নাম প্ল্যাটফর্মে যায়। আইনজীবীর লিখিত মত ও privacy notice ছাড়া চালু করবেন না। Meta স্বাস্থ্য-সংক্রান্ত event আটকালে তা আটকানোই থাকবে।
22. একটি event-এর **Request payload** খুলে নিজে দেখুন কী যাচ্ছে।

## ঙ. এই কম্পিউটারে (development)

23. `php artisan migrate:status` দেখুন; বাকি থাকলে backup নিয়ে `php artisan migrate`।
24. Queue worker নতুন code নিতে: `php artisan queue:restart` (`queue:work` আবার চালু করতে হবে)।
25. `storage/app/private/backups/pre-trackflow-2026-12-23.sql`-এ একটি token সাধারণ লেখায় আছে। Token বাতিলের পর, এই backup আর না লাগলে, ফাইলটি মুছুন।
26. Branch `production-readiness` দেখে নিজে merge ও push করুন। GitHub-এ দিলে CI প্রথমবার চলবে; ফল দেখুন।

## ফেরত যেতে হলে

`/var/www/trackflow/current/deploy/rollback.sh` আগের version চালু করে। Database বদলায় না; নতুন migration শুধু যোগ করে, তাই পুরোনো code চলে।
