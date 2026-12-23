# TrackFlow SST Audit Report

তারিখ: 2026-12-23 · Branch: `production-readiness`

## 1. সহজ ভাষায় সারাংশ

Event গ্রহণ, সংরক্ষণ, queue ও প্ল্যাটফর্মে পাঠানোর মূল কাঠামো ঠিক আছে। Database-এর unique index একই event দুবার জমা হতে দেয় না, আর গোপন token encrypted থাকে। তবে এই অবস্থায় হাসপাতালের website-এ production-এ চালানো উচিত নয়।

সবচেয়ে বড় ঝুঁকি:

1. **স্বাস্থ্যতথ্য বাইরে যেতে পারে (F16)।** `nid`, `patient_id`, `disease`, `doctor` এবং `custom_data`-র ফোন নম্বর সরানো হয় না।
2. **Login নেই (F17)।** Network-এ ঢুকতে পারলেই সব দেখা ও বদলানো যায়।
3. **Database user-এর ক্ষমতা অতিরিক্ত (F18)।** TrackFlow যে MySQL account ব্যবহার করে, সেটি একই server-এর অন্য সব database-ও পড়তে ও মুছতে পারে।
4. **Worker বন্ধ থাকলে queue উপচে পড়ে (F02)।** একই কাজ প্রতি মিনিটে আবার যোগ হয়।
5. **সময়ের setting ভুল ছিল (F01)।** Report 6 ঘণ্টা সরে যেত।

## 2. তথ্যের প্রবাহ

```mermaid
flowchart LR
  A[tracker.js] -->|/api/v1/collect| C[Validation]
  B[আপনার server] -->|/api/v1/events| C
  C --> D[Privacy policy ও sanitiser] --> E[(tracking_events)]
  E --> F[ProcessTrackingEvent] --> G[Mapping]
  G --> H[DeliverTrackingEvent] --> I[Adapter]
  I --> J[Meta / Google / TikTok / Snapchat / Webhook]
  J --> K[(event_deliveries, tracking_logs)] --> L[Analytics]
  S[trackflow:sweep] -. হারানো কাজ .-> F
  S -. retry .-> H
```

## 3. Findings

প্রমাণ: F01–F13-এর জন্য `tests/Feature/AuditFindingsTest.php`-এ একই নম্বরের test আছে। ঠিক করার আগে F02–F13 ব্যর্থ হয়েছিল।

| ID | মাত্রা | এলাকা | কোথায় | সমস্যা ও প্রভাব | সমাধান | অবস্থা |
|---|---|---|---|---|---|---|
| F01 | High | Analytics | `config/app.php:68` | Application-এর timezone `Asia/Dhaka` হওয়ায় হিসাব 6 ঘণ্টা সরে; 3টি test ব্যর্থ | `UTC`-তে ফেরত | ঠিক হয়েছে |
| F02 | High | Queue | `SweepCommand.php:42` | Worker এক ঘণ্টার বেশি বন্ধ থাকলে একই delivery প্রতি মিনিটে আবার queue-তে যায় | একবার পাঠিয়ে এক ঘণ্টা অপেক্ষা | ঠিক হয়েছে |
| F03 | Medium | Queue | `DeliveryService.php:26` | পুরোনো job অপেক্ষার সময় শেষ হওয়ার আগেই retry করে ফেলে | `next_retry_at` মিলিয়ে নেওয়া | ঠিক হয়েছে |
| F04 | Medium | Queue | `DeliveryService.php:26` | যে delivery worker-কে crash করায়, সেটি অনন্তকাল চলতে পারে | সর্বোচ্চ চেষ্টার পর ব্যর্থ ধরা | ঠিক হয়েছে |
| F05 | High | Privacy | `MappingResolver.php:22` | Retry ও replay-র সময় সম্মতি আবার দেখা হয় না | পাঠানোর ঠিক আগে পরীক্ষা | ঠিক হয়েছে |
| F06 | Medium | Dedup | `IngestionService.php:110` | Browser-এর কপি আগে এলে server-এর email/phone বাদ পড়ে, match কমে | না-পাঠানো event-এ শুধু ফাঁকা ঘর পূরণ | ঠিক হয়েছে |
| F07 | Medium | Adapter | `UserDataNormalizer.php:121` | বাংলা অঙ্কের ফোন নম্বর হারিয়ে যায়, `+880 (0)…` ভুল হয় | অঙ্ক রূপান্তর | ঠিক হয়েছে |
| F08 | Medium | Security | `DashboardAccess.php:28` | একই server-এর proxy `X-Forwarded-For` না দিলে বাইরের visitor-কে local ধরা হয় | অন্য proxy header-ও দেখা | ঠিক হয়েছে |
| F09 | Medium | Privacy | `RetentionService.php:31` | পরিচয় মোছার সময় প্ল্যাটফর্মের উত্তর, title, referrer ও visitor ID থেকে যায় | এগুলোও মোছা | ঠিক হয়েছে |
| F10 | Medium | Analytics | `AnalyticsAggregator.php:103` | এক website-এর মেয়াদ শেষ হলে অন্য website-এর ওই দিনের হিসাবও জমে যায় | প্রতি website আলাদা | ঠিক হয়েছে |
| F11 | Low | Scheduler | `routes/console.php:14` | Prune চলে ঢাকার সকাল 09:10-এ | Reporting timezone-এর রাত 03:10 | ঠিক হয়েছে |
| F12 | Medium | Privacy | `bootstrap/app.php` | Database error হলে query-র মান (email হতে পারে) log-এ লেখা হয় | মান ছাড়া log | ঠিক হয়েছে |
| F13 | Low | API | `IngestionService.php:155` | Millisecond সময় দিলে error বোঝা যায় না | স্পষ্ট বার্তা | ঠিক হয়েছে |
| F14 | Low | Database | `tracking_events` | এক website-এর `event_id` খোঁজা ও Event manager-এর "last seen" পুরো index পড়ে (1 লাখ সারিতে 269 ms) | দুটি index | ঠিক হয়েছে |
| F15 | Medium | SDK | `tracker.js:228` | পাঠানো চলাকালে সম্মতি তুলে নিলে ব্যর্থ batch পরে আবার যায় | সম্মতি না থাকলে ফেলে দেওয়া | ঠিক হয়েছে |
| F16 | Critical | Privacy | `SensitiveData.php:8` | স্বাস্থ্য ও পরিচয়ের key, ফোন নম্বর এবং URL parameter ফিল্টার হয় না | A1–A3 | ঠিক হয়েছে |
| F17 | High | Security | `routes/web.php` | User account, role ও 2FA নেই | A6 | ঠিক হয়েছে |
| F18 | High | Database | `.env` (মালিকের কাজ) | MySQL account-এর global সব ক্ষমতা আছে, password দুর্বল | আলাদা সীমিত user | মালিকের কাজ |
| F19 | Low | Meta | `config/tracking.php:60` | `v25.0` এখনো চালু (Graph: 29 জুলাই 2028 পর্যন্ত), তবে সর্বশেষ `v27.0` | Default `v27.0` | ঠিক হয়েছে |
| F20 | Medium | Security | `SecurityHeaders.php:18` | CSP-তে script-এর সীমা নেই | Nonce-সহ CSP | ঠিক হয়েছে |
| F21 | Medium | Settings | `Website.timezone` | **Timezone** ঘরটি জমা হয় কিন্তু ব্যবহৃত হয় না | B12 | ঠিক হয়েছে |

## 4. যাচাই করে ঠিক পাওয়া গেছে

- **Unique index:** `website_id + event_name + event_id`; একসঙ্গে দুটি request এলেও একটি জমা হয়।
- **পাঠানোর পর worker crash:** event আবার যেতে পারে, কিন্তু একই `event_id` (Google-এ `transactionId`) যায়, তাই প্ল্যাটফর্ম duplicate বাদ দিতে পারে। এটি at-least-once পদ্ধতির স্বাভাবিক সীমা।
- **Queue-র সময়সীমা:** job timeout 60 সেকেন্ড, `retry_after` 180 সেকেন্ড; job-এর `tries=3` শুধু অবকাঠামোর ত্রুটির জন্য, প্ল্যাটফর্মের retry আলাদা।
- **`trackflow:sweep`:** `stored` event 1 মিনিট পরেই উদ্ধার হয়। 1 ঘণ্টা শুধু `queued`-এর জন্য, কারণ সেগুলো সাধারণত সারিতেই থাকে।
- **Mapping:** pixel-নির্দিষ্ট নিয়ম আগে; শর্ত না মিললে default-এ ফেরে না।
- **SDK:** একই URL-এ দ্বিতীয় `PageView` যায় না; retry-তে `event_id` একই থাকে; settings না এলে কিছু পাঠায় না।
- **Meta Pixel bridge:** একই নাম ও `event_id` যায়। তবে mapping-এ Meta-র জন্য নাম বদলালে server-এর নাম আলাদা হয়, তখন dedup হবে না।
- **Webhook SSRF:** একবার DNS দেখে সেই IP-তেই সংযোগ, redirect বন্ধ, IPv6 private range আটকানো।
- **অন্য website-এর data:** API key নিজের website-এর বাইরে কিছু পড়তে পারে না।
- **CSV export:** formula হিসেবে চলতে পারে এমন ঘরের আগে `'` বসে।
- **Snippet-এর Host header:** `TRACKFLOW_PUBLIC_URL` না দিলে যিনি পেজ খুলেছেন তাঁর নিজের address বসে; অন্য কারও snippet বদলানো যায় না।
- **`2026_01_01_000001` migration:** `<?php`-এর আগে একটি ফাঁকা লাইন আছে। ক্ষতিকর নয়; পুরোনো migration বদলানো হয়নি।

## 5. প্ল্যাটফর্মের অবস্থা

| প্ল্যাটফর্ম | Code | Mock test | Official নথির সঙ্গে মিল | Live |
|---|---|---|---|---|
| Meta | আছে | উত্তীর্ণ | মিলেছে (developers.facebook.com, 23 ডিসেম্বর 2026) | **না** |
| Google Ads | আছে | উত্তীর্ণ | `events:ingest`-এর field মিলেছে; consent enum-এর পেজ পড়া যায়নি | **না** |
| TikTok | আছে | উত্তীর্ণ | TikTok-এর official GTM template-এর সঙ্গে মিলেছে; মূল reference পেজ পড়া যায়নি | **না** |
| Snapchat | আছে | উত্তীর্ণ | মিলেছে (developers.snap.com) | **না** |
| Webhook | আছে | উত্তীর্ণ | প্রযোজ্য নয় | আপনার endpoint দিয়ে বাকি |

## 6. যেসব সুবিধা শুরুতে ছিল না

A1–A10, B11–B15, C16 ও C17 সবগুলো যোগ হয়েছে। ব্যবহারের নিয়ম README-র অধ্যায় 23-এ।

## 7. Baseline (ঠিক করার আগে)

| পরীক্ষা | ফল |
|---|---|
| `php artisan test` (SQLite) | 125 পাস, **3 ব্যর্থ**; সবগুলো F01-এর কারণে |
| MySQL 8.4 `trackflow_test` (F01 ঠিক করে) | 128 পাস |
| `composer validate`, `composer audit`, `npm audit` | সমস্যা নেই |
| TypeScript | error নেই |
| Pint | 1টি style সমস্যা (`bootstrap/app.providers.php`) |
| Migration | 8টি, সব চালানো |

## 8. শেষ যাচাই (23 ডিসেম্বর 2026)

| পরীক্ষা | ফল |
|---|---|
| PHP test, SQLite, নতুন copy-তে | 200 পাস |
| PHP test, MySQL 8.4 `trackflow_test` | 200 পাস |
| 6টি নতুন migration: পুরোনো version-এর তথ্যসহ up, down, আবার up (MySQL) | ঠিক; event, token ও যোগফল অক্ষত, পুরোনো code-ও চলে |
| নতুন copy-তে `composer install --no-dev`, `npm ci`, build, TypeScript, Pint | ঠিক |
| `composer audit`, `npm audit` | জানা ত্রুটি 0 |
| SDK, আসল Chrome-এ | 8 পাস |
| End-to-end: আসল server, queue ও scheduler, mock প্ল্যাটফর্ম | সব পাস |
| Healthcare mode-এর payload, database row ও log | পরিচয় বা স্বাস্থ্যতথ্য পাওয়া যায়নি; IP ও browser-এর নাম থাকে |
| 26টি dashboard পেজ, 2 ভাষা, 2 theme, 2 মাপ | Console error বা পাশে বেরিয়ে যাওয়া নেই |
| WordPress 7.2 ও WooCommerce 11.4.1, local (Store API checkout) | পাস; পুরোনো ধরনের checkout পরীক্ষা হয়নি |
| `deploy/nginx.conf` ও `supervisor.conf`, local-এ আলাদা port-এ | চলে; `.env` ও ভেতরের PHP file বন্ধ |
| Load test | 50 connection-এ 184 event/সেকেন্ড; README 23.18 |

**যাচাই হয়নি:** কোনো প্ল্যাটফর্মে live event; `deploy.sh`, `rollback.sh`, PHP-FPM pool ও CI workflow চালানো (শুধু syntax দেখা); আসল HTTPS domain; আসল email পাঠানো।

**F01 নিয়ে সতর্কতা:** আগের ভুল timezone নিয়ে জমা হওয়া event-এর সময় 6 ঘণ্টা এগিয়ে লেখা। এই কম্পিউটারের database-এ কোনো event ছিল না, তাই এখানে কিছু ঠিক করতে হয়নি। অন্য কোথাও ওই version চলে থাকলে সেখানকার পুরোনো report 6 ঘণ্টা সরা থাকবে।

## 9. সিদ্ধান্ত

**Ready after listed owner steps।** Code প্রস্তুত, তবে `docs/audit/PRODUCTION_CHECKLIST_BN.md`-এর ধাপগুলো, বিশেষ করে সীমিত database user (F18), owner account এবং প্রতিটি প্ল্যাটফর্মে live পরীক্ষা, শেষ না করে চালু করবেন না।
